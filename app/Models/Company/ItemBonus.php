<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** مادة إضافية (هدية): عند بلوغ حد الإضافة تُضاف كمية الإضافة من المادة الإضافية. */
class ItemBonus extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['min_qty' => 'decimal:4', 'bonus_qty' => 'decimal:4', 'is_free' => 'boolean'];
    }
}
