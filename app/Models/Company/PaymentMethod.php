<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** وسيلة دفع (نقدي، بطاقة، آجل، نقاط الولاء). */
class PaymentMethod extends CompanyModel
{
    use HasBak;

    public const KINDS = ['cash' => 'نقدي', 'card' => 'بطاقة', 'transfer' => 'تحويل', 'credit' => 'آجل على الحساب', 'points' => 'نقاط الولاء'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
