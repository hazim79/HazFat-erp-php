<?php

namespace App\Support;

use App\Models\Company\Item;

/**
 * حساب أسعار المادة (يحاكي CalcPrice في المرجع):
 * السعر = الأساس × (1 + النسبة/100)، والحسم التجاري = السعر النظامي × (1 − النسبة/100)،
 * ثم التقريب لأقرب قيمة (تقريب السعر لأقرب)، ثم سعر الوحدة الثانية = سعر الأساسية × عامل التحويل.
 */
final class ItemPricing
{
    public static function base(Item $item, string $base): float
    {
        return match ($base) {
            'avg_cost' => (float) $item->avg_cost,
            'last_cost' => (float) $item->last_cost,
            'max_cost' => (float) $item->max_cost,
            'regular', 'discount' => (float) $item->regular_price,
            'inventory' => (float) $item->inventory_price,
            default => 0.0,
        };
    }

    /** سعر الوحدة الأساسية حسب القاعدة، أو null إن كان السعر ثابتاً (يدخله المستخدم). */
    public static function compute(Item $item, string $base, float $percent): ?float
    {
        if ($base === 'fixed') {
            return null;
        }

        $value = self::base($item, $base);
        $value = $base === 'discount' ? $value * (1 - $percent / 100) : $value * (1 + $percent / 100);

        return self::round($value, (float) $item->rounding);
    }

    /** التقريب لأقرب مضاعف (0 = بلا تقريب). */
    public static function round(float $value, float $nearest): float
    {
        if ($nearest <= 0) {
            return round($value, 4);
        }

        return round(round($value / $nearest) * $nearest, 4);
    }
}
