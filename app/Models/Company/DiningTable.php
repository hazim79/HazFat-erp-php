<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** طاولة في صالة. */
class DiningTable extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'hall_id' => 'integer'];
    }
}
