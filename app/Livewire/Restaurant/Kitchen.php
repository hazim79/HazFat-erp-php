<?php

namespace App\Livewire\Restaurant;

use App\Models\Company\DiningTable;
use App\Models\Company\KitchenStation;
use App\Models\Company\RestaurantOrder;
use App\Models\Company\RestaurantOrderLine;
use App\Support\Restaurant\RestaurantService;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** شاشة المطبخ: الأصناف المرسلة لكل قسم، مرتبة بوقت الإرسال، والمتأخر منها بارز. */
#[Layout('layouts.pos')]
#[Title('شاشة المطبخ')]
class Kitchen extends Component
{
    #[Url]
    public string $station = '';

    public const LATE_MINUTES = 15;

    public ?string $error = null;

    public function advance(int $lineId, string $status): void
    {
        $this->error = null;
        try {
            RestaurantService::advance(RestaurantOrderLine::findOrFail($lineId), $status);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** كل أسطر الطلب في هذا القسم جاهزة دفعة واحدة. */
    public function orderReady(int $orderId): void
    {
        foreach ($this->query()->where('order_id', $orderId)->whereIn('status', ['sent', 'preparing'])->get() as $line) {
            RestaurantService::advance($line, 'ready');
        }
    }

    private function query()
    {
        return RestaurantOrderLine::query()->whereIn('status', ['sent', 'preparing', 'ready'])
            ->when($this->station !== '', fn ($q) => $this->station === '0' ? $q->whereNull('station_id') : $q->where('station_id', (int) $this->station));
    }

    public function render()
    {
        $lines = $this->query()->with('item:id,name')->orderBy('sent_at')->get()->groupBy('order_id');
        $orders = RestaurantOrder::whereIn('id', $lines->keys())->get()->keyBy('id');

        return view('livewire.restaurant.kitchen', [
            'groups' => $lines,
            'orders' => $orders,
            'tables' => DiningTable::pluck('name', 'id'),
            'stations' => KitchenStation::orderBy('id')->pluck('name', 'id'),
        ]);
    }
}
