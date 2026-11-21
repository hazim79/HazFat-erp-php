<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** تصميم طباعة: عناصر بمواقعها بالمليمتر (حقل، نص، خط، إطار، جدول البنود). */
class PrintTemplate extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const DOC_TYPES = ['invoice' => 'الفواتير', 'voucher' => 'إيصالات القبض والدفع'];

    protected function casts(): array
    {
        return ['elements' => 'array', 'is_active' => 'boolean', 'width_mm' => 'float', 'height_mm' => 'float'];
    }

    /** التصميم الفعّال لمستند: الخاص بتصميم الفاتورة أولاً، ثم العام. */
    public static function activeFor(string $docType, ?int $invoiceTypeId = null): ?self
    {
        return static::where('doc_type', $docType)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('invoice_type_id')->when($invoiceTypeId, fn ($w) => $w->orWhere('invoice_type_id', $invoiceTypeId)))
            ->orderByRaw('invoice_type_id IS NULL')->first();
    }
}
