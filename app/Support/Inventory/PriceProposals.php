<?php

namespace App\Support\Inventory;

use App\Models\Company\Item;
use App\Models\Company\ItemComponent;
use App\Models\Company\ItemPrice;
use App\Models\Company\Setting;
use App\Support\ItemPricing;

/**
 * اقتراح أسعار البيع بعد تغيّر الكلفة: لا يتغير أي سعر تلقائياً؛ تُعرض الأسعار المقترحة على المستخدم
 * الذي أدخل الحركة، فيوافق على ما يريد منها أو يرفضها.
 *
 * - السعر المحسوب بقاعدة (نسبة من الوسطي أو آخر أو أعلى كلفة...) يُعاد حسابه بالقاعدة.
 * - السعر الثابت يُقترح بالحفاظ على نسبة الربح نفسها: السعر × الكلفة الجديدة ÷ الكلفة القديمة.
 */
final class PriceProposals
{
    /**
     * لقطة الكلفة قبل الحفظ للمواد المعنية وللمواد المجمّعة التي تدخل فيها.
     *
     * @param  int[]  $itemIds
     * @return array<int, array{avg: float, last: float, max: float}>
     */
    public static function snapshot(array $itemIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $itemIds)));
        $ids = array_merge($ids, self::compositesUsing($ids));

        return Item::whereIn('id', $ids)->get(['id', 'avg_cost', 'last_cost', 'max_cost'])
            ->mapWithKeys(fn ($i) => [$i->id => ['avg' => (float) $i->avg_cost, 'last' => (float) $i->last_cost, 'max' => (float) $i->max_cost]])
            ->all();
    }

    /**
     * @param  array<int, array{avg: float, last: float, max: float}>  $before
     * @return list<array<string, mixed>>
     */
    public static function build(array $before): array
    {
        $names = Setting::get('price_names', []);
        $decimals = (int) (\App\Models\Company\Currency::where('is_local', true)->value('decimals') ?? 0);
        $out = [];
        $items = Item::with(['units', 'prices', 'pricingRules'])->whereIn('id', array_keys($before))->orderBy('id')->get();

        foreach ($items as $item) {
            $old = $before[$item->id];
            $changed = abs($old['avg'] - (float) $item->avg_cost) > 0.00005
                || abs($old['last'] - (float) $item->last_cost) > 0.00005
                || abs($old['max'] - (float) $item->max_cost) > 0.00005;
            if (! $changed) {
                continue;
            }

            foreach ($item->units as $unit) {
                foreach (range(1, 5) as $level) {
                    $current = $item->price($unit->unit_no, $level);
                    $rule = $item->pricingRules->firstWhere('level', $level);
                    $proposed = null;
                    if ($rule && $rule->base !== 'fixed') {
                        $base = ItemPricing::compute($item, $rule->base, (float) $rule->percent);
                        $proposed = $base === null ? null : ItemPricing::round($base * (float) $unit->factor, (float) $item->rounding);
                    } elseif ($current > 0 && $old['avg'] > 0 && (float) $item->avg_cost > 0) {
                        $proposed = ItemPricing::round($current * (float) $item->avg_cost / $old['avg'], (float) $item->rounding);
                    }
                    if ($proposed !== null && (float) $item->rounding <= 0) {
                        $proposed = round($proposed, $decimals);   // بلا تقريب خاص: إلى خانات العملة المحلية (الدينار بلا كسور)
                    }
                    if ($proposed === null || abs($proposed - $current) < 0.00005) {
                        continue;
                    }
                    $out[] = [
                        'key' => "{$item->id}-{$unit->unit_no}-{$level}",
                        'item_id' => $item->id, 'item_name' => $item->name, 'unit_no' => $unit->unit_no, 'unit_name' => $unit->name,
                        'level' => $level, 'level_name' => $names[$level - 1] ?? 'السعر '.$level,
                        'old_cost' => round($old['avg'] * (float) $unit->factor, 4), 'new_cost' => round((float) $item->avg_cost * (float) $unit->factor, 4),
                        'old_price' => $current, 'new_price' => $proposed,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * يعتمد الأسعار التي وافق عليها المستخدم فقط.
     *
     * @param  list<array{item_id:int, unit_no:int, level:int, new_price:float|string}>  $rows
     */
    public static function apply(array $rows): int
    {
        $n = 0;
        foreach ($rows as $row) {
            $price = round((float) $row['new_price'], 4);
            if ($price < 0) {
                continue;
            }
            $record = ItemPrice::firstOrNew(['item_id' => (int) $row['item_id'], 'unit_no' => (int) $row['unit_no'], 'level' => (int) $row['level']]);
            $record->price = $price;
            $record->save();
            $n++;
        }

        return $n;
    }

    /** المواد المجمّعة (بكل المستويات) التي تدخل فيها هذه المواد. */
    private static function compositesUsing(array $ids, int $depth = 0): array
    {
        if (! $ids || $depth > 5) {
            return [];
        }
        $parents = ItemComponent::whereIn('component_item_id', $ids)->distinct()->pluck('item_id')->map(fn ($v) => (int) $v)->all();
        $parents = array_values(array_diff($parents, $ids));

        return array_values(array_unique(array_merge($parents, self::compositesUsing($parents, $depth + 1))));
    }
}
