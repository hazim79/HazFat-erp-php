<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** إضافة أو تعديل على الطلب (بدون بصل، جبن إضافي...) بسعرها. */
class Modifier extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'is_active' => 'boolean'];
    }
}
