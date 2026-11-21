<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** بطاقة مشروع / مركز تكلفة (PROJECT). */
class CostCenter extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['is_group' => 'boolean'];
    }
}
