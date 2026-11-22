<?php

namespace App\Models\Company;

/** حركة نقاط ولاء: مكتسبة من فاتورة (+) أو مستبدلة (−). */
class LoyaltyTransaction extends CompanyModel
{
    public $incrementing = true;

    protected function casts(): array
    {
        return ['points' => 'decimal:2', 'amount' => 'decimal:4', 'date' => 'date'];
    }
}
