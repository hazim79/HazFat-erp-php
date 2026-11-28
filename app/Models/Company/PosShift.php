<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** وردية كاشير: فتح الصندوق بالنقد الافتتاحي، وإغلاقه بمطابقة النقد المعدود. */
class PosShift extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'opening_cash' => 'decimal:4', 'expected_cash' => 'decimal:4',
            'counted_cash' => 'decimal:4', 'difference' => 'decimal:4', 'terminal_id' => 'integer', 'user_id' => 'integer'];
    }
}
