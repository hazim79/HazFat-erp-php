<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/**
 * رأس القيد (DAYH في النظام المرجعي). كل الحركات المحاسبية قيود من أنواع مختلفة،
 * وأسطرها في journal_lines بمبلغ واحد بإشارة (+ مدين / − دائن).
 */
class Journal extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const SIMPLE = 1;
    public const COMPOUND = 2;
    public const CASH_DAY = 3;
    public const COMPOUND_DAY = 4;
    public const RECEIPT = 5;
    public const PAYMENT = 6;
    public const ORDER_RECEIPT = 7;
    public const ORDER_PAYMENT = 8;
    public const ORDER_SPEND = 9;
    public const OPENING = 10;
    public const PAPERS = 11;
    public const PAPERS_SETTLE = 12;
    public const SHIFT_DIFFERENCE = 13;
    public const DISCOUNT = 15;
    public const PROFIT_DISTRIBUTION = 16;
    /** القيد الآلي للفاتورة = 20 + نوع الفاتورة (المرحلة 4). */
    public const INVOICE_BASE = 20;

    public const KINDS = [
        self::SIMPLE => 'قيد بسيط',
        self::COMPOUND => 'سند قيد مركب',
        self::CASH_DAY => 'يومية صندوق',
        self::COMPOUND_DAY => 'يومية مركبة',
        self::RECEIPT => 'إيصال قبض',
        self::PAYMENT => 'إيصال دفع',
        self::ORDER_RECEIPT => 'أمر قبض',
        self::ORDER_PAYMENT => 'أمر دفع',
        self::ORDER_SPEND => 'أمر صرف',
        self::OPENING => 'قيد أرصدة بداية المدة',
        self::PAPERS => 'قيد سندات ديون',
        self::PAPERS_SETTLE => 'تسديد سند دين',
        self::SHIFT_DIFFERENCE => 'فرق صندوق وردية',
        self::DISCOUNT => 'قيد حسم',
        self::PROFIT_DISTRIBUTION => 'قيد توزيع الأرباح',
    ];

    protected function casts(): array
    {
        return ['kind' => 'integer', 'serial_no' => 'integer', 'date' => 'date', 'amount' => 'decimal:4', 'rate' => 'decimal:6'];
    }

    protected static function booted(): void
    {
        static::saving(function (Journal $journal) {
            if (Auth::check()) {
                $journal->updated_by = Auth::id();
                $journal->created_by ??= Auth::id();
            }
        });
    }

    public static function kindName(int $kind): string
    {
        return self::KINDS[$kind] ?? ($kind >= self::INVOICE_BASE ? 'قيد فاتورة' : 'قيد');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }
}
