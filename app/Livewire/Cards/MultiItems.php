<?php

namespace App\Livewire\Cards;

use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemCategory;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemPricingRule;
use App\Models\Company\ItemType;
use App\Models\Company\ItemUnit;
use App\Models\Company\Setting;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/** توليد بطاقات مواد بشكل جماعي (MultiMatCard في المرجع). */
#[Title('توليد بطاقات مواد بشكل جماعي')]
class MultiItems extends Component
{
    public const ROWS = 10;

    public ?int $categoryId = null;

    public int $itemTypeId = 1;

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->resetRows();
    }

    private function resetRows(): void
    {
        $this->rows = array_fill(0, self::ROWS, [
            'name' => '', 'unit' => 'قطعة', 'barcode' => '', 'unit2' => '', 'factor2' => null,
            'p1' => null, 'p2' => null, 'p3' => null, 'p4' => null, 'p5' => null,
        ]);
    }

    public function addRows(): void
    {
        foreach (range(1, 5) as $_) {
            $this->rows[] = ['name' => '', 'unit' => 'قطعة', 'barcode' => '', 'unit2' => '', 'factor2' => null, 'p1' => null, 'p2' => null, 'p3' => null, 'p4' => null, 'p5' => null];
        }
    }

    public function save(): void
    {
        $this->reset('message', 'error');
        $this->validate([
            'categoryId' => 'nullable|integer|exists:company.item_categories,id',
            'itemTypeId' => 'required|integer|exists:company.item_types,id',
            'rows.*.name' => 'nullable|string|max:150',
            'rows.*.unit' => 'required_with:rows.*.name|nullable|string|max:30',
            'rows.*.barcode' => 'nullable|string|max:40',
            'rows.*.unit2' => 'nullable|string|max:30',
            'rows.*.factor2' => 'nullable|required_with:rows.*.unit2|numeric|gt:0',
            'rows.*.p1' => 'nullable|numeric|min:0', 'rows.*.p2' => 'nullable|numeric|min:0',
            'rows.*.p3' => 'nullable|numeric|min:0', 'rows.*.p4' => 'nullable|numeric|min:0',
            'rows.*.p5' => 'nullable|numeric|min:0',
        ], [], ['rows.*.name' => 'اسم المادة', 'rows.*.unit' => 'اسم الوحدة', 'rows.*.factor2' => 'عامل التحويل']);

        $rows = array_values(array_filter($this->rows, fn ($r) => trim((string) $r['name']) !== ''));
        if ($rows === []) {
            $this->error = 'اكتب اسم مادة واحدة على الأقل.';

            return;
        }
        $codes = array_values(array_filter(array_map(fn ($r) => trim((string) $r['barcode']), $rows)));
        if (count($codes) !== count(array_unique($codes))) {
            $this->error = 'يوجد باركود مكرر في الجدول.';

            return;
        }
        if ($taken = ItemBarcode::whereIn('barcode', $codes)->first()) {
            $this->error = "الباركود {$taken->barcode} مستخدم في المادة {$taken->item_id}.";

            return;
        }

        $created = DB::connection('company')->transaction(function () use ($rows) {
            $next = ((int) Item::max('id')) + 1;
            $ids = [];
            foreach ($rows as $r) {
                $item = Item::create(['id' => $next, 'name' => trim($r['name']), 'category_id' => $this->categoryId, 'item_type_id' => $this->itemTypeId]);
                ItemUnit::create(['item_id' => $next, 'unit_no' => 1, 'name' => $r['unit'] ?: 'قطعة', 'factor' => 1]);
                $units = 1;
                if (trim((string) $r['unit2']) !== '') {
                    ItemUnit::create(['item_id' => $next, 'unit_no' => 2, 'name' => $r['unit2'], 'factor' => $r['factor2']]);
                    $units = 2;
                }
                foreach (range(1, 5) as $level) {
                    $price = (float) ($r['p'.$level] ?? 0);
                    ItemPricingRule::create(['item_id' => $next, 'level' => $level, 'base' => 'fixed', 'percent' => 0]);
                    foreach (range(1, $units) as $u) {
                        $factor = $u === 1 ? 1 : (float) $r['factor2'];
                        ItemPrice::create(['item_id' => $next, 'unit_no' => $u, 'level' => $level, 'price' => $price * $factor]);
                    }
                }
                if (trim((string) $r['barcode']) !== '') {
                    ItemBarcode::create(['barcode' => trim($r['barcode']), 'item_id' => $next, 'unit_no' => 1]);
                }
                $ids[] = $item->id;
                $next++;
            }

            return $ids;
        });

        $this->message = 'تم توليد '.count($created).' مادة: من '.min($created).' إلى '.max($created).'.';
        $this->resetRows();
    }

    public function render()
    {
        return view('livewire.cards.multi-items', [
            'categories' => ItemCategory::orderBy('tree_code')->get(['id', 'name', 'tree_code']),
            'types' => ItemType::orderBy('id')->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', []),
        ]);
    }
}
