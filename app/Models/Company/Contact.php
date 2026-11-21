<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** بطاقة الأرشيف ودفتر الهاتف (PhonBook في المرجع)، مع 24 معلومة حرة. */
class Contact extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}
