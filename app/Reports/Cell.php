<?php

namespace App\Reports;

use App\Models\Company\Currency;
use App\Support\Format;

/** تنسيق خلايا التقارير كما في النظام المرجعي (فاصل الآلاف '). */
final class Cell
{
    private static ?int $decimals = null;

    public static function format(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => Format::money($value, self::decimals()),
            'qty' => self::qty((float) $value),
            'number' => Format::money($value, 0),
            'percent' => Format::LRI.number_format((float) $value, 2).'%'.Format::PDI,
            default => (string) $value,
        };
    }

    public static function qty(float $v): string
    {
        $s = Format::plain($v, 3);

        return Format::LRI.(str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s).Format::PDI;
    }

    private static function decimals(): int
    {
        return self::$decimals ??= (int) (Currency::where('is_local', true)->value('decimals') ?? 0);
    }

    public static function isNumeric(string $type): bool
    {
        return in_array($type, ['money', 'qty', 'number', 'percent'], true);
    }
}
