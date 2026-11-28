<?php

namespace App\Reports\Stores;

use App\Models\Company\Item;
use App\Models\Company\Recipe;
use App\Reports\Inventory;
use App\Reports\Report;
use InvalidArgumentException;

/** كشف التصنيع واحتياجاته: المواد الداخلة اللازمة لكمية تصنيع، والمتوفر منها، والنقص. */
class ManufacturingNeeds extends Report
{
    public function title(): string
    {
        return 'كشف التصنيع واحتياجاته';
    }

    public function permission(): string
    {
        return 'report.manufacturing';
    }

    public function filters(): array
    {
        return ['recipe' => ['type' => 'recipe', 'label' => 'نموذج التصنيع', 'required' => true],
            'multiplier' => ['type' => 'number', 'label' => 'عدد مرات التصنيع', 'default' => 1],
            'store' => ['type' => 'store', 'label' => 'المستودع', 'all' => 'كل المستودعات']];
    }

    public function run(array $f): array
    {
        $recipe = Recipe::with(['lines', 'costs'])->find((int) $f['recipe']);
        if (! $recipe) {
            throw new InvalidArgumentException('اختر نموذج التصنيع.');
        }
        $mult = (float) ($f['multiplier'] ?: 1);
        $stock = Inventory::quantities(null, $f['store'] ? (int) $f['store'] : null);
        $items = Item::with('units')->whereIn('id', $recipe->lines->pluck('item_id'))->get()->keyBy('id');

        $needs = $products = [];
        $cost = 0.0;
        foreach ($recipe->lines as $l) {
            $item = $items[$l->item_id] ?? null;
            $factor = (float) ($item?->units->firstWhere('unit_no', $l->unit_no)?->factor ?? 1);
            $base = (float) $l->qty * $mult * $factor;
            if ($l->direction === 1) {
                $products[] = ['item' => $l->item_id.' '.$item?->name, 'qty' => $base];
                continue;
            }
            $available = $stock[$l->item_id] ?? 0;
            $cost += $base * (float) ($item?->avg_cost ?? 0);
            $needs[] = ['item' => $l->item_id.' '.$item?->name, 'qty' => $base, 'available' => $available,
                'shortage' => max(0, $base - $available) ?: null, 'cost' => $base * (float) ($item?->avg_cost ?? 0),
                '_class' => $available < $base ? 'muted' : null];
        }
        $expenses = (float) $recipe->costs->sum('amount') * $mult;

        return self::result([
            self::table(['item' => ['المادة الداخلة', 'text'], 'qty' => ['المطلوب', 'qty'], 'available' => ['المتوفر', 'qty'],
                'shortage' => ['النقص', 'qty'], 'cost' => ['الكلفة', 'money']], $needs, ['item' => 'المجموع', 'cost' => $cost], 'المواد اللازمة'),
            self::table(['item' => ['المادة الناتجة', 'text'], 'qty' => ['الكمية', 'qty']], $products, null, 'النواتج'),
        ], [['النموذج', $recipe->name.' × '.$mult], ['المصاريف', \App\Support\Format::money($expenses)],
            ['الكلفة المتوقعة', \App\Support\Format::money($cost + $expenses)]]);
    }
}
