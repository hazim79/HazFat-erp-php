<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** سائق توصيل. */
class Driver extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
