<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** سعر من الأسعار الخمسة لوحدة من وحدات المادة. */
class ItemPrice extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }
}
