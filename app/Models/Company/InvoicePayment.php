<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** دفعة من فاتورة بوسيلة دفع (الدفع المتعدد). */
class InvoicePayment extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
