<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

class RecipeCost extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
