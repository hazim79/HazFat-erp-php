<?php

namespace App\Reports\Stores;

use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\Setting;
use App\Reports\Report;

/** دليل المواد: المواد مجمّعة حسب الأصناف، بوحداتها وأسعارها والوسطي. */
class ItemsTree extends Report
{
    public function title(): string
    {
        return 'دليل المواد';
    }

    public function permission(): string
    {
        return 'report.items_tree';
    }

    public function filters(): array
    {
        return ['category' => ['type' => 'category', 'label' => 'الصنف'], 'cost' => ['type' => 'check', 'label' => 'إظهار الكلفة']];
    }

    public function run(array $f): array
    {
        $names = Setting::get('price_names', []);
        $categories = ItemCategory::orderBy('tree_code')->get(['id', 'name', 'tree_code'])->keyBy('id');
        if ($f['category']) {
            $code = $categories[(int) $f['category']]->tree_code ?? '';
            $categories = $categories->filter(fn ($c) => $c->tree_code === $code || str_starts_with($c->tree_code, $code.'.'));
        }
        $items = Item::with(['units', 'prices'])->orderBy('id')
            ->when($f['category'], fn ($q) => $q->whereIn('category_id', $categories->keys()))->get()->groupBy('category_id');

        $rows = [];
        $emit = function ($list, int $level) use (&$rows, $f) {
            foreach ($list as $item) {
                $unit = $item->units->firstWhere('unit_no', 1);
                $row = ['name' => $item->id.' '.$item->name, '_level' => $level, 'code' => $item->code, 'unit' => $unit?->name];
                foreach (range(1, 5) as $lv) {
                    $row['p'.$lv] = $item->price(1, $lv) ?: null;
                }
                $row['avg'] = $f['cost'] ? (float) $item->avg_cost : null;
                $rows[] = $row;
            }
        };
        foreach ($categories as $c) {
            $rows[] = ['name' => $c->name, '_class' => 'group', '_level' => substr_count($c->tree_code, '.')];
            $emit($items[$c->id] ?? [], substr_count($c->tree_code, '.') + 1);
        }
        if (! $f['category'] && isset($items[''])) {
            $rows[] = ['name' => 'بلا صنف', '_class' => 'group'];
            $emit($items[''], 1);
        }

        $columns = ['name' => ['المادة', 'text'], 'code' => ['الرمز', 'text'], 'unit' => ['الوحدة', 'text']];
        foreach (range(1, 5) as $lv) {
            $columns['p'.$lv] = [$names[$lv - 1] ?? 'السعر '.$lv, 'money'];
        }
        if ($f['cost']) {
            $columns['avg'] = ['الوسطي', 'money'];
        }

        return self::result([self::table($columns, $rows)]);
    }
}
