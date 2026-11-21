<?php

namespace App\Models\Company;

/** القيم الافتراضية والقيود لكل مستخدم في هذه الشركة (Management). */
class UserSetting extends CompanyModel
{
    protected $primaryKey = 'user_id';

    protected function casts(): array
    {
        return [
            'restrict_to_period' => 'boolean', 'allow_backdate' => 'boolean', 'enforce_credit_limit' => 'boolean',
            'period_from' => 'date', 'period_to' => 'date',
        ];
    }
}
