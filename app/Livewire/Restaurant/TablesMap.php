<?php

namespace App\Livewire\Restaurant;

use App\Models\Company\Area;
use App\Models\Company\DiningTable;
use App\Models\Company\Hall;
use App\Models\Company\RestaurantOrder;
use App\Support\Restaurant\RestaurantService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** خريطة الطاولات: الصالات وطاولاتها بحالتها (فارغة، مشغولة، فيها أصناف جاهزة)، وطلبات السفري والتوصيل المفتوحة. */
#[Layout('layouts.pos')]
#[Title('خريطة الطاولات')]
class TablesMap extends Component
{
    public ?int $hallId = null;

    public bool $deliveryForm = false;

    public array $delivery = ['customer_name' => '', 'phone' => '', 'address' => '', 'area_id' => '', 'delivery_fee' => ''];

    public ?string $error = null;

    public function mount(): void
    {
        $this->hallId = Hall::orderBy('sort')->orderBy('id')->value('id');
        $this->delivery['delivery_fee'] = (string) RestaurantService::settings()['delivery_fee'];
    }

    public function openTable(int $tableId): void
    {
        $this->go(fn () => RestaurantService::openOrder('dine_in', $tableId, Auth::id()));
    }

    public function newTakeaway(): void
    {
        $this->go(fn () => RestaurantService::openOrder('takeaway', null, Auth::id()));
    }

    public function newDelivery(): void
    {
        $this->validate(['delivery.customer_name' => 'required|string|max:100', 'delivery.phone' => 'required|string|max:30',
            'delivery.address' => 'required|string|max:255', 'delivery.delivery_fee' => 'nullable|numeric|min:0'],
            [], ['delivery.customer_name' => 'اسم الزبون', 'delivery.phone' => 'الهاتف', 'delivery.address' => 'العنوان']);
        $this->go(fn () => RestaurantService::openOrder('delivery', null, Auth::id(), [
            'customer_name' => $this->delivery['customer_name'], 'phone' => $this->delivery['phone'], 'address' => $this->delivery['address'],
            'area_id' => $this->delivery['area_id'] ?: null, 'delivery_fee' => (float) ($this->delivery['delivery_fee'] ?: 0),
        ]));
    }

    private function go(callable $open): void
    {
        $this->error = null;
        try {
            $order = $open();
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->redirectRoute('restaurant.order', ['id' => $order->id], navigate: false);
    }

    public function render()
    {
        $open = RestaurantOrder::where('status', 'open')->with('lines')->get();
        $byTable = $open->whereNotNull('table_id')->keyBy('table_id');

        return view('livewire.restaurant.tables-map', [
            'halls' => Hall::orderBy('sort')->orderBy('id')->pluck('name', 'id'),
            'tables' => DiningTable::where('is_active', true)->where('hall_id', $this->hallId)->orderBy('id')->get(),
            'byTable' => $byTable,
            'others' => $open->whereNull('table_id')->sortBy('id'),
            'areas' => Area::orderBy('id')->pluck('name', 'id'),
        ]);
    }
}
