<?php

namespace App\Livewire\Pos;

use App\Models\Company\Account;
use App\Models\Company\HeldInvoice;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\LoyaltyCard;
use App\Models\Company\PaymentMethod;
use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Support\Format;
use App\Support\Pos\PosService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * شاشة الكاشير (لمس ولوحة مفاتيح وقارئ باركود وميزان).
 * F2 الكمية · F4 البحث · F5 الدفع · F6 تعليق · F7 استرجاع · F8 حذف السطر · F9 مردود · Esc إلغاء.
 */
#[Layout('layouts.pos')]
#[Title('شاشة الكاشير')]
class Cashier extends Component
{
    #[\Livewire\Attributes\Locked]
    public int $terminalId = 0;

    #[\Livewire\Attributes\Locked]
    public ?int $shiftId = null;

    /** @var list<array{item_id:int, name:string, unit_no:int, unit_name:string, qty:float, price:float, line_discount:float}> */
    public array $cart = [];

    public ?int $selectedLine = null;

    public string $scan = '';

    public bool $returnMode = false;

    public string $customerId = '';

    public string $cardNo = '';

    /** تُضبط بعد التحقق من رقم البطاقة فقط (applyCard)، فلا يختار المتصفح بطاقة غيره. */
    #[\Livewire\Attributes\Locked]
    public ?int $cardId = null;

    public string $discount = '';

    public ?string $category = null;

    public bool $paying = false;

    /** @var array<int, string> رقم وسيلة الدفع => المبلغ */
    public array $payments = [];

    public string $tendered = '';

    public ?int $lastInvoiceId = null;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $shift = PosShift::where('user_id', Auth::id())->whereNull('closed_at')->latest('id')->first();
        if (! $shift) {
            $this->redirectRoute('pos.shifts', navigate: false);

            return;
        }
        $this->shiftId = $shift->id;
        $this->terminalId = $shift->terminal_id;
        $this->publish();
    }

    private function terminal(): PosTerminal
    {
        return PosTerminal::findOrFail($this->terminalId);
    }

    /** وردية المستخدم نفسه المفتوحة فقط. */
    private function shift(): PosShift
    {
        return PosShift::where('user_id', Auth::id())->whereNull('closed_at')->find($this->shiftId)
            ?? throw new InvalidArgumentException('الوردية مغلقة أو ليست لك؛ افتح وردية من شاشة الورديات.');
    }

    // ─── السلة ───────────────────────────────────────────────

    /** Enter في حقل المسح: باركود أو باركود ميزان أو رقم مادة أو رمزها؛ وإلا بحث بالاسم. */
    public function scanCode(): void
    {
        $this->error = $this->message = null;
        $code = trim($this->scan);
        if ($code === '') {
            return;
        }
        // "3*" قبل المادة = كمية (كما في أجهزة الكاشير)
        $qty = null;
        if (preg_match('/^(\d+(?:\.\d+)?)\*(.+)$/', $code, $m)) {
            $qty = (float) $m[1];
            $code = trim($m[2]);
        }
        $hit = PosService::scan($this->terminal(), $code);
        if (! $hit) {
            $this->error = "لا توجد مادة: {$code}";
            $this->scan = '';

            return;
        }
        $item = $hit['item'];
        $price = $this->priceOf($item, $hit['unit_no']);
        if (isset($hit['amount']) && $price > 0) {
            $hit['qty'] = round($hit['amount'] / $price, 3);
        }
        $this->addItem($item->id, $hit['unit_no'], $qty ?? $hit['qty'] ?? 1);
        $this->scan = '';
    }

    public function addItem(int $itemId, int $unitNo = 1, float $qty = 1): void
    {
        $item = Item::with(['units', 'prices'])->find($itemId);
        if (! $item || ! $item->is_active) {
            $this->error = 'المادة غير موجودة أو موقوفة.';

            return;
        }
        $unit = $item->units->firstWhere('unit_no', $unitNo) ?? $item->units->first();
        // المادة نفسها بالوحدة نفسها تُجمع في سطر واحد (إلا مواد الميزان)
        foreach ($this->cart as $i => $line) {
            if ($line['item_id'] === $item->id && $line['unit_no'] === $unit->unit_no && floor($qty) == $qty) {
                $this->cart[$i]['qty'] = round($line['qty'] + $qty, 3);
                $this->selectedLine = $i;
                $this->publish();

                return;
            }
        }
        $this->cart[] = ['item_id' => $item->id, 'name' => $item->name, 'unit_no' => $unit->unit_no, 'unit_name' => $unit->name,
            'qty' => round($qty, 3), 'price' => $this->priceOf($item, $unit->unit_no), 'line_discount' => 0];
        $this->selectedLine = array_key_last($this->cart);
        $this->publish();
    }

    private function priceOf(Item $item, int $unitNo): float
    {
        $item->loadMissing('prices');
        $level = (int) $this->terminal()->price_level;
        if ($this->customerId !== '' && ($own = Account::whereKey((int) $this->customerId)->value('default_price_level'))) {
            $level = (int) $own;
        }

        return $item->price($unitNo, $level) ?: $item->price($unitNo, 1);
    }

    public function select(int $i): void
    {
        $this->selectedLine = isset($this->cart[$i]) ? $i : null;
    }

    public function changeQty(int $i, float $delta): void
    {
        if (! isset($this->cart[$i])) {
            return;
        }
        $qty = round($this->cart[$i]['qty'] + $delta, 3);
        $qty <= 0 ? $this->removeLine($i) : $this->cart[$i]['qty'] = $qty;
        $this->publish();
    }

    /** F2: كمية السطر المختار. */
    public function setQty(int $i, $qty): void
    {
        if (isset($this->cart[$i]) && is_numeric($qty) && (float) $qty > 0) {
            $this->cart[$i]['qty'] = round((float) $qty, 3);
            $this->publish();
        }
    }

    public function setPrice(int $i, $price): void
    {
        if (! Auth::user()->hasPermission('pos.price_change')) {
            $this->error = 'لا تملك صلاحية تعديل السعر في الكاشير.';

            return;
        }
        if (isset($this->cart[$i]) && is_numeric($price) && (float) $price >= 0) {
            $this->cart[$i]['price'] = round((float) $price, 4);
            $this->publish();
        }
    }

    public function removeLine(?int $i = null): void
    {
        $i ??= $this->selectedLine ?? array_key_last($this->cart);
        if ($i === null || ! isset($this->cart[$i])) {
            return;
        }
        array_splice($this->cart, $i, 1);
        $this->selectedLine = $this->cart ? min($i, count($this->cart) - 1) : null;
        $this->publish();
    }

    public function clearCart(): void
    {
        $this->reset(['cart', 'selectedLine', 'customerId', 'cardNo', 'cardId', 'discount', 'paying', 'payments', 'tendered', 'returnMode']);
        $this->publish();
    }

    public function toggleReturn(): void
    {
        $this->returnMode = ! $this->returnMode;
        $this->publish();
    }

    public function updatedCustomerId(): void
    {
        foreach ($this->cart as $i => $line) {
            $this->cart[$i]['price'] = $this->priceOf(Item::with('prices')->find($line['item_id']), $line['unit_no']);
        }
        $this->publish();
    }

    public function updatedDiscount(): void
    {
        if ($this->discount !== '' && ! Auth::user()->hasPermission('pos.discount')) {
            $this->discount = '';
            $this->error = 'لا تملك صلاحية الحسم في الكاشير.';
        }
        $this->publish();
    }

    /** بطاقة الولاء برقمها أو بهاتف صاحبها. */
    public function applyCard(): void
    {
        $this->error = null;
        $card = LoyaltyCard::where('is_active', true)->where(fn ($q) => $q->where('card_no', trim($this->cardNo))->orWhere('phone', trim($this->cardNo)))->first();
        if (! $card) {
            $this->cardId = null;
            $this->error = 'بطاقة الولاء غير موجودة.';

            return;
        }
        $this->cardId = $card->id;
        if ($card->account_id && $this->customerId === '') {
            $this->customerId = (string) $card->account_id;
        }
        $this->message = "بطاقة {$card->name}: ".Format::plain($card->points, 0).' نقطة';
    }

    // ─── الدفع ───────────────────────────────────────────────

    public function totals(): array
    {
        $total = 0.0;
        foreach ($this->cart as $l) {
            $total += $l['qty'] * $l['price'] - $l['line_discount'];
        }
        $discount = min($total, (float) ($this->discount ?: 0));

        return ['count' => count($this->cart), 'total' => round($total, 4), 'discount' => $discount, 'net' => round($total - $discount, 4)];
    }

    /** F5: فتح الدفع بالمبلغ كاملاً نقداً. */
    public function startPayment(): void
    {
        $this->error = null;
        if (! $this->cart) {
            $this->error = 'السلة فارغة.';

            return;
        }
        $this->paying = true;
        $this->payments = [PaymentMethod::where('kind', 'cash')->value('id') => (string) $this->totals()['net']];
        $this->tendered = '';
    }

    /** زر وسيلة: يضع المتبقي كله عليها. */
    public function payWith(int $methodId): void
    {
        $paid = array_sum(array_map(fn ($v) => (float) ($v ?: 0), array_diff_key($this->payments, [$methodId => 0])));
        $this->payments[$methodId] = (string) max(0, round($this->totals()['net'] - $paid, 4));
    }

    public function finish(): void
    {
        $this->error = $this->message = null;
        $payments = array_filter(array_map(fn ($v) => (float) ($v ?: 0), $this->payments));
        $user = Auth::user();
        try {
            $invoice = PosService::checkout($this->terminal(), $this->shift(), $this->trustedCart(), $payments, [
                'return' => $this->returnMode, 'account_id' => $this->customerId !== '' ? (int) $this->customerId : null,
                'loyalty_card_id' => $this->cardId,
                'discount' => $user->hasPermission('pos.discount') ? (float) ($this->discount ?: 0) : 0,
            ]);
        } catch (InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $change = (float) ($this->tendered ?: 0) - (float) ($payments[PaymentMethod::where('kind', 'cash')->value('id')] ?? 0);
        $this->lastInvoiceId = $invoice->id;
        $this->clearCart();
        $this->message = ($invoice->kind === 2 ? 'مردود' : 'فاتورة').' رقم '.$invoice->serial_no.' — الصافي '.Format::plain($invoice->net)
            .($change > 0 ? ' — الباقي للزبون '.Format::plain($change) : '');
        if ($this->terminal()->auto_print) {
            $this->dispatch('pos-print', url: route('print.invoice', ['id' => $invoice->id, 'paper' => $this->terminal()->receipt_paper]));
        }
    }

    /**
     * السلة كما تُحفظ: السلة خاصية في المتصفح يمكن تعديلها، فالسعر يُعاد من بطاقة المادة لمن لا يملك صلاحية تعديل السعر،
     * ولا حسم على السطر من الكاشير.
     */
    private function trustedCart(): array
    {
        $canPrice = Auth::user()->hasPermission('pos.price_change');
        $out = [];
        foreach ($this->cart as $line) {
            $item = Item::with(['units', 'prices'])->find((int) ($line['item_id'] ?? 0));
            if (! $item || ! $item->units->firstWhere('unit_no', (int) ($line['unit_no'] ?? 1))) {
                throw new InvalidArgumentException('سطر غير صالح في السلة.');
            }
            $out[] = ['item_id' => $item->id, 'unit_no' => (int) $line['unit_no'], 'qty' => (float) $line['qty'],
                'price' => $canPrice ? (float) $line['price'] : $this->priceOf($item, (int) $line['unit_no']), 'line_discount' => 0];
        }

        return $out;
    }

    // ─── التعليق والاسترجاع ─────────────────────────────────────

    /** F6: تعليق الفاتورة الحالية (يخدم الكاشير زبوناً آخر ثم يعود إليها). */
    public function hold(): void
    {
        if (! $this->cart) {
            return;
        }
        HeldInvoice::create(['terminal_id' => $this->terminalId, 'user_id' => Auth::id(),
            'label' => now()->format('H:i').' — '.count($this->cart).' مادة — '.Format::plain($this->totals()['net']),
            'payload' => ['cart' => $this->cart, 'customerId' => $this->customerId, 'cardId' => $this->cardId, 'discount' => $this->discount,
                'returnMode' => $this->returnMode]]);
        $this->clearCart();
        $this->message = 'عُلِّقت الفاتورة.';
    }

    /** F7: استرجاع فاتورة معلّقة (الحالية تُعلَّق إن لم تكن فارغة). */
    public function recall(int $id): void
    {
        $held = HeldInvoice::where('terminal_id', $this->terminalId)->find($id);
        if (! $held) {
            return;
        }
        if ($this->cart) {
            $this->hold();
        }
        $p = $held->payload;
        $this->cart = $p['cart'];
        $this->customerId = (string) ($p['customerId'] ?? '');
        $this->cardId = $p['cardId'] ?? null;
        $this->discount = (string) ($p['discount'] ?? '');
        $this->returnMode = (bool) ($p['returnMode'] ?? false);
        $held->delete();
        $this->message = 'استُرجعت الفاتورة المعلّقة.';
        $this->publish();
    }

    /** يحدّث شاشة الزبون. */
    private function publish(): void
    {
        if (! $this->terminalId) {
            return;
        }
        $t = $this->totals();
        Cache::put('pos-display-'.DB::connection('company')->getDatabaseName().'-'.$this->terminalId, [
            'lines' => array_map(fn ($l) => ['name' => $l['name'], 'qty' => $l['qty'], 'value' => $l['qty'] * $l['price'] - $l['line_discount']],
                array_slice($this->cart, -8)),
            'net' => $t['net'], 'count' => $t['count'], 'return' => $this->returnMode, 'at' => now()->timestamp,
        ], now()->addHours(12));
    }

    public function render()
    {
        $terminal = $this->terminalId ? $this->terminal() : null;
        $categories = ItemCategory::whereNull('parent_id')->orderBy('tree_code')->pluck('name', 'id');
        $buttons = $this->category
            ? Item::where('is_active', true)->whereIn('category_id', ItemCategory::where('tree_code', 'like',
                ItemCategory::whereKey((int) $this->category)->value('tree_code').'%')->pluck('id'))->orderBy('name')->limit(60)->get(['id', 'name'])
            : Item::whereIn('id', $terminal?->favorites ?? [])->get(['id', 'name']);

        return view('livewire.pos.cashier', [
            'terminal' => $terminal,
            'totals' => $this->totals(),
            'methods' => PaymentMethod::where('is_active', true)->orderBy('sort')->get(),
            'categories' => $categories,
            'buttons' => $buttons,
            'held' => $this->terminalId ? HeldInvoice::where('terminal_id', $this->terminalId)->latest('id')->get(['id', 'label']) : collect(),
            'customers' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'card' => $this->cardId ? LoyaltyCard::find($this->cardId) : null,
            'canDiscount' => Auth::user()->hasPermission('pos.discount'),
            'canPrice' => Auth::user()->hasPermission('pos.price_change'),
        ]);
    }
}
