<?php

namespace App\Support;

use App\Models\CompanyYear;

/** الشركة والسنة المفتوحتان في الطلب الحالي. */
final class CurrentCompany
{
    public function __construct(public readonly CompanyYear $year) {}

    public function name(): string
    {
        return $this->year->company->name;
    }

    public function fiscalYear(): int
    {
        return $this->year->fiscal_year;
    }
}
