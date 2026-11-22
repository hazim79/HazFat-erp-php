<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** قسم في المطبخ: يستقبل أسطر مواده على شاشة المطبخ أو بطابعة القسم أو بكليهما. */
class KitchenStation extends CompanyModel
{
    use HasBak;

    public const OUTPUTS = ['screen' => 'شاشة المطبخ', 'printer' => 'طابعة القسم', 'both' => 'شاشة وطابعة'];
}
