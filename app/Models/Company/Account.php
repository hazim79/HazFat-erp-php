<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/**
 * دليل الحسابات (CUSTOMER في النظام المرجعي): شجرة واحدة لكل الحسابات.
 * رقم الحساب يدوي شجري: 1 ← 16 ← 161 ← 1611.
 */
class Account extends CompanyModel
{
    use HasBak;

    /** الحساب الختامي (OwnerM). */
    public const FINAL_ACCOUNTS = [
        0 => 'حساب التشغيل',
        1 => 'حساب المتاجرة',
        2 => 'الأرباح والخسائر',
        3 => 'الميزانية',
        4 => 'حساب عام',
    ];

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

    protected static function booted(): void
    {
        static::saving(function (Account $account) {
            if ($account->isDirty(['id', 'parent_id']) || ! $account->tree_code) {
                $account->tree_code = static::treeCodeFor($account->id, $account->parent_id);
            }
            if (Auth::check()) {
                $account->updated_by = Auth::id();
                $account->created_by ??= Auth::id();
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('tree_code');
    }

    /** مقطع لكل مستوى بعشر خانات حتى يكون الترتيب النصي = الترتيب الشجري. */
    public static function treeCodeFor(int $id, ?int $parentId): string
    {
        $segment = str_pad((string) $id, 10, '0', STR_PAD_LEFT);
        if (! $parentId) {
            return $segment;
        }

        $parentCode = static::whereKey($parentId)->value('tree_code');

        return $parentCode ? $parentCode.'.'.$segment : $segment;
    }

    /** يقترح الرقم التالي تحت الحساب الأصلي: تحت 161 يقترح 1611 ثم 1612... */
    public static function suggestNextId(?int $parentId): int
    {
        if (! $parentId) {
            return ((int) static::whereNull('parent_id')->max('id')) + 1;
        }

        $last = static::where('parent_id', $parentId)->max('id');

        return $last ? (int) $last + 1 : (int) ($parentId.'1');
    }

    /** تنبيه (لا يمنع الحفظ) إن لم يبدأ رقم الحساب برقم أصله. */
    public function prefixWarning(): ?string
    {
        if ($this->parent_id && ! str_starts_with((string) $this->id, (string) $this->parent_id)) {
            return "رقم الحساب {$this->id} لا يبدأ برقم الحساب الأصلي {$this->parent_id}.";
        }

        return null;
    }
}
