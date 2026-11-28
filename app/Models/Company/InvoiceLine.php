<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بند فاتورة (Bill)، مع الكلفة والرصيد بعد الحركة يحسبهما محرك الكلفة. */
class InvoiceLine extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4', 'qty_base' => 'decimal:4', 'factor' => 'decimal:6', 'price' => 'decimal:4',
            'line_discount' => 'decimal:4', 'value' => 'decimal:4', 'tax_rate' => 'decimal:4', 'tax' => 'decimal:4',
            'net_value_local' => 'decimal:4', 'cost_price' => 'decimal:4', 'stock_after' => 'decimal:4',
            'avg_after' => 'decimal:4', 'expiry_date' => 'date', 'is_bonus' => 'boolean', 'direction' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
