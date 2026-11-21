<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

class RecipeLine extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const DIRECTIONS = [0 => 'مادة داخلة', 1 => 'مادة ناتجة'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'direction' => 'integer'];
    }
}
