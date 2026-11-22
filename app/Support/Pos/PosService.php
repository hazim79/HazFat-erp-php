<?php

namespace App\Support\Pos;

use App\Models\Company\Invoice;
use App\Models\Company\InvoicePayment;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\Journal;
use App\Models\Company\LoyaltyCard;
use App\Models\Company\LoyaltyTransaction;
use App\Models\Company\PaymentMethod;
use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Models\Company\Setting;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Inventory\InvoiceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * منطق نقطة البيع: الورديات، وقراءة الباركود (ومنه باركود الميزان)، وحفظ فاتورة الكاشير
 * (فاتورة بيع أو مردود عادية تُرحَّل وتُخرج المواد)، ونقاط الولاء.
 */
final class PosService
{
    // ─── الورديات ───────────────────────────────────────────────

    public static function openShift(PosTerminal $terminal, int $userId, float $openingCash): PosShift
    {
        if (PosShift::where('terminal_id', $terminal->id)->whereNull('closed_at')->exists()) {
            throw new InvalidArgumentException("توجد وردية مفتوحة على {$terminal->name}؛ أغلقها أولاً.");
        }
        if (PosShift::where('user_id', $userId)->whereNull('closed_at')->exists()) {
            throw new InvalidArgumentException('لديك وردية مفتوحة على نقطة بيع أخرى.');
        }

        return PosShift::create(['terminal_id' => $terminal->id, 'user_id' => $userId, 'opened_at' => now(), 'opening_cash' => max(0, $openingCash)]);
    }

    /** ملخص الوردية: المبيعات والمردودات، وكل وسيلة دفع، والنقد المتوقع في الدرج. */
    public static function summary(PosShift $shift): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $invoices = $db->table('invoices')->where('pos_shift_id', $shift->id)
            ->selectRaw('kind, COUNT(*) AS n, SUM(net * rate) AS net, SUM(discount_amount * rate) AS discount, SUM((net - paid_amount) * rate) AS credit')
            ->groupBy('kind')->get()->keyBy('kind');
        $byMethod = $db->table('invoice_payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->where('i.pos_shift_id', $shift->id)
            ->groupBy('p.payment_method_id', 'm.name', 'm.kind')
            ->selectRaw('p.payment_method_id, m.name, m.kind, SUM(IF(i.kind = 2, -1, 1) * p.amount * i.rate) AS total')
            ->orderBy('p.payment_method_id')->get();
        $cash = (float) $byMethod->where('kind', 'cash')->sum('total');

        return [
            'sales_count' => (int) ($invoices[0]->n ?? 0), 'sales' => (float) ($invoices[0]->net ?? 0),
            'returns_count' => (int) ($invoices[2]->n ?? 0), 'returns' => (float) ($invoices[2]->net ?? 0),
            'discount' => (float) ($invoices[0]->discount ?? 0), 'credit' => (float) ($invoices[0]->credit ?? 0) - (float) ($invoices[2]->credit ?? 0),
            'methods' => $byMethod->map(fn ($m) => ['name' => $m->name, 'kind' => $m->kind, 'total' => (float) $m->total])->all(),
            'cash' => $cash, 'expected_cash' => (float) $shift->opening_cash + $cash,
        ];
    }

    /** إغلاق الوردية بمطابقة النقد: الفرق يُقيَّد على حساب فروقات الصندوق. */
    public static function closeShift(PosShift $shift, float $counted, ?string $notes = null): PosShift
    {
        if ($shift->closed_at) {
            throw new InvalidArgumentException('الوردية مغلقة مسبقاً.');
        }

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($shift, $counted, $notes) {
            $summary = self::summary($shift);
            $difference = round($counted - $summary['expected_cash'], 4);
            $journalId = null;
            if (abs($difference) > 0.004) {
                $account = (int) Setting::get('pos_difference_account_id', 0);
                if (! $account) {
                    throw new InvalidArgumentException('حدد حساب فروقات الصندوق في تعريفات نقاط البيع قبل إغلاق وردية فيها فرق.');
                }
                $cash = (int) PosTerminal::findOrFail($shift->terminal_id)->cash_account_id;
                $note = ($difference < 0 ? 'عجز' : 'زيادة').' صندوق الوردية رقم '.$shift->id;
                $journal = Ledger::post(new Journal(['kind' => Journal::SHIFT_DIFFERENCE, 'date' => self::businessDate(),
                    'amount' => abs($difference), 'notes' => $note, 'source_type' => 'pos_shift', 'source_id' => $shift->id]),
                    $difference < 0 ? Ledger::pair($account, $cash, -$difference, $note) : Ledger::pair($cash, $account, $difference, $note));
                $journalId = $journal->id;
            }
            $shift->fill(['closed_at' => now(), 'expected_cash' => $summary['expected_cash'], 'counted_cash' => $counted,
                'difference' => $difference, 'difference_journal_id' => $journalId, 'notes' => $notes])->save();

            return $shift;
        });
    }

    // ─── الباركود ───────────────────────────────────────────────

    /**
     * يقرأ المدخل: باركود الميزان (البادئة + رقم المادة + الوزن أو السعر)، أو باركود، أو رقم أو رمز مادة.
     *
     * @return array{item: Item, unit_no: int, qty: ?float, price: ?float}|null
     */
    public static function scan(PosTerminal $terminal, string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $prefix = (string) $terminal->scale_prefix;
        $itemDigits = (int) $terminal->scale_item_digits;
        $valueDigits = (int) $terminal->scale_value_digits;
        if ($prefix !== '' && ctype_digit($code) && str_starts_with($code, $prefix)
            && strlen($code) >= strlen($prefix) + $itemDigits + $valueDigits) {
            $itemCode = ltrim(substr($code, strlen($prefix), $itemDigits), '0');
            $value = (int) substr($code, strlen($prefix) + $itemDigits, $valueDigits);
            $item = Item::where('code', $itemCode)->first() ?? Item::find((int) $itemCode);
            if ($item) {
                return $terminal->scale_value_type === 'price'
                    ? ['item' => $item, 'unit_no' => 1, 'qty' => null, 'price' => null, 'amount' => (float) $value]
                    : ['item' => $item, 'unit_no' => 1, 'qty' => $value / 1000, 'price' => null];
            }
        }
        $barcode = ItemBarcode::where('barcode', $code)->first();
        if ($barcode && ($item = Item::find($barcode->item_id))) {
            return ['item' => $item, 'unit_no' => (int) $barcode->unit_no, 'qty' => null, 'price' => null];
        }
        $item = (ctype_digit($code) ? Item::find((int) $code) : null) ?? Item::where('code', $code)->first();

        return $item ? ['item' => $item, 'unit_no' => 1, 'qty' => null, 'price' => null] : null;
    }

    // ─── البيع ───────────────────────────────────────────────

    /**
     * يحفظ فاتورة الكاشير.
     *
     * @param  list<array{item_id:int, unit_no:int, qty:float, price:float, line_discount?:float}>  $cart
     * @param  array<int, float>  $payments  رقم وسيلة الدفع => المبلغ
     */
    public static function checkout(PosTerminal $terminal, PosShift $shift, array $cart, array $payments, array $options = []): Invoice
    {
        if ($shift->closed_at || $shift->terminal_id !== $terminal->id) {
            throw new InvalidArgumentException('افتح وردية على نقطة البيع هذه أولاً.');
        }
        if (! $cart) {
            throw new InvalidArgumentException('السلة فارغة.');
        }
        $return = ! empty($options['return']);
        $customer = $options['account_id'] ?? null ?: $terminal->default_account_id;
        $card = ! empty($options['loyalty_card_id']) ? LoyaltyCard::find((int) $options['loyalty_card_id']) : null;

        $methods = PaymentMethod::whereIn('id', array_keys($payments))->get()->keyBy('id');
        $rows = [];
        $pointsUsed = 0.0;
        foreach ($payments as $methodId => $amount) {
            $amount = round((float) $amount, 4);
            $method = $methods->get((int) $methodId);
            if ($amount <= 0 || ! $method) {
                continue;
            }
            $account = match ($method->kind) {
                'cash' => $terminal->cash_account_id,
                'points' => $method->account_id ?: Setting::get('loyalty_account_id'),
                default => $method->account_id,
            };
            if ($method->kind === 'credit' && ! $customer) {
                throw new InvalidArgumentException('الدفع الآجل يحتاج اختيار الزبون.');
            }
            if ($method->kind !== 'credit' && ! $account) {
                throw new InvalidArgumentException("حدد حساب وسيلة الدفع «{$method->name}» في تعريفات نقاط البيع.");
            }
            if ($method->kind === 'points') {
                if (! $card || $return) {
                    throw new InvalidArgumentException('الدفع بالنقاط يحتاج بطاقة ولاء في فاتورة بيع.');
                }
                $pointsUsed = round($amount / max(0.0001, (float) self::loyalty()['point_value']), 2);
                if ($pointsUsed > (float) $card->points) {
                    throw new InvalidArgumentException('نقاط البطاقة لا تكفي (الرصيد '.(float) $card->points.' نقطة).');
                }
            }
            $rows[] = ['payment_method_id' => $method->id, 'account_id' => $account, 'amount' => $amount, 'credit' => $method->kind === 'credit'];
        }

        $type = InvoiceType::findOrFail($terminal->invoice_type_id);

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($terminal, $shift, $cart, $rows, $options, $return, $customer, $card, $type, $pointsUsed) {
            $invoice = InvoiceService::save(new Invoice, $type, [
                'kind' => $return ? Invoice::SALE_RETURN : Invoice::SALE, 'date' => self::businessDate(), 'time' => now()->format('H:i:s'),
                'book_id' => $terminal->book_id, 'account_id' => $customer, 'store_id' => $terminal->store_id,
                'cash_account_id' => $terminal->cash_account_id, 'price_level' => $terminal->price_level,
                'discount_type' => 0, 'discount_value' => (float) ($options['discount'] ?? 0),
                'pos_shift_id' => $shift->id, 'loyalty_card_id' => $card?->id, 'notes' => $options['notes'] ?? null,
                'restaurant_order_id' => $options['restaurant_order_id'] ?? null,
                '_payments' => $rows,
            ], array_map(fn ($l) => ['item_id' => $l['item_id'], 'unit_no' => $l['unit_no'], 'qty' => $l['qty'], 'price' => $l['price'],
                'line_discount' => $l['line_discount'] ?? 0], $cart));

            if ($card) {
                $earned = $return ? 0 : floor((float) $invoice->net * (float) $invoice->rate / max(1, (float) self::loyalty()['earn_per']));
                $change = $earned - $pointsUsed - ($return ? floor((float) $invoice->net * (float) $invoice->rate / max(1, (float) self::loyalty()['earn_per'])) : 0);
                if ($change != 0.0) {
                    LoyaltyTransaction::create(['card_id' => $card->id, 'invoice_id' => $invoice->id, 'date' => $invoice->date,
                        'points' => $change, 'amount' => (float) $invoice->net * (float) $invoice->rate]);
                    $card->points = max(0, (float) $card->points + $change);
                    $card->save();
                }
            }

            return $invoice;
        });
    }

    /** تاريخ الحركة: اليوم، ضمن السنة المالية للقاعدة المفتوحة. */
    public static function businessDate(): string
    {
        return \App\Livewire\Entries\JournalScreen::defaultDate();
    }

    /** إعدادات الولاء: نقطة لكل (earn_per) دينار، وقيمة النقطة (point_value) عند الاستبدال. */
    public static function loyalty(): array
    {
        return array_merge(['earn_per' => 1000, 'point_value' => 10], (array) Setting::get('loyalty', []));
    }

    /** عند حذف فاتورة كاشير تُعكس نقاط الولاء التي سجلتها. */
    public static function reverseLoyalty(int $invoiceId): void
    {
        foreach (LoyaltyTransaction::where('invoice_id', $invoiceId)->get() as $t) {
            $card = LoyaltyCard::find($t->card_id);
            if ($card) {
                $card->points = max(0, (float) $card->points - (float) $t->points);
                $card->save();
            }
            $t->delete();
        }
    }
}
