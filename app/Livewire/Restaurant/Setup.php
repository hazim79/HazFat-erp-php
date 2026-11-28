<?php

namespace App\Livewire\Restaurant;

use App\Models\Company\DiningTable;
use App\Models\Company\Driver;
use App\Models\Company\Hall;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\KitchenStation;
use App\Models\Company\Modifier;
use App\Models\Company\Setting;
use App\Support\Restaurant\RestaurantService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تعريفات المطعم: الصالات والطاولات، وأقسام المطبخ، والإضافات، والسائقون، وقسم كل مادة وإضافاتها، والسعر وأجور التوصيل. */
#[Title('تعريفات المطعم')]
class Setup extends Component
{
    public array $halls = [];

    public array $tables = [];

    public array $stations = [];

    public array $modifiers = [];

    public array $drivers = [];

    /** رقم المادة => [station, modifiers "1,2"] */
    public array $itemMap = [];

    public array $settings = [];

    public ?string $message = null;

    public function mount(): void
    {
        $this->halls = Hall::orderBy('sort')->orderBy('id')->get(['id', 'name', 'sort'])->toArray();
        $this->tables = DiningTable::orderBy('id')->get(['id', 'hall_id', 'name', 'seats', 'is_active'])->toArray();
        $this->stations = KitchenStation::orderBy('id')->get(['id', 'name', 'output'])->toArray();
        $this->modifiers = Modifier::orderBy('id')->get(['id', 'name', 'price', 'is_active'])->map(fn ($m) => ['price' => (float) $m->price] + $m->toArray())->all();
        $this->drivers = Driver::orderBy('id')->get(['id', 'name', 'phone', 'is_active'])->toArray();
        $links = DB::connection('company')->table('item_modifiers')->get()->groupBy('item_id');
        $this->itemMap = [];
        foreach (Item::where('is_active', true)->orderBy('id')->get(['id', 'kitchen_station_id']) as $item) {
            $this->itemMap[$item->id] = ['station' => (string) ($item->kitchen_station_id ?? ''),
                'mods' => ($links[$item->id] ?? collect())->pluck('modifier_id')->implode(',')];
        }
        $this->settings = RestaurantService::settings();
        $this->settings['delivery_fee_item_id'] = (string) ($this->settings['delivery_fee_item_id'] ?? '');
    }

    private static function next(array $rows): int
    {
        return max(array_merge([0], array_column($rows, 'id'))) + 1;
    }

    public function add(string $what): void
    {
        match ($what) {
            'hall' => $this->halls[] = ['id' => self::next($this->halls), 'name' => 'صالة', 'sort' => count($this->halls) + 1],
            'table' => $this->tables[] = ['id' => self::next($this->tables), 'hall_id' => $this->halls[0]['id'] ?? 1, 'name' => (string) self::next($this->tables), 'seats' => 4, 'is_active' => true],
            'station' => $this->stations[] = ['id' => self::next($this->stations), 'name' => 'قسم', 'output' => 'screen'],
            'modifier' => $this->modifiers[] = ['id' => self::next($this->modifiers), 'name' => 'إضافة', 'price' => 0, 'is_active' => true],
            'driver' => $this->drivers[] = ['id' => self::next($this->drivers), 'name' => 'سائق', 'phone' => '', 'is_active' => true],
            default => null,
        };
    }

    /** ينشئ مادة خدمية "أجور التوصيل" ويختارها. */
    public function createFeeItem(): void
    {
        $id = ((int) Item::max('id')) + 1;
        Item::create(['id' => $id, 'name' => 'أجور التوصيل', 'item_type_id' => 2]);
        ItemUnit::create(['item_id' => $id, 'unit_no' => 1, 'name' => 'خدمة', 'factor' => 1]);
        $this->settings['delivery_fee_item_id'] = (string) $id;
        $this->itemMap[$id] = ['station' => '', 'mods' => ''];
    }

    public function save(): void
    {
        $this->validate([
            'halls.*.name' => 'required|string|max:60',
            'tables.*.name' => 'required|string|max:30', 'tables.*.hall_id' => 'required|integer', 'tables.*.seats' => 'required|integer|min:1|max:99',
            'stations.*.name' => 'required|string|max:60', 'stations.*.output' => 'required|in:screen,printer,both',
            'modifiers.*.name' => 'required|string|max:60', 'modifiers.*.price' => 'nullable|numeric|min:0',
            'drivers.*.name' => 'required|string|max:60',
            'itemMap.*.mods' => ['nullable', 'regex:/^[\d,\s]*$/'],
            'settings.price_level' => 'required|integer|min:1|max:5',
            'settings.delivery_fee' => 'nullable|numeric|min:0',
            'settings.delivery_fee_item_id' => 'nullable|integer|exists:company.items,id',
        ], [], ['tables.*.name' => 'اسم الطاولة', 'itemMap.*.mods' => 'أرقام الإضافات']);

        DB::connection('company')->transaction(function () {
            foreach (['halls' => Hall::class, 'stations' => KitchenStation::class, 'modifiers' => Modifier::class, 'drivers' => Driver::class, 'tables' => DiningTable::class] as $prop => $model) {
                foreach ($this->{$prop} as $row) {
                    $record = $model::find($row['id']) ?? new $model(['id' => $row['id']]);
                    $record->fill(array_diff_key($row, array_flip(['created_at', 'updated_at'])))->save();
                }
            }
            $modifierIds = Modifier::pluck('id')->all();
            foreach ($this->itemMap as $itemId => $map) {
                Item::whereKey($itemId)->update(['kitchen_station_id' => $map['station'] !== '' ? (int) $map['station'] : null]);
                DB::connection('company')->table('item_modifiers')->where('item_id', $itemId)->delete();
                $ids = array_intersect(array_unique(array_filter(array_map('intval', preg_split('/[,\s]+/', (string) $map['mods'])))), $modifierIds);
                if ($ids) {
                    DB::connection('company')->table('item_modifiers')->insert(array_map(fn ($m) => ['item_id' => $itemId, 'modifier_id' => $m], array_values($ids)));
                }
            }
            Setting::put('restaurant', ['price_level' => (int) $this->settings['price_level'], 'delivery_fee' => (float) ($this->settings['delivery_fee'] ?: 0),
                'delivery_fee_item_id' => $this->settings['delivery_fee_item_id'] ? (int) $this->settings['delivery_fee_item_id'] : null]);
        });
        $this->message = 'تم حفظ تعريفات المطعم.';
        $this->mount();
    }

    public function render()
    {
        return view('livewire.restaurant.setup', [
            'itemNames' => Item::whereIn('id', array_keys($this->itemMap))->orderBy('id')->pluck('name', 'id'),
            'priceNames' => Setting::get('price_names', []),
            'serviceItems' => Item::whereIn('item_type_id', fn ($q) => $q->select('id')->from('item_types')->where('behavior', 'service'))->pluck('name', 'id'),
        ]);
    }
}
