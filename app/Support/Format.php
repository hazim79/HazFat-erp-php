<?php

namespace App\Support;

/** تنسيق الأرقام كما في النظام المرجعي 2026: فاصل الآلاف فاصلة علوية (550'000). */
final class Format
{
    public static function money(int|float|string|null $value, int $decimals = 0): string
    {
        $value = (float) ($value ?? 0);
        $formatted = number_format(abs($value), $decimals, '.', "'");

        return $value < 0 ? '-'.$formatted : $formatted;
    }
}
