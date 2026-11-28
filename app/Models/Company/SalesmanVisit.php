<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Support\Facades\Auth;

/** زيارة مندوب (Visits): المندوب، والزبون، والغرض، والنتيجة، والمبلغ المحصّل، والزيارة القادمة. */
class SalesmanVisit extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const PURPOSES = [0 => 'زيارة بيع', 1 => 'تحصيل', 2 => 'عرض منتجات', 3 => 'تسليم بضاعة', 4 => 'متابعة'];

    public const RESULTS = [0 => 'تم البيع', 1 => 'تم التحصيل', 2 => 'لم يتم', 3 => 'الزبون غير موجود', 4 => 'موعد آخر'];

    protected function casts(): array
    {
        return ['date' => 'date', 'next_visit' => 'date', 'collected' => 'decimal:4', 'purpose' => 'integer', 'result' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (SalesmanVisit $v) => $v->created_by ??= Auth::id());
    }
}
