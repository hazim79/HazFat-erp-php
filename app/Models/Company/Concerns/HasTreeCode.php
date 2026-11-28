<?php

namespace App\Models\Company\Concerns;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * شجرة برقم يدوي (الحسابات وأصناف المواد): parent_id + tree_code يولّده النظام للترتيب.
 * الرقم الفرعي يبدأ عادةً برقم أصله (1 ← 16 ← 161 ← 1611).
 */
trait HasTreeCode
{
    public static function bootHasTreeCode(): void
    {
        static::saving(function ($model) {
            if ($model->parent_id && (int) $model->parent_id === (int) $model->id) {
                throw new InvalidArgumentException('لا يكون الحساب أصلاً لنفسه.');
            }
            if ($model->isDirty(['id', 'parent_id']) || ! $model->tree_code) {
                $model->tree_code = static::treeCodeFor((int) $model->id, $model->parent_id ? (int) $model->parent_id : null);
            }
            if (Auth::check()) {
                $model->updated_by = Auth::id();
                $model->created_by ??= Auth::id();
            }
        });

        // تغيّر رقم أو أصل السجل ينقل tree_code لكل فروعه
        static::saved(function ($model) {
            if ($model->wasChanged('tree_code')) {
                foreach ($model->children()->get() as $child) {
                    $child->tree_code = null;
                    $child->save();
                }
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id')->orderBy('tree_code');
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

    /** يقترح الرقم التالي تحت الأصل: تحت 161 يقترح 1611 ثم 1612... */
    public static function suggestNextId(?int $parentId): int
    {
        if (! $parentId) {
            return ((int) static::whereNull('parent_id')->max('id')) + 1;
        }

        $last = static::where('parent_id', $parentId)->max('id');
        $candidate = $last ? (int) $last + 1 : (int) ($parentId.'1');

        while (static::whereKey($candidate)->exists()) {
            $candidate++;
        }

        return $candidate;
    }

    /** تنبيه (لا يمنع الحفظ) إن لم يبدأ الرقم برقم أصله. */
    public function prefixWarning(): ?string
    {
        if ($this->parent_id && ! str_starts_with((string) $this->id, (string) $this->parent_id)) {
            return "الرقم {$this->id} لا يبدأ برقم الأصل {$this->parent_id}.";
        }

        return null;
    }

    /** هل يقع السجل $id داخل فروع هذا السجل؟ (لمنع جعل الأصل فرعاً من فروعه) */
    public function isAncestorOf(int $id): bool
    {
        $code = static::whereKey($id)->value('tree_code');

        return $code !== null && str_starts_with($code, $this->tree_code.'.');
    }
}
