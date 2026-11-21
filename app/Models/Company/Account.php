<?php

namespace App\Models\Company;

use App\Models\Company\Concerns\HasTreeCode;
use App\Support\Bak\HasBak;

/**
 * دليل الحسابات (CUSTOMER في النظام المرجعي): شجرة واحدة لكل الحسابات.
 * رقم الحساب يدوي شجري: 1 ← 16 ← 161 ← 1611.
 */
class Account extends CompanyModel
{
    use HasBak, HasTreeCode;

    /** الحساب الختامي (OwnerM). */
    public const FINAL_ACCOUNTS = [
        0 => 'حساب التشغيل',
        1 => 'حساب المتاجرة',
        2 => 'الأرباح والخسائر',
        3 => 'الميزانية',
        4 => 'حساب عام',
    ];

    /** اللقب (Mr). */
    public const TITLES = [0 => 'بلا لقب', 1 => 'السيد', 2 => 'السيدة'];

    protected function casts(): array
    {
        return [
            'is_group' => 'boolean',
            'balance' => 'decimal:4',
            'credit_limit' => 'decimal:4',
            'special_discount' => 'decimal:4',
            'reconcile_date' => 'date',
        ];
    }

    /** الحساب الذي له حسابات فرعية لا يُحذف، وكذلك (من المرحلة 3) الحساب الذي عليه حركات. */
    public function deletionBlocker(): ?string
    {
        if ($this->children()->exists()) {
            return 'لا يمكن حذف حساب له حسابات فرعية.';
        }
        if (JournalLine::where('account_id', $this->id)->exists()) {
            return 'لا يمكن حذف حساب عليه حركات (قيود).';
        }
        if ((float) $this->balance !== 0.0) {
            return 'لا يمكن حذف حساب رصيده غير صفري.';
        }

        return null;
    }
}
