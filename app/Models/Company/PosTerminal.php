<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** نقطة بيع (جهاز كاشير) بإعداداتها: تصميم الفواتير، المستودع، الصندوق، باركود الميزان، المواد المفضلة. */
class PosTerminal extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return ['favorites' => 'array', 'auto_print' => 'boolean', 'is_active' => 'boolean'];
    }
}
