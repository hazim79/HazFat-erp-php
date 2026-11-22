<?php

namespace App\Models\Company;

/** فاتورة كاشير معلّقة تُسترجع لاحقاً. */
class HeldInvoice extends CompanyModel
{
    public $incrementing = true;

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
