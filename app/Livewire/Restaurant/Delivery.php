<?php

namespace App\Livewire\Restaurant;

use App\Models\Company\Driver;
use App\Models\Company\RestaurantOrder;
use App\Support\Restaurant\RestaurantService;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** التوصيل: طلبات التوصيل غير المسلّمة، وتعيين السائق، وخروجه وتسليمه. */
#[Layout('layouts.pos')]
#[Title('التوصيل')]
class Delivery extends Component
{
    public array $drivers = [];

    public ?string $error = null;

    public function out(int $orderId): void
    {
        $this->set($orderId, 'out', (int) ($this->drivers[$orderId] ?? 0) ?: null);
    }

    public function delivered(int $orderId): void
    {
        $this->set($orderId, 'delivered');
    }

    private function set(int $orderId, string $status, ?int $driver = null): void
    {
        $this->error = null;
        try {
            RestaurantService::setDelivery(RestaurantOrder::findOrFail($orderId), $status, $driver);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $orders = RestaurantOrder::where('type', 'delivery')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('delivery_status', '!=', 'delivered')->orWhereDate('delivered_at', today()))
            ->orderBy('id')->get();
        foreach ($orders as $o) {
            $this->drivers[$o->id] ??= (string) ($o->driver_id ?? '');
        }

        return view('livewire.restaurant.delivery', [
            'orders' => $orders,
            'driverNames' => Driver::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            'allDrivers' => Driver::pluck('name', 'id'),
        ]);
    }
}
