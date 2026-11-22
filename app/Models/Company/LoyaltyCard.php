<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** بطاقة ولاء بنقاطها. */
class LoyaltyCard extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['points' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
