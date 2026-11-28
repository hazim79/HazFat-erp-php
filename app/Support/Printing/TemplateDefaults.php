<?php

namespace App\Support\Printing;

/** تصاميم البداية (يعدّلها المستخدم): فاتورة A4 وإيصال A5 أفقي. المواقع بالمليمتر من اليمين والأعلى. */
final class TemplateDefaults
{
    public static function make(string $docType): array
    {
        return $docType === 'voucher' ? self::voucher() : self::invoice();
    }

    private static function f(string $field, float $x, float $y, float $w, float $h, float $size = 11, bool $bold = false, string $align = 'right', bool $label = false): array
    {
        return ['kind' => 'field', 'field' => $field, 'text' => '', 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'size' => $size,
            'bold' => $bold, 'align' => $align, 'border' => $label];
    }

    private static function t(string $text, float $x, float $y, float $w, float $h, float $size = 11, bool $bold = false, string $align = 'right'): array
    {
        return ['kind' => 'text', 'field' => '', 'text' => $text, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'size' => $size,
            'bold' => $bold, 'align' => $align, 'border' => false];
    }

    private static function invoice(): array
    {
        return ['width' => 210, 'height' => 297, 'elements' => [
            self::f('company_name', 10, 10, 110, 9, 16, true),
            self::f('header_lines', 10, 19, 110, 12, 9),
            self::f('doc_title', 65, 34, 80, 9, 15, true, 'center'),
            self::t('رقم الفاتورة:', 10, 46, 25, 6), self::f('serial_no', 35, 46, 30, 6, 11, true),
            self::t('التاريخ:', 120, 46, 18, 6), self::f('date', 138, 46, 35, 6, 11, true),
            self::t('السيد:', 10, 53, 15, 6), self::f('account_name', 25, 53, 95, 6, 11, true),
            self::t('الدفع:', 120, 53, 15, 6), self::f('pay_type', 135, 53, 30, 6),
            ['kind' => 'table', 'field' => '', 'text' => '', 'x' => 10, 'y' => 62, 'w' => 190, 'h' => 160, 'size' => 10, 'bold' => false,
                'align' => 'center', 'border' => true, 'row_h' => 7, 'header' => true, 'columns' => [
                    ['key' => 'line_no', 'title' => 'ت', 'w' => 10], ['key' => 'item_name', 'title' => 'المادة', 'w' => 80],
                    ['key' => 'unit', 'title' => 'الوحدة', 'w' => 20], ['key' => 'qty', 'title' => 'الكمية', 'w' => 20],
                    ['key' => 'price', 'title' => 'السعر', 'w' => 30], ['key' => 'value', 'title' => 'القيمة', 'w' => 30],
                ]],
            self::t('المجموع', 145, 226, 25, 7), self::f('total', 170, 226, 30, 7, 11, true, 'left', true),
            self::t('الحسم', 145, 233, 25, 7), self::f('discount', 170, 233, 30, 7, 11, false, 'left', true),
            self::t('الصافي', 145, 240, 25, 7, 12, true), self::f('net', 170, 240, 30, 7, 12, true, 'left', true),
            self::f('words', 10, 249, 190, 7, 10, false, 'right', true),
            self::t('المستلم', 20, 265, 40, 6, 10, false, 'center'), self::t('المحاسب', 85, 265, 40, 6, 10, false, 'center'),
            self::t('المدير', 150, 265, 40, 6, 10, false, 'center'),
            self::f('footer', 10, 282, 190, 6, 9, false, 'center'),
        ]];
    }

    private static function voucher(): array
    {
        return ['width' => 210, 'height' => 148, 'elements' => [
            self::f('company_name', 10, 8, 110, 8, 15, true),
            self::f('doc_title', 70, 20, 70, 9, 15, true, 'center'),
            self::t('رقم:', 10, 33, 12, 7), self::f('serial_no', 22, 33, 30, 7, 12, true),
            self::t('التاريخ:', 140, 33, 18, 7), self::f('date', 158, 33, 40, 7, 12, true),
            self::t('المبلغ:', 140, 42, 18, 7), self::f('amount', 158, 42, 40, 7, 13, true, 'center', true),
            self::t('استلمنا من السيد:', 10, 55, 35, 7, 12), self::f('person', 45, 55, 150, 7, 12, true),
            self::t('مبلغاً وقدره:', 10, 66, 35, 7, 12), self::f('words', 45, 66, 150, 7, 12),
            self::t('وذلك عن:', 10, 77, 35, 7, 12), self::f('notes', 45, 77, 150, 7, 12),
            self::t('المستلم', 20, 120, 40, 6, 10, false, 'center'), self::t('المحاسب', 85, 120, 40, 6, 10, false, 'center'),
            self::t('المدير', 150, 120, 40, 6, 10, false, 'center'),
        ]];
    }
}
