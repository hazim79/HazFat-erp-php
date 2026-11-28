<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** باركود مادة لوحدة معيّنة. الباركود فريد على مستوى الشركة. */
class ItemBarcode extends CompanyModel
{
    use HasBak;

    public $incrementing = true;
}
