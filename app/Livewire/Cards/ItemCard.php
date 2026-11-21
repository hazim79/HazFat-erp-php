<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemBonus;
use App\Models\Company\ItemComponent;
use App\Support\Inventory\InvoiceService;
use App\Models\Company\ItemCategory;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemPricingRule;
use App\Models\Company\ItemType;
use App\Models\Company\ItemUnit;
use App\Models\Company\Setting;
use App\Support\ItemPricing;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة مادة (MatCard في المرجع): الوحدات والأسعار والتسعير والباركود والهدايا. */
#[Title('فتح وتعديل بطاقة مادة')]
class ItemCard extends CardComponent
{
    public const MAX_UNITS = 3;

    public const LEVELS = 5;

    public string $tab = 'units';

    /** @var list<array{name:string,factor:float|string,barcodes:string}> */
    public array $units = [];

    /** @var array<int, array<int, float|string|null>> [unit_no][level] */
    public array $prices = [];

    /** @var array<int, array{base:string,percent:float|string}> [level] */
    public array $rules = [];

    /** @var list<array{bonus_item_id:?int,min_qty:mixed,bonus_qty:mixed,is_free:bool}> */
    public array $bonuses = [];

    /** @var list<array{component_item_id:mixed, unit_no:mixed, qty:mixed}> مكوّنات المادة المجمّعة أو الوجبة */
    public array $components = [];

    protected function model(): string
    {
        return Item::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'code', 'name_en', 'scientific_name'];
    }

    /** البحث يقبل الباركود أيضاً. */
    public function find(): void
    {
        $hit = Item::findByBarcode($this->search);
        $hit ? $this->load($hit['item']->id) : parent::find();
    }

    protected function defaults(): array
    {
        return [
            'id' => ((int) Item::max('id')) + 1, 'code' => null, 'name' => '', 'name_en' => null, 'scientific_name' => null,
            'category_id' => null, 'item_type_id' => 1, 'tax_rate' => 0, 'min_qty' => 0, 'max_qty' => 0, 'rounding' => 0,
            'regular_price' => 0, 'inventory_price' => 0, 'sales_account_id' => null, 'purchase_account_id' => null,
            'formula' => null, 'copy_previous_qty' => false, 'tag1' => null, 'tag2' => null, 'tag3' => null, 'tag4' => null,
            'reconcile_qty' => null, 'reconcile_date' => null, 'is_active' => true,
        ];
    }

    public function newRecord(): void
    {
        parent::newRecord();
        $this->units = [['name' => 'قطعة', 'factor' => 1, 'barcodes' => '']];
        $this->prices = [1 => array_fill(1, self::LEVELS, null)];
        $this->rules = array_fill(1, self::LEVELS, ['base' => 'fixed', 'percent' => 0]);
        $this->bonuses = [];
        $this->components = [];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        foreach (['tax_rate', 'min_qty', 'max_qty', 'rounding', 'regular_price', 'inventory_price', 'reconcile_qty'] as $k) {
            $data[$k] = $record->{$k} === null ? null : (float) $record->{$k};
        }
        $data['reconcile_date'] = $record->reconcile_date?->toDateString();

        return $data;
    }

    protected function afterLoad(CompanyModel $record): void
    {
        /** @var Item $record */
        $record->load('units', 'prices', 'pricingRules', 'barcodes', 'bonuses', 'components');
        $this->components = $record->components->map(fn ($c) => [
            'component_item_id' => (string) $c->component_item_id, 'unit_no' => $c->unit_no, 'qty' => (float) $c->qty,
        ])->values()->all();

        $this->units = $record->units->map(fn (ItemUnit $u) => [
            'name' => $u->name,
            'factor' => (float) $u->factor,
            'barcodes' => $record->barcodes->where('unit_no', $u->unit_no)->pluck('barcode')->join("\n"),
        ])->values()->all() ?: [['name' => 'قطعة', 'factor' => 1, 'barcodes' => '']];

        $this->prices = [];
        foreach ($this->units as $i => $_) {
            foreach (range(1, self::LEVELS) as $level) {
                $p = $record->prices->where('unit_no', $i + 1)->firstWhere('level', $level);
                $this->prices[$i + 1][$level] = $p ? (float) $p->price : null;
            }
        }

        $this->rules = [];
        foreach (range(1, self::LEVELS) as $level) {
            $r = $record->pricingRules->firstWhere('level', $level);
            $this->rules[$level] = ['base' => $r->base ?? 'fixed', 'percent' => $r ? (float) $r->percent : 0];
        }

        $this->bonuses = $record->bonuses->map(fn (ItemBonus $b) => [
            'bonus_item_id' => $b->bonus_item_id, 'min_qty' => (float) $b->min_qty,
            'bonus_qty' => (float) $b->bonus_qty, 'is_free' => $b->is_free,
        ])->values()->all();
    }

    public function addUnit(): void
    {
        if (count($this->units) < self::MAX_UNITS) {
            $this->units[] = ['name' => '', 'factor' => 1, 'barcodes' => ''];
            $this->prices[count($this->units)] = array_fill(1, self::LEVELS, null);
        }
    }

    public function removeUnit(int $index): void
    {
        if ($index === 0 || ! isset($this->units[$index])) {
            return;
        }
        array_splice($this->units, $index, 1);
        $prices = [];
        foreach (array_values(array_filter($this->prices, fn ($k) => $k !== $index + 1, ARRAY_FILTER_USE_KEY)) as $i => $row) {
            $prices[$i + 1] = $row;
        }
        $this->prices = $prices;
    }

    public function addBonus(): void
    {
        $this->bonuses[] = ['bonus_item_id' => null, 'min_qty' => 1, 'bonus_qty' => 1, 'is_free' => true];
    }

    public function removeBonus(int $index): void
    {
        array_splice($this->bonuses, $index, 1);
    }

    /** يحسب الأسعار غير الثابتة من قواعد التسعير (يحاكي "تسعير المادة" في المرجع). */
    public function addComponent(): void
    {
        $this->components[] = ['component_item_id' => '', 'unit_no' => 1, 'qty' => 1];
    }

    public function removeComponent(int $index): void
    {
        array_splice($this->components, $index, 1);
    }

    private function isCompositeType(): bool
    {
        return in_array(ItemType::whereKey((int) ($this->form['item_type_id'] ?? 0))->value('behavior'), ['kit', 'meal'], true);
    }

    /** كلفة الوحدة الأساسية من المكوّنات كما هي في الشاشة (قبل الحفظ). */
    private function componentsCost(): float
    {
        $rows = array_values(array_filter($this->components, fn ($c) => (int) ($c['component_item_id'] ?? 0) > 0));

        return (new Item)->componentCost($rows);
    }

    public function recalculate(): void
    {
        $item = new Item(array_map(fn ($v) => $v === '' ? 0 : $v, $this->form));
        if ($this->recordId) {
            $stored = Item::find($this->recordId);
            $item->avg_cost = $stored->avg_cost;
            $item->last_cost = $stored->last_cost;
            $item->max_cost = $stored->max_cost;
        }
        // المادة المجمّعة/الوجبة: الكلفة الحقيقية من مكوّناتها
        if ($this->isCompositeType()) {
            $item->avg_cost = $item->last_cost = $item->max_cost = $this->componentsCost();
        }

        foreach ($this->rules as $level => $rule) {
            $base = ItemPricing::compute($item, $rule['base'], (float) $rule['percent']);
            if ($base === null) {
                continue;
            }
            foreach ($this->units as $i => $unit) {
                $this->prices[$i + 1][$level] = ItemPricing::round($base * (float) $unit['factor'], (float) $item->rounding);
            }
        }
        $this->message = 'تم حساب الأسعار من قواعد التسعير. احفظ البطاقة لاعتمادها.';
    }

    protected function rules(): array
    {
        $leafs = Account::where('is_group', false)->pluck('id')->all();

        return [
            'form.id' => ['required', 'integer', 'min:1', 'max:4000000000', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.items', 'id')],
            'form.code' => ['nullable', 'string', 'max:30'],
            'form.name' => 'required|string|max:150',
            'form.name_en' => 'nullable|string|max:150',
            'form.scientific_name' => 'nullable|string|max:150',
            'form.category_id' => 'nullable|integer|exists:company.item_categories,id',
            'form.item_type_id' => 'required|integer|exists:company.item_types,id',
            'form.tax_rate' => 'nullable|numeric|min:0|max:100',
            'form.min_qty' => 'nullable|numeric|min:0',
            'form.max_qty' => 'nullable|numeric|min:0',
            'form.rounding' => 'nullable|numeric|min:0',
            'form.regular_price' => 'nullable|numeric|min:0',
            'form.inventory_price' => 'nullable|numeric|min:0',
            'form.sales_account_id' => ['nullable', 'integer', Rule::in($leafs)],
            'form.purchase_account_id' => ['nullable', 'integer', Rule::in($leafs)],
            'form.formula' => 'nullable|string|max:100',
            'form.copy_previous_qty' => 'boolean',
            'form.tag1' => 'nullable|string|max:60', 'form.tag2' => 'nullable|string|max:60',
            'form.tag3' => 'nullable|string|max:60', 'form.tag4' => 'nullable|string|max:60',
            'form.reconcile_qty' => 'nullable|numeric',
            'form.reconcile_date' => 'nullable|date',
            'form.is_active' => 'boolean',
            'units' => 'required|array|min:1|max:'.self::MAX_UNITS,
            'units.*.name' => 'required|string|max:30',
            'units.*.factor' => 'required|numeric|gt:0',
            'units.*.barcodes' => 'nullable|string|max:2000',
            'prices.*.*' => 'nullable|numeric|min:0',
            'rules.*.base' => ['required', Rule::in(array_keys(ItemPricingRule::BASES))],
            'rules.*.percent' => 'nullable|numeric|min:-100|max:10000',
            'bonuses' => 'array|max:10',
            'bonuses.*.bonus_item_id' => 'required|integer|exists:company.items,id',
            'bonuses.*.min_qty' => 'required|numeric|gt:0',
            'bonuses.*.bonus_qty' => 'required|numeric|gt:0',
            'bonuses.*.is_free' => 'boolean',
            'components' => 'array|max:100',
            'components.*.component_item_id' => 'required|integer|exists:company.items,id',
            'components.*.unit_no' => 'required|integer|min:1',
            'components.*.qty' => 'required|numeric|gt:0',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.item'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('item.'.$k)])->all() + [
            'units.*.name' => lbl('item.unit_name'), 'units.*.factor' => lbl('item.factor'),
            'bonuses.*.bonus_item_id' => lbl('item.bonus_item'), 'bonuses.*.min_qty' => lbl('item.bonus_min'),
            'bonuses.*.bonus_qty' => lbl('item.bonus_qty'),
        ];
    }

    /** @return array<int, list<string>> [unit_no] => barcodes */
    private function parsedBarcodes(): array
    {
        $out = [];
        foreach ($this->units as $i => $unit) {
            $codes = preg_split('/[\s,،]+/u', (string) ($unit['barcodes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $out[$i + 1] = array_values(array_unique($codes));
        }

        return $out;
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Item $record */
        foreach (['tax_rate', 'min_qty', 'max_qty', 'rounding', 'regular_price', 'inventory_price'] as $k) {
            $data[$k] = $data[$k] ?? 0;
        }
        if ((float) $this->units[0]['factor'] !== 1.0) {
            throw new \InvalidArgumentException('عامل تحويل الوحدة الأساسية يجب أن يكون 1.');
        }

        $barcodes = $this->parsedBarcodes();
        $all = array_merge(...array_values($barcodes));
        if (count($all) !== count(array_unique($all))) {
            throw new \InvalidArgumentException('الباركود مكرر داخل البطاقة.');
        }
        $taken = ItemBarcode::whereIn('barcode', $all)->where('item_id', '!=', $record->getKey() ?? 0)->first();
        if ($taken) {
            throw new \InvalidArgumentException("الباركود {$taken->barcode} مستخدم في المادة {$taken->item_id}.");
        }
        if ($record->exists) {
            unset($data['id']);
        }
        $record->fill($data)->save();
        $id = $record->getKey();

        // الوحدات
        $count = count($this->units);
        foreach ($this->units as $i => $unit) {
            $u = ItemUnit::firstOrNew(['item_id' => $id, 'unit_no' => $i + 1]);
            $u->fill(['name' => $unit['name'], 'factor' => $unit['factor']])->save();
        }
        ItemUnit::where('item_id', $id)->where('unit_no', '>', $count)->get()->each->delete();

        // الأسعار
        foreach (range(1, $count) as $unitNo) {
            foreach (range(1, self::LEVELS) as $level) {
                $value = $this->prices[$unitNo][$level] ?? null;
                $p = ItemPrice::firstOrNew(['item_id' => $id, 'unit_no' => $unitNo, 'level' => $level]);
                $p->price = ($value === null || $value === '') ? 0 : $value;
                $p->save();
            }
        }
        ItemPrice::where('item_id', $id)->where('unit_no', '>', $count)->get()->each->delete();

        // قواعد التسعير
        foreach ($this->rules as $level => $rule) {
            $r = ItemPricingRule::firstOrNew(['item_id' => $id, 'level' => $level]);
            $r->fill(['base' => $rule['base'], 'percent' => $rule['percent'] === '' ? 0 : ($rule['percent'] ?? 0)])->save();
        }

        // الباركود
        $existing = ItemBarcode::where('item_id', $id)->get()->keyBy('barcode');
        foreach ($barcodes as $unitNo => $codes) {
            foreach ($codes as $code) {
                $row = $existing->pull($code) ?? new ItemBarcode(['barcode' => $code, 'item_id' => $id]);
                $row->unit_no = $unitNo;
                $row->save();
            }
        }
        $existing->each->delete();

        // المكوّنات (للمادة المجمّعة والوجبة فقط)
        ItemComponent::where('item_id', $id)->get()->each->delete();
        if ($this->isCompositeType()) {
            foreach (array_values($this->components) as $i => $c) {
                if ((int) $c['component_item_id'] === (int) $id) {
                    throw new \InvalidArgumentException('لا تكون المادة مكوّناً لنفسها.');
                }
                ItemComponent::create(['item_id' => $id, 'line_no' => $i + 1, 'component_item_id' => (int) $c['component_item_id'],
                    'unit_no' => (int) ($c['unit_no'] ?: 1), 'qty' => (float) $c['qty']]);
            }
            InvoiceService::explode($id, 1);   // يرفض المكوّنات الدائرية
            $record->avg_cost = $record->componentCost();
            $record->save();
        }

        // المواد الإضافية
        ItemBonus::where('item_id', $id)->get()->each->delete();
        foreach ($this->bonuses as $b) {
            ItemBonus::create([
                'item_id' => $id, 'bonus_item_id' => $b['bonus_item_id'],
                'min_qty' => $b['min_qty'], 'bonus_qty' => $b['bonus_qty'], 'is_free' => (bool) $b['is_free'],
            ]);
        }
    }

    protected function destroy(CompanyModel $record): void
    {
        foreach ([ItemBarcode::class, ItemPrice::class, ItemPricingRule::class, ItemUnit::class, ItemBonus::class, ItemComponent::class] as $m) {
            $m::where('item_id', $record->getKey())->get()->each->delete();
        }
        $record->getConnection()->table('similar_group_items')->where('item_id', $record->getKey())->delete();
        $record->delete();
    }

    public function render()
    {
        $record = $this->recordId ? Item::find($this->recordId) : null;
        $categories = ItemCategory::orderBy('tree_code')->get(['id', 'name', 'tree_code']);

        return view('livewire.cards.item', [
            'record' => $record,
            'stock' => $record ? $record->stockByStore() : [],
            'similar' => $record ? $record->similarGroups()->with('items:id,name')->get() : collect(),
            'categories' => $categories,
            'types' => ItemType::orderBy('id')->get(['id', 'name']),
            'leafs' => Account::where('is_group', false)->orderBy('tree_code')->get(['id', 'name']),
            'items' => Item::orderBy('id')->limit(2000)->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', ['السعر 1', 'السعر 2', 'السعر 3', 'السعر 4', 'السعر 5']),
            'tagNames' => Setting::get('item_tag_names', []),
            'bases' => ItemPricingRule::BASES,
            'isComposite' => $this->isCompositeType(),
            'componentsCost' => $this->isCompositeType() ? $this->componentsCost() : 0,
            'componentUnits' => ItemUnit::whereIn('item_id', array_filter(array_map(fn ($c) => (int) $c['component_item_id'], $this->components)))
                ->orderBy('unit_no')->get()->groupBy('item_id'),
            'componentCosts' => Item::whereIn('id', array_filter(array_map(fn ($c) => (int) $c['component_item_id'], $this->components)))
                ->pluck('avg_cost', 'id'),
        ]);
    }
}
