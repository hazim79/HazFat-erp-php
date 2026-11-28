<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** وحدة مادة: 1 الأساسية، 2 الثانية... وعامل التحويل إلى الأساسية. */
class ItemUnit extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['factor' => 'decimal:6'];
    }
}
