<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر قيد (Day): الحساب، والحساب المقابل، والمبلغ بإشارة (+ مدين / − دائن). */
class JournalLine extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'amount_local' => 'decimal:4', 'rate' => 'decimal:6', 'is_reconciled' => 'boolean'];
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function debit(): float
    {
        return max(0, (float) $this->amount);
    }

    public function credit(): float
    {
        return max(0, -(float) $this->amount);
    }
}
