<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** رأس الفاتورة (BILLH): كل حركات المواد في جدول واحد يميّزها النوع. */
class Invoice extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const SALE = 0;
    public const PURCHASE = 1;
    public const SALE_RETURN = 2;
    public const PURCHASE_RETURN = 3;
    public const OPENING = 4;
    public const SALE_QUOTE = 5;
    public const PURCHASE_QUOTE = 6;
    public const TRANSFER = 7;
    public const MANUFACTURING = 8;
    public const SALE_ORDER = 9;
    public const PURCHASE_ORDER = 10;
    public const RECEIPT_NOTE = 11;
    public const ISSUE_NOTE = 12;
    public const MANUFACTURING_ORDER = 13;

    /** الأنواع التي تُرحَّل محاسبياً (PutDay). */
    public const POSTED = [self::SALE, self::PURCHASE, self::SALE_RETURN, self::PURCHASE_RETURN];

    /** اتجاه الحركة على المستودع: 1 إدخال، −1 إخراج. المناقلة والتصنيع حسب السطر. */
    public const STOCK_SIGN = [
        self::SALE => -1, self::PURCHASE => 1, self::SALE_RETURN => 1, self::PURCHASE_RETURN => -1,
        self::OPENING => 1, self::RECEIPT_NOTE => 1, self::ISSUE_NOTE => -1,
    ];

    /** الأنواع التي تحرّك المستودع. */
    public const STOCK_KINDS = [0, 1, 2, 3, 4, 7, 8, 11, 12];

    /** الأنواع التي تحتاج حساباً (زبون/مورد). */
    public const NEEDS_ACCOUNT = [0, 1, 2, 3, 5, 6, 9, 10];

    /** أنواع البيع (يُقترح لها سعر البيع ويُتحقق فيها من الرصيد والربح). */
    public const SALE_SIDE = [0, 2, 5, 9];

    public const DISCOUNT_TYPES = [0 => 'حسم قيمة', 1 => 'إضافة قيمة', 2 => 'حسم %', 3 => 'إضافة %'];

    protected function casts(): array
    {
        return [
            'kind' => 'integer', 'serial_no' => 'integer', 'date' => 'date', 'due_date' => 'date',
            'total' => 'decimal:4', 'discount_value' => 'decimal:4', 'discount_amount' => 'decimal:4',
            'tax_rate' => 'decimal:4', 'tax_amount' => 'decimal:4', 'expense_amount' => 'decimal:4',
            'net' => 'decimal:4', 'paid_amount' => 'decimal:4', 'rate' => 'decimal:6',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Invoice $invoice) {
            if (Auth::check()) {
                $invoice->updated_by = Auth::id();
                $invoice->created_by ??= Auth::id();
            }
        });
    }

    public static function kindName(int $kind): string
    {
        return InvoiceType::KINDS[$kind] ?? 'فاتورة';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('line_no');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(InvoiceType::class, 'invoice_type_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
