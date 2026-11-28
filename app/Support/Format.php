<?php

namespace App\Support;

/**
 * تنسيق الأرقام كما في النظام المرجعي 2026: فاصل الآلاف فاصلة علوية (550'000).
 * يُحاط الرقم بعزل اتجاه من اليسار لليمين (LRI…PDI) حتى لا يعكس المتصفح مجموعات الأرقام
 * داخل الصفحات العربية (الفاصلة العلوية حرف محايد الاتجاه)، ولا يظهر العزل للمستخدم.
 */
final class Format
{
    public const LRI = "\u{2066}";

    public const PDI = "\u{2069}";

    public static function money(int|float|string|null $value, int $decimals = 0): string
    {
        return self::LRI.self::plain($value, $decimals).self::PDI;
    }

    /** الرقم المنسّق بلا علامات العزل (للتصدير والمقارنة). */
    public static function plain(int|float|string|null $value, int $decimals = 0): string
    {
        $value = (float) ($value ?? 0);
        $formatted = number_format(abs($value), $decimals, '.', "'");

        return $value < 0 && round(abs($value), $decimals) > 0 ? '-'.$formatted : $formatted;
    }

    /** يزيل علامات العزل من نص. */
    public static function strip(string $text): string
    {
        return str_replace([self::LRI, self::PDI], '', $text);
    }
}
