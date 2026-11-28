<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** سند دين (DeptH): أوراق قبض ودفع وشيكات، مع أسطرها (الأوراق) واستحقاقاتها. */
class Paper extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const KINDS = [0 => 'أوراق قبض', 1 => 'أوراق دفع', 2 => 'شيكات قبض', 3 => 'شيكات دفع'];

    protected function casts(): array
    {
        return ['kind' => 'integer', 'date' => 'date', 'total' => 'decimal:4', 'rate' => 'decimal:6'];
    }

    protected static function booted(): void
    {
        static::saving(function (Paper $paper) {
            if (Auth::check()) {
                $paper->updated_by = Auth::id();
                $paper->created_by ??= Auth::id();
            }
        });
    }

    /** أوراق القبض وشيكات القبض: حقّ لنا على الحساب. */
    public static function isReceivable(int $kind): bool
    {
        return in_array($kind, [0, 2], true);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PaperLine::class)->orderBy('line_no');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
