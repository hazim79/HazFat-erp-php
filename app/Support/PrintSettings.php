<?php

namespace App\Support;

use App\Models\Company\Setting;

/** إعدادات الطباعة (تصميم طباعة الفواتير والإيصالات). */
final class PrintSettings
{
    public const PAPERS = ['A4' => 'A4', 'A5' => 'A5', '80mm' => 'ورق حراري 80 ملم'];

    public static function defaults(): array
    {
        $company = app()->bound(CurrentCompany::class) ? app(CurrentCompany::class)->name() : '';

        return [
            'company_name' => $company, 'header_lines' => '', 'footer' => 'شكراً لتعاملكم معنا',
            'invoice_paper' => 'A4', 'voucher_paper' => 'A5', 'show_words' => true, 'voucher_copies' => 1,
            'show_balance' => false, 'signatures' => 'المستلم|المحاسب|المدير',
            'label_width' => 38, 'label_height' => 25, 'label_columns' => 5, 'label_price_level' => 1,
            'label_show_name' => true, 'label_show_price' => true, 'label_show_company' => false,
        ];
    }

    public static function get(): array
    {
        return array_merge(self::defaults(), (array) Setting::get('print', []));
    }
}
