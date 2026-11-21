<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** تصميم فواتير (ConfigBill): شاشة فواتير مستقلة لها بند في القائمة واختصار. */
class InvoiceType extends CompanyModel
{
    use HasBak;

    /** أنواع الفواتير (BillH.Kind في النظام المرجعي، والأنواع 11-13 من النظام المرجعي 2026). */
    public const KINDS = [
        0 => 'بيع', 1 => 'شراء', 2 => 'مردود بيع', 3 => 'مردود شراء', 4 => 'أرصدة بداية',
        5 => 'عرض بيع', 6 => 'عرض شراء', 7 => 'مناقلة', 8 => 'تصنيع', 9 => 'طلبية بيع',
        10 => 'طلبية شراء', 11 => 'مذكرة إدخال', 12 => 'مذكرة إخراج', 13 => 'طلبية تصنيع',
    ];

    protected function casts(): array
    {
        return [
            'allowed_kinds' => 'array', 'options' => 'array', 'header_fields' => 'array',
            'line_columns' => 'array', 'extra_column_names' => 'array', 'devices' => 'array',
        ];
    }

    public function hasOption(string $key): bool
    {
        return in_array($key, $this->options ?? [], true);
    }

    public function permissionKey(): string
    {
        return 'invoice.design.'.$this->id;
    }
}
