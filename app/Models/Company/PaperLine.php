<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ورقة أو شيك داخل سند الدين (Dept). */
class PaperLine extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const OPEN = 0;
    public const SETTLED = 1;
    public const RETURNED = 2;

    public const STATUSES = [self::OPEN => 'قائم', self::SETTLED => 'مسدد', self::RETURNED => 'مرتجع'];

    protected function casts(): array
    {
        return ['status' => 'integer', 'amount' => 'decimal:4', 'commission' => 'decimal:4', 'due_date' => 'date', 'settled_at' => 'date'];
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class);
    }
}
