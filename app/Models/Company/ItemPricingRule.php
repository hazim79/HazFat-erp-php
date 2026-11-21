<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** طريقة حساب سعر من الأسعار الخمسة (SelPrice و CalcPrice في المرجع). */
class ItemPricingRule extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const BASES = [
        'fixed' => 'سعر ثابت',
        'avg_cost' => 'نسبة من وسطي التكلفة',
        'last_cost' => 'نسبة لآخر تكلفة',
        'max_cost' => 'نسبة لأعلى تكلفة',
        'regular' => 'نسبة للسعر النظامي',
        'inventory' => 'نسبة لسعر الجرد',
        'discount' => 'الحسم التجاري',
    ];

    protected function casts(): array
    {
        return ['percent' => 'decimal:4'];
    }
}
