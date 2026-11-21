<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** بطاقة عملة (CURRENCY). */
class Currency extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['rate' => 'decimal:6', 'is_local' => 'boolean'];
    }

    public static function local(): self
    {
        return static::where('is_local', true)->firstOrFail();
    }
}
