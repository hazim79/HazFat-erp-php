<?php

namespace App\Livewire\Restaurant;

use App\Models\Company\DiningTable;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\KitchenStation;
use App\Models\Company\Modifier;
use App\Models\Company\PaymentMethod;
use App\Models\Company\PosShift;
use App\Models\Company\RestaurantOrder;
use App\Models\Company\RestaurantOrderLine;
use App\Support\Format;
use App\Support\Restaurant\RestaurantService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** شاشة الطلب: قائمة الطعام باللمس، والإضافات والملاحظات، والإرسال للمطبخ، والحساب، والدفع، ونقل الطاولة. */
#[Layout('layouts.pos')]
#[Title('شاشة الطلب')]
class OrderScreen extends Component
{
    #[\Livewire\Attributes\Locked]
    public int $orderId;

    public ?string $category = null;

    /** نافذة الإضافات للمادة المختارة. */
    public ?int $pickItem = null;

    public array $pickMods = [];

    public string $pickNotes = '';

    public string $pickQty = '1';

    public bool $paying = false;

    public array $payments = [];

    public string $tendered = '';

    public bool $transferring = false;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(int $id): void
    {
        $this->orderId = RestaurantOrder::findOrFail($id)->id;
    }

    private function order(): RestaurantOrder
    {
        return RestaurantOrder::findOrFail($this->orderId);
    }

    private function attempt(callable $action, ?string $done = null): void
    {
        $this->error = null;
        try {
            $action();
            $this->message = $done;
        } catch (InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** لمس مادة: إن كان لها إضافات تُفتح نافذتها، وإلا تُضاف مباشرة. */
    public function tapItem(int $itemId): void
    {
        $hasMods = DB::connection('company')->table('item_modifiers')->where('item_id', $itemId)->exists();
        if ($hasMods) {
            $this->pickItem = $itemId;
            $this->pickMods = [];
            $this->pickNotes = '';
            $this->pickQty = '1';

            return;
        }
        $this->attempt(fn () => RestaurantService::addLine($this->order(), $itemId));
    }

    public function addPicked(): void
    {
        if (! $this->pickItem) {
            return;
        }
        $this->attempt(fn () => RestaurantService::addLine($this->order(), $this->pickItem, max(0.001, (float) ($this->pickQty ?: 1)),
            array_map('intval', $this->pickMods), $this->pickNotes ?: null));
        $this->pickItem = null;
    }

    /** ملاحظة لمادة بلا إضافات معرّفة (زر "ملاحظة"). */
    public function withNote(int $itemId): void
    {
        $this->pickItem = $itemId;
        $this->pickMods = [];
        $this->pickNotes = '';
        $this->pickQty = '1';
    }

    public function changeQty(int $lineId, float $delta): void
    {
        $line = RestaurantOrderLine::where('order_id', $this->orderId)->findOrFail($lineId);
        $this->attempt(fn () => RestaurantService::setQty($line, (float) $line->qty + $delta));
    }

    public function voidLine(int $lineId, ?string $reason = null): void
    {
        $line = RestaurantOrderLine::where('order_id', $this->orderId)->findOrFail($lineId);
        $this->attempt(fn () => RestaurantService::voidLine($line, Auth::user(), $reason), 'أُلغي الصنف.');
    }

    /** F5: إرسال الأسطر الجديدة للمطبخ، وطباعة تذكرة لكل قسم له طابعة. */
    public function send(): void
    {
        $this->attempt(function () {
            $tickets = RestaurantService::send($this->order());
            if (! $tickets) {
                throw new InvalidArgumentException('لا أصناف جديدة للإرسال.');
            }
            $printers = KitchenStation::whereIn('output', ['printer', 'both'])->pluck('id')->all();
            foreach ($tickets as $station => $lines) {
                if (in_array($station, $printers, true) || $station === 0) {
                    $this->dispatch('rs-print', url: route('print.kitchen', ['id' => $this->orderId, 'lines' => implode(',', $lines)]));
                }
            }
        }, 'أُرسلت الأصناف للمطبخ.');
    }

    public function printBill(): void
    {
        $this->dispatch('rs-print', url: route('print.bill', ['id' => $this->orderId]));
    }

    public function transfer(int $tableId): void
    {
        $this->attempt(fn () => RestaurantService::transfer($this->order(), $tableId), 'نُقل الطلب.');
        $this->transferring = false;
    }

    public function cancelOrder(?string $reason = null): void
    {
        $this->attempt(function () use ($reason) {
            RestaurantService::cancel($this->order(), Auth::user(), $reason);
            $this->redirectRoute('restaurant.tables', navigate: false);
        });
    }

    private function shift(): ?PosShift
    {
        return PosShift::where('user_id', Auth::id())->whereNull('closed_at')->latest('id')->first();
    }

    public function startPayment(): void
    {
        $this->error = null;
        if (! Auth::user()->hasPermission('pos.cashier') || ! $this->shift()) {
            $this->error = 'الدفع يحتاج وردية كاشير مفتوحة لك (من الورديات).';

            return;
        }
        $this->paying = true;
        $this->payments = [PaymentMethod::where('kind', 'cash')->value('id') => (string) round($this->order()->total(), 4)];
        $this->tendered = '';
    }

    public function payWith(int $methodId): void
    {
        $paid = array_sum(array_map(fn ($v) => (float) ($v ?: 0), array_diff_key($this->payments, [$methodId => 0])));
        $this->payments[$methodId] = (string) max(0, round($this->order()->total() - $paid, 4));
    }

    public function finish(): void
    {
        $this->attempt(function () {
            $shift = $this->shift();
            if (! Auth::user()->hasPermission('pos.cashier') || ! $shift) {
                throw new InvalidArgumentException('الدفع يحتاج صلاحية الكاشير ووردية مفتوحة لك (من الورديات).');
            }
            $invoice = RestaurantService::pay($this->order(), $shift, array_filter(array_map(fn ($v) => (float) ($v ?: 0), $this->payments)));
            $this->dispatch('rs-print', url: route('print.invoice', ['id' => $invoice->id, 'paper' => '80mm']));
            session()->flash('rs-message', 'دُفع الطلب — فاتورة رقم '.$invoice->serial_no.' — '.Format::plain($invoice->net));
            $this->redirectRoute('restaurant.tables', navigate: false);
        });
    }

    public function render()
    {
        $order = $this->order();
        // قائمة الطعام: المواد المباعة فقط (المواد الأولية لا تظهر)، والأصناف التي فيها مواد مباعة
        $sellable = Item::where('is_active', true)
            ->whereIn('item_type_id', fn ($q) => $q->select('id')->from('item_types')->where('behavior', '!=', 'raw'));
        $codes = ItemCategory::whereIn('id', (clone $sellable)->whereNotNull('category_id')->distinct()->pluck('category_id'))->pluck('tree_code');
        $roots = ItemCategory::whereNull('parent_id')->orderBy('tree_code')->get(['id', 'name', 'tree_code'])
            ->filter(fn ($c) => $codes->contains(fn ($code) => $code === $c->tree_code || str_starts_with($code, $c->tree_code.'.')))
            ->pluck('name', 'id');
        $this->category ??= (string) $roots->keys()->first();
        $code = ItemCategory::whereKey((int) $this->category)->value('tree_code');
        $items = (clone $sellable)
            ->whereIn('category_id', ItemCategory::where('tree_code', $code)->orWhere('tree_code', 'like', $code.'.%')->pluck('id'))
            ->orderBy('name')->limit(80)->get(['id', 'name']);
        $level = (int) RestaurantService::settings()['price_level'];

        return view('livewire.restaurant.order', [
            'order' => $order,
            'lines' => $order->lines()->with('item:id,name')->get(),
            'table' => $order->table_id ? DiningTable::find($order->table_id) : null,
            'categories' => $roots,
            'items' => $items,
            'prices' => \App\Models\Company\ItemPrice::whereIn('item_id', $items->pluck('id'))->where('unit_no', 1)->where('level', $level)->pluck('price', 'item_id'),
            'pickName' => $this->pickItem ? Item::whereKey($this->pickItem)->value('name') : null,
            'pickModifiers' => $this->pickItem ? Modifier::where('is_active', true)
                ->whereIn('id', DB::connection('company')->table('item_modifiers')->where('item_id', $this->pickItem)->pluck('modifier_id'))->get() : collect(),
            'freeTables' => $this->transferring ? DiningTable::where('is_active', true)
                ->whereNotIn('id', RestaurantOrder::where('status', 'open')->whereNotNull('table_id')->pluck('table_id'))->orderBy('id')->pluck('name', 'id') : collect(),
            'methods' => $this->paying ? PaymentMethod::where('is_active', true)->orderBy('sort')->get() : collect(),
            'total' => $order->total(),
            'canVoid' => Auth::user()->hasPermission('restaurant.void_sent'),
        ]);
    }
}
