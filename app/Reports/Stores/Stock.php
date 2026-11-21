<?php

namespace App\Reports\Stores;

use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Reports\Inventory;
use App\Reports\Links;
use App\Reports\Report;

/** جرد مستودع: كمية كل مادة في تاريخ، بالوسطي وقيمتها، مع التنبيه للحد الأدنى. */
class Stock extends Report
{
    public function title(): string
    {
        return 'جرد مستودع';
    }

    public function permission(): string
    {
        return 'report.stock';
    }

    public function filters(): array
    {
        return [
            'store' => ['type' => 'store', 'label' => 'المستودع', 'all' => 'كل المستودعات'],
            'to' => ['label' => 'حتى تاريخ'] + $this->period()['to'],
            'category' => ['type' => 'category', 'label' => 'الصنف'],
            'nonzero' => ['type' => 'check', 'label' => 'المواد ذات الرصيد فقط', 'default' => true],
            'below_min' => ['type' => 'check', 'label' => 'تحت الحد الأدنى فقط'],
        ];
    }

    public function run(array $f): array
    {
        $to = $f['to'] ?: '9999-12-31';
        $qty = Inventory::quantities($to, $f['store'] ? (int) $f['store'] : null);
        $avg = Inventory::averages($to);
        $items = Item::query()->with('units')->orderBy('id')
            ->whereIn('item_type_id', fn ($q) => $q->select('id')->from('item_types')->whereIn('behavior', ['stock', 'raw']))
            ->when($f['category'], function ($q) use ($f) {
                $code = ItemCategory::whereKey((int) $f['category'])->value('tree_code');
                $q->whereIn('category_id', ItemCategory::where('tree_code', $code)->orWhere('tree_code', 'like', $code.'.%')->pluck('id'));
            })->get();

        $rows = [];
        $total = 0.0;
        foreach ($items as $item) {
            $q = round($qty[$item->id] ?? 0, 4);
            if (($f['nonzero'] && $q == 0.0) || ($f['below_min'] && ! ((float) $item->min_qty > 0 && $q < (float) $item->min_qty))) {
                continue;
            }
            $value = $q * ($avg[$item->id] ?? 0);
            $total += $value;
            $second = $item->units->firstWhere('unit_no', 2);
            $rows[] = ['item' => $item->id.' '.$item->name, '_link' => Links::report('item_movement', ['item' => $item->id, 'to' => $to]),
                'unit' => $item->units->firstWhere('unit_no', 1)?->name, 'qty' => $q,
                'qty2' => $second && (float) $second->factor > 0 ? $q / (float) $second->factor : null, 'unit2' => $second?->name,
                'avg' => $avg[$item->id] ?? 0, 'value' => $value, 'min' => (float) $item->min_qty ?: null,
                '_class' => (float) $item->min_qty > 0 && $q < (float) $item->min_qty ? 'muted' : null];
        }

        return self::result([self::table([
            'item' => ['المادة', 'text'], 'unit' => ['الوحدة', 'text'], 'qty' => ['الكمية', 'qty'], 'qty2' => ['بالوحدة الثانية', 'qty'],
            'unit2' => ['الوحدة الثانية', 'text'], 'avg' => ['الوسطي', 'money'], 'value' => ['القيمة', 'money'], 'min' => ['الحد الأدنى', 'qty'],
        ], $rows, ['item' => 'المجموع ('.count($rows).' مادة)', 'value' => $total])]);
    }
}
