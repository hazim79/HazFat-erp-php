<?php

namespace App\Support\Inventory;

use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoicePayment;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * حفظ الفاتورة وحذفها: الحسابات (المجموع، الحسم، الضريبة، الصافي)، والترقيم التلقائي لكل نوع ودفتر،
 * والترحيل الآلي (يحاكي PutDay)، ثم محرك الكلفة وأرصدة المستودعات.
 */
final class InvoiceService
{
    /**
     * @param  array<string, mixed>  $header  حقول رأس الفاتورة
     * @param  array<int, array<string, mixed>>  $lines  item_id, unit_no, qty, price, line_discount, direction, store_id, notes, expiry_date, serial_number, is_bonus
     */
    public static function save(Invoice $invoice, InvoiceType $type, array $header, array $lines): Invoice
    {
        $header += array_fill_keys(['account_id', 'to_store_id', 'cash_account_id', 'discount_account_id', 'tax_account_id',
            'expense_debit_account_id', 'expense_credit_account_id', 'cost_center_id', 'due_date', 'doc_no', 'notes'], null)
            + ['pay_type' => 0, 'store_id' => $type->default_store_id ?? 1, 'expense_amount' => 0, 'discount_type' => 0,
                'discount_value' => 0, 'paid_amount' => 0, 'currency_id' => $type->default_currency_id ?? 1, 'rate' => 1,
                '_tax_mode' => $type->tax_mode];

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($invoice, $type, $header, $lines) {
            $kind = (int) $header['kind'];
            if (! in_array($kind, $type->allowed_kinds ?? [], true)) {
                throw new InvalidArgumentException('نوع الفاتورة غير مسموح في هذا التصميم.');
            }
            if ($invoice->exists && $invoice->kind !== $kind) {
                throw new InvalidArgumentException('لا يتغير نوع فاتورة محفوظة؛ احذفها وأدخلها من جديد.');
            }
            Ledger::assertDate($header['date']);
            $oldDate = $invoice->exists ? $invoice->date->toDateString() : null;
            if ($oldDate) {
                Ledger::assertDate($oldDate);   // لا تُعدَّل فاتورة من فترة غير مسموحة بنقلها إلى فترة مسموحة
            }
            $oldItems = $invoice->exists ? InvoiceLine::where('invoice_id', $invoice->id)->pluck('item_id')->all() : [];

            $rows = self::prepareLines($kind, $header, $lines);
            // الدفع المتعدد (الكاشير): [payment_method_id, account_id, amount, credit]
            $payments = array_values(array_filter($header['_payments'] ?? [], fn ($p) => (float) $p['amount'] > 0));
            unset($header['_payments']);
            if ($payments) {
                $credit = array_sum(array_map(fn ($p) => ! empty($p['credit']) ? (float) $p['amount'] : 0, $payments));
                $header['pay_type'] = $credit > 0 ? 1 : 0;
                $header['paid_amount'] = array_sum(array_map(fn ($p) => empty($p['credit']) ? (float) $p['amount'] : 0, $payments));
            }
            $totals = self::totals($kind, $type, $header, $rows);
            if ($payments && abs(array_sum(array_column($payments, 'amount')) - $totals['net']) > 0.005) {
                throw new InvalidArgumentException('مجموع الدفعات لا يساوي صافي الفاتورة.');
            }
            self::validateHeader($kind, $header, $totals);

            $invoice->fill(array_merge($header, $totals));
            $invoice->invoice_type_id = $type->id;
            $invoice->book_id = (int) ($header['book_id'] ?? 0) ?: ($type->default_book_id ?? 1);
            if (! $invoice->exists || ! $invoice->serial_no) {
                $invoice->serial_no = self::nextSerial($type, $kind, $invoice->book_id);
            }
            $invoice->save();

            foreach (InvoiceLine::where('invoice_id', $invoice->id)->get() as $old) {
                $old->delete();
            }
            $childNo = count($rows);
            foreach (self::spreadValues($kind, $type, $invoice, $rows) as $i => $row) {
                $composite = $row['_composite'];
                unset($row['_composite']);
                $parent = InvoiceLine::create($row + ['invoice_id' => $invoice->id, 'line_no' => $i + 1]);
                // المادة المجمّعة/الوجبة: تُخرج مكوّناتها الأصلية من المستودع بكمياتها
                if ($composite && in_array($kind, Invoice::STOCK_KINDS, true)) {
                    foreach (self::explode((int) $row['item_id'], (float) $row['qty_base']) as $child) {
                        InvoiceLine::create($child + [
                            'invoice_id' => $invoice->id, 'parent_line_id' => $parent->id, 'line_no' => ++$childNo,
                            'store_id' => $row['store_id'], 'price' => 0, 'value' => 0, 'net_value_local' => 0,
                        ]);
                    }
                }
            }

            InvoicePayment::where('invoice_id', $invoice->id)->get()->each->delete();
            foreach ($payments as $p) {
                if (empty($p['credit'])) {
                    InvoicePayment::create(['invoice_id' => $invoice->id, 'payment_method_id' => (int) $p['payment_method_id'],
                        'account_id' => (int) $p['account_id'], 'amount' => round((float) $p['amount'], 4)]);
                }
            }

            $from = $oldDate && $oldDate < $invoice->date->toDateString() ? $oldDate : $invoice->date->toDateString();
            if (in_array($kind, Invoice::STOCK_KINDS, true)) {
                CostEngine::recalc($from, $oldItems);
                self::assertStock($kind, $type, $rows, $invoice);
            }

            self::post($invoice, $type);

            return $invoice;
        });
    }

    public static function delete(Invoice $invoice): void
    {
        DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($invoice) {
            Ledger::assertDate($invoice->date->toDateString());
            if ($invoice->journal_id && ($journal = Journal::find($invoice->journal_id))) {
                Ledger::delete($journal);
            }
            InvoicePayment::where('invoice_id', $invoice->id)->get()->each->delete();
            \App\Support\Pos\PosService::reverseLoyalty($invoice->id);
            $items = InvoiceLine::where('invoice_id', $invoice->id)->pluck('item_id')->all();
            foreach (InvoiceLine::where('invoice_id', $invoice->id)->get() as $line) {
                $line->delete();
            }
            $date = $invoice->date->toDateString();
            $kind = $invoice->kind;
            $invoice->delete();
            if (in_array($kind, Invoice::STOCK_KINDS, true)) {
                CostEngine::recalc($date, $items);
            }
        });
    }

    /** الترقيم التلقائي: لكل نوع ودفتر، أو موحّد لكل أنواع التصميم (خيار "رقم مسلسل موحد"). */
    public static function nextSerial(InvoiceType $type, int $kind, int $bookId): int
    {
        $q = Invoice::query()->where('book_id', $bookId)->lockForUpdate();
        $type->hasOption('unified_serial') ? $q->where('invoice_type_id', $type->id) : $q->where('kind', $kind);

        return ((int) $q->max('serial_no')) + 1;
    }

    /** الأنواع التي تقبل المادة المجمّعة والوجبة: البيع ومردوده، والعروض والطلبيات، ومذكرة الإخراج. */
    public const COMPOSITE_KINDS = [Invoice::SALE, Invoice::SALE_RETURN, Invoice::SALE_QUOTE, Invoice::SALE_ORDER, Invoice::ISSUE_NOTE];

    /**
     * يفكك المادة المجمّعة إلى موادها الأصلية (بالتكرار إن كان المكوّن مجمّعاً).
     *
     * @return list<array{item_id:int, unit_no:int, factor:float, qty:float, qty_base:float}>
     */
    public static function explode(int $itemId, float $qtyBase, int $depth = 0): array
    {
        if ($depth > 5) {
            throw new InvalidArgumentException('مكوّنات المادة المجمّعة متداخلة أكثر من اللازم (أو تحتوي نفسها).');
        }
        $out = [];
        foreach (Item::with('components')->findOrFail($itemId)->components as $c) {
            $component = Item::with(['type', 'units'])->find($c->component_item_id);
            if (! $component) {
                continue;
            }
            $factor = (float) ($component->units->firstWhere('unit_no', $c->unit_no)?->factor ?? 1);
            $qty = round($qtyBase * (float) $c->qty, 4);
            if ($component->isComposite()) {
                $out = array_merge($out, self::explode($component->id, $qty * $factor, $depth + 1));
            } else {
                $out[] = ['item_id' => $component->id, 'unit_no' => (int) $c->unit_no, 'factor' => $factor,
                    'qty' => $qty, 'qty_base' => round($qty * $factor, 4)];
            }
        }

        return $out;
    }

    /** يكمل أسطر الفاتورة: عامل الوحدة، الكمية الأساسية، القيمة، الضريبة. */
    private static function prepareLines(int $kind, array $header, array $lines): array
    {
        $rows = [];
        $items = Item::with(['units', 'type'])->whereIn('id', array_filter(array_map(fn ($l) => (int) ($l['item_id'] ?? 0), $lines)))
            ->get()->keyBy('id');

        foreach (array_values($lines) as $i => $line) {
            $n = $i + 1;
            $item = $items->get((int) ($line['item_id'] ?? 0));
            if (! $item) {
                throw new InvalidArgumentException("السطر {$n}: المادة غير موجودة.");
            }
            $unitNo = (int) ($line['unit_no'] ?? 1) ?: 1;
            $unit = $item->units->firstWhere('unit_no', $unitNo);
            if (! $unit) {
                throw new InvalidArgumentException("السطر {$n}: الوحدة {$unitNo} غير معرّفة للمادة {$item->name}.");
            }
            $qty = round((float) ($line['qty'] ?? 0), 4);
            if ($qty <= 0) {
                throw new InvalidArgumentException("السطر {$n}: الكمية يجب أن تكون أكبر من صفر.");
            }
            if ($item->isComposite()) {
                if (! in_array($kind, self::COMPOSITE_KINDS, true)) {
                    throw new InvalidArgumentException("السطر {$n}: المادة المجمّعة {$item->name} لا تُشترى ولا تُدخل؛ أدخل مكوّناتها الأصلية.");
                }
                if (! $item->components()->exists()) {
                    throw new InvalidArgumentException("السطر {$n}: عرّف مكوّنات المادة {$item->name} في بطاقتها أولاً.");
                }
            }
            $direction = $kind === Invoice::MANUFACTURING ? (int) ($line['direction'] ?? 0) : null;
            $isBonus = (bool) ($line['is_bonus'] ?? false);
            $price = $isBonus ? 0.0 : round((float) ($line['price'] ?? 0), 4);
            $discount = $isBonus ? 0.0 : round((float) ($line['line_discount'] ?? 0), 4);
            $value = round($qty * $price - $discount, 4);
            if ($value < 0) {
                throw new InvalidArgumentException("السطر {$n}: الحسم أكبر من قيمة البند.");
            }
            $taxRate = 0.0;
            if (in_array($header['_tax_mode'] ?? 'none', ['item', 'both'], true) && in_array($kind, Invoice::POSTED, true)) {
                $taxRate = (float) $item->tax_rate;
            }

            $rows[] = [
                'item_id' => $item->id, 'unit_no' => $unitNo, 'factor' => (float) $unit->factor,
                'qty' => $qty, 'qty_base' => round($qty * (float) $unit->factor, 4),
                'price' => $price, 'line_discount' => $discount, 'value' => $value,
                'tax_rate' => $taxRate, 'tax' => round($value * $taxRate / 100, 4),
                'store_id' => ($line['store_id'] ?? null) ?: null, 'direction' => $direction,
                'expiry_date' => ($line['expiry_date'] ?? null) ?: null, 'serial_number' => ($line['serial_number'] ?? null) ?: null,
                'is_bonus' => $isBonus, 'notes' => ($line['notes'] ?? null) ?: null,
                '_service' => ! ($item->type?->tracksStock() ?? true),
                '_composite' => $item->isComposite(),
            ];
        }
        if (! $rows) {
            throw new InvalidArgumentException('أدخل مادة واحدة على الأقل.');
        }
        if ($kind === Invoice::MANUFACTURING) {
            if (! collect($rows)->contains('direction', 1) || ! collect($rows)->contains('direction', 0)) {
                throw new InvalidArgumentException('عملية التصنيع تحتاج مادة داخلة ومادة ناتجة على الأقل.');
            }
        }

        return $rows;
    }

    /** المجموع، الحسم، الضريبة، الصافي، والمدفوع. */
    private static function totals(int $kind, InvoiceType $type, array $header, array $rows): array
    {
        $total = round(array_sum(array_column($rows, 'value')), 4);
        $lineTax = round(array_sum(array_column($rows, 'tax')), 4);
        $dType = (int) ($header['discount_type'] ?? 0);
        $dValue = (float) ($header['discount_value'] ?? 0);
        $discount = match ($dType) {
            1 => -$dValue,
            2 => $total * $dValue / 100,
            3 => -$total * $dValue / 100,
            default => $dValue,
        };
        $discount = round($discount, 4);
        if ($discount > $total) {
            throw new InvalidArgumentException('الحسم أكبر من مجموع الفاتورة.');
        }
        $taxRate = in_array($header['_tax_mode'] ?? 'none', ['invoice', 'both'], true) && in_array($kind, Invoice::POSTED, true)
            ? (float) ($header['tax_rate'] ?? 0) : 0.0;
        $invoiceTax = round(($total - $discount) * $taxRate / 100, 4);
        $net = round($total - $discount + $lineTax + $invoiceTax, 4);
        $paid = (int) ($header['pay_type'] ?? 0) === 0 ? $net : min($net, round((float) ($header['paid_amount'] ?? 0), 4));

        return [
            'total' => $total, 'discount_amount' => $discount, 'tax_rate' => $taxRate,
            'tax_amount' => round($lineTax + $invoiceTax, 4), 'net' => $net, 'paid_amount' => max(0, $paid),
        ];
    }

    private static function validateHeader(int $kind, array &$header, array $totals): void
    {
        unset($header['_tax_mode']);
        if (in_array($kind, [Invoice::SALE, Invoice::PURCHASE, Invoice::SALE_RETURN, Invoice::PURCHASE_RETURN], true)
            && ! $header['account_id'] && (int) $header['pay_type'] === 1) {
            throw new InvalidArgumentException('الفاتورة الآجلة تحتاج حساب الزبون أو المورد.');
        }
        if (in_array($kind, [Invoice::SALE_QUOTE, Invoice::PURCHASE_QUOTE, Invoice::SALE_ORDER, Invoice::PURCHASE_ORDER], true)
            && ! $header['account_id']) {
            throw new InvalidArgumentException('اختر الحساب.');
        }
        if ($kind === Invoice::TRANSFER) {
            if (! $header['to_store_id'] || (int) $header['to_store_id'] === (int) $header['store_id']) {
                throw new InvalidArgumentException('المناقلة تحتاج مستودعاً مستلماً غير المستودع المصدر.');
            }
        }
        if (in_array($kind, Invoice::POSTED, true) && ((float) $totals['paid_amount'] > 0 || ! $header['account_id']) && ! $header['cash_account_id']) {
            throw new InvalidArgumentException('اختر حساب الصندوق.');
        }
        if ((float) $header['expense_amount'] > 0 && $kind !== Invoice::MANUFACTURING
            && (! $header['expense_debit_account_id'] || ! $header['expense_credit_account_id'])) {
            throw new InvalidArgumentException('النفقات تحتاج الحساب المدين والحساب الدائن.');
        }
    }

    /**
     * قيمة كل بند بالعملة المحلية بعد حصته من حسم الفاتورة (ومن النفقات في الشراء إن اختير توزيعها)،
     * وهي أساس كلفة الإدخال في محرك الكلفة.
     */
    private static function spreadValues(int $kind, InvoiceType $type, Invoice $invoice, array $rows): array
    {
        $total = (float) $invoice->total;
        $extra = -(float) $invoice->discount_amount;
        if ($kind === Invoice::PURCHASE && $type->hasOption('spread_shipping_on_lines')) {
            $extra += (float) $invoice->expense_amount;
        }
        $rate = (float) $invoice->rate ?: 1;

        foreach ($rows as &$row) {
            $share = $total > 0 ? $extra * $row['value'] / $total : 0;
            $row['net_value_local'] = round(($row['value'] + $share) * $rate, 4);
            unset($row['_service']);
        }

        return $rows;
    }

    /** خيار "عدم السماح بالبيع دون رصيد" وخيار "التقيد بنسبة الربح". */
    private static function assertStock(int $kind, InvoiceType $type, array $rows, Invoice $invoice): void
    {
        $outgoing = in_array($kind, [Invoice::SALE, Invoice::PURCHASE_RETURN, Invoice::ISSUE_NOTE, Invoice::TRANSFER], true);
        if ($outgoing && $type->hasOption('block_sale_without_stock')) {
            $checks = [];
            foreach ($rows as $row) {
                if ($row['_composite']) {
                    foreach (self::explode((int) $row['item_id'], (float) $row['qty_base']) as $child) {
                        $checks[] = ['item_id' => $child['item_id'], 'store_id' => $row['store_id'], '_service' => false];
                    }
                } else {
                    $checks[] = $row;
                }
            }
            foreach ($checks as $row) {
                if ($row['_service']) {
                    continue;
                }
                $store = $row['store_id'] ?: $invoice->store_id;
                $qty = (float) DB::connection(CompanyDatabase::CONNECTION)->table('item_stock')
                    ->where('item_id', $row['item_id'])->where('store_id', $store)->value('qty');
                if ($qty < -0.00005) {
                    $name = Item::whereKey($row['item_id'])->value('name');
                    throw new InvalidArgumentException("لا يوجد رصيد كافٍ من المادة {$name} في المستودع {$store}.");
                }
            }
        }

        if ($kind === Invoice::SALE && $type->hasOption('enforce_profit_percent')) {
            $min = (float) $type->min_profit_percent;
            foreach ($rows as $row) {
                if ($row['is_bonus'] || $row['qty_base'] <= 0) {
                    continue;
                }
                $cost = (float) Item::whereKey($row['item_id'])->value('avg_cost');
                $unitPrice = $row['value'] * (float) $invoice->rate / $row['qty_base'];
                if ($cost > 0 && $unitPrice < $cost * (1 + $min / 100) - 0.00005) {
                    $name = Item::whereKey($row['item_id'])->value('name');
                    throw new InvalidArgumentException("سعر المادة {$name} أقل من الكلفة مع نسبة الربح الدنيا ({$min}%). الكلفة "
                        .Format::money($cost).'.');
                }
            }
        }
    }

    /**
     * الترحيل الآلي (PutDay) لأنواع البيع والشراء ومردودهما:
     * الحساب بالصافي ⇄ المبيعات/المشتريات (أو حساب كل مادة)، والحسم، والضريبة، والدفعة، والنفقات.
     */
    public static function post(Invoice $invoice, InvoiceType $type): void
    {
        $existing = $invoice->journal_id ? Journal::find($invoice->journal_id) : null;
        $lines = self::journalLines($invoice, $type);

        if (! $lines) {
            if ($existing) {
                Ledger::delete($existing);
            }
            $invoice->journal_id = null;
            $invoice->saveQuietly();

            return;
        }

        $journal = $existing ?? new Journal(['kind' => Journal::INVOICE_BASE + $invoice->kind, 'source_type' => 'invoice']);
        $journal->fill([
            'date' => $invoice->date, 'currency_id' => $invoice->currency_id, 'rate' => $invoice->rate,
            'cost_center_id' => $invoice->cost_center_id, 'account_id' => $invoice->account_id,
            'cash_account_id' => $invoice->cash_account_id, 'amount' => $invoice->net, 'source_id' => $invoice->id,
            'doc_no' => $invoice->doc_no,
            'notes' => trim(Invoice::kindName($invoice->kind).' رقم '.$invoice->serial_no.' '.($invoice->notes ?? '')),
        ]);
        Ledger::post($journal, $lines);
        $invoice->journal_id = $journal->id;
        $invoice->saveQuietly();
    }

    private static function journalLines(Invoice $invoice, InvoiceType $type): array
    {
        $kind = $invoice->kind;
        $lines = [];

        if (in_array($kind, Invoice::POSTED, true)) {
            // البيع ومردود الشراء: الحساب مدين. الشراء ومردود البيع: الحساب دائن.
            $sign = in_array($kind, [Invoice::SALE, Invoice::PURCHASE_RETURN], true) ? 1 : -1;
            $isSale = in_array($kind, [Invoice::SALE, Invoice::SALE_RETURN], true);
            $account = (int) ($invoice->account_id ?: $invoice->cash_account_id);
            $defaultSales = match ($kind) {
                Invoice::SALE => $type->sales_account_id,
                Invoice::SALE_RETURN => $type->sales_return_account_id ?: $type->sales_account_id,
                Invoice::PURCHASE => $type->purchase_account_id,
                default => $type->purchase_return_account_id ?: $type->purchase_account_id,
            };
            $note = Invoice::kindName($kind).' رقم '.$invoice->serial_no;

            // حساب المبيعات/المشتريات: حساب المادة إن عُرِّف، وإلا حساب التصميم (يُجمَّع حسب الحساب)
            $byAccount = [];
            $itemAccounts = Item::whereIn('id', $invoice->lines()->pluck('item_id'))
                ->get(['id', 'sales_account_id', 'purchase_account_id'])->keyBy('id');
            foreach ($invoice->lines()->get(['item_id', 'value']) as $line) {
                $own = $itemAccounts->get($line->item_id)?->{$isSale ? 'sales_account_id' : 'purchase_account_id'};
                $target = (int) (in_array($kind, [Invoice::SALE, Invoice::PURCHASE], true) && $own ? $own : $defaultSales);
                $byAccount[$target] = ($byAccount[$target] ?? 0) + (float) $line->value;
            }
            if (isset($byAccount[0])) {
                throw new InvalidArgumentException('حدد حساب '.($isSale ? 'المبيعات' : 'المشتريات').' في إعدادات تصميم الفاتورة.');
            }

            $net = (float) $invoice->net;
            if ($net != 0.0) {
                $lines[] = ['account_id' => $account, 'amount' => $sign * $net, 'notes' => $note];
            }
            foreach ($byAccount as $acc => $value) {
                if ($value != 0.0) {
                    $lines[] = ['account_id' => $acc, 'contra_account_id' => $account, 'amount' => -$sign * $value, 'notes' => $note];
                }
            }
            $discount = (float) $invoice->discount_amount;
            if ($discount != 0.0) {
                $discountAccount = (int) ($invoice->discount_account_id ?: ($isSale ? $type->sales_discount_account_id : $type->purchase_discount_account_id));
                if (! $discountAccount) {
                    throw new InvalidArgumentException('حدد حساب الحسم.');
                }
                $lines[] = ['account_id' => $discountAccount, 'contra_account_id' => $account, 'amount' => $sign * $discount, 'notes' => 'حسم '.$note];
            }
            $tax = (float) $invoice->tax_amount;
            if ($tax != 0.0) {
                $taxAccount = (int) ($invoice->tax_account_id ?: $type->tax_account_id ?: Setting::get('tax_account_id'));
                if (! $taxAccount) {
                    throw new InvalidArgumentException('حدد حساب الضريبة في إعدادات تصميم الفاتورة.');
                }
                $lines[] = ['account_id' => $taxAccount, 'contra_account_id' => $account, 'amount' => -$sign * $tax, 'notes' => 'ضريبة '.$note];
            }
            // الدفع المتعدد: حساب كل وسيلة ⇄ الحساب (النقد على الصندوق، والبطاقة على المصرف...)
            $payments = InvoicePayment::where('invoice_id', $invoice->id)->get();
            foreach ($payments as $p) {
                if ((int) $p->account_id !== $account) {
                    $lines = array_merge($lines, $sign > 0
                        ? Ledger::pair((int) $p->account_id, $account, (float) $p->amount, 'دفعة '.$note)
                        : Ledger::pair($account, (int) $p->account_id, (float) $p->amount, 'دفعة '.$note));
                }
            }
            // الدفعة الواحدة: الصندوق ⇄ الحساب (لا حاجة إن كان الحساب هو الصندوق نفسه)
            $paid = (float) $invoice->paid_amount;
            if ($payments->isEmpty() && $paid > 0 && $invoice->account_id && (int) $invoice->account_id !== (int) $invoice->cash_account_id) {
                $cash = (int) $invoice->cash_account_id;
                $lines = array_merge($lines, $sign > 0
                    ? Ledger::pair($cash, $account, $paid, 'دفعة '.$note)
                    : Ledger::pair($account, $cash, $paid, 'دفعة '.$note));
            }
        }

        // النفقات (أجور شحن وغيرها): قيد مستقل بين الحسابين المحددين
        $expense = (float) $invoice->expense_amount;
        if ($expense > 0 && $invoice->expense_debit_account_id && $invoice->expense_credit_account_id && $kind !== Invoice::MANUFACTURING) {
            $lines = array_merge($lines, Ledger::pair((int) $invoice->expense_debit_account_id, (int) $invoice->expense_credit_account_id,
                $expense, 'نفقات '.Invoice::kindName($kind).' رقم '.$invoice->serial_no));
        }

        // قيد بسطرين فقط بالحساب نفسه (فاتورة نقدية بلا حساب) يُلغى أثره؛ نُبقي القيد للكشوفات
        return count($lines) >= 2 ? $lines : [];
    }
}
