<?php

namespace App\Models\Company;

use App\Models\Company\Concerns\HasTreeCode;
use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بطاقة صنف رئيسي: شجرة أصناف المواد بلا حد للمستويات. */
class ItemCategory extends CompanyModel
{
    use HasBak, HasTreeCode;

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'category_id');
    }

    public function deletionBlocker(): ?string
    {
        if ($this->children()->exists()) {
            return 'لا يمكن حذف صنف له أصناف فرعية.';
        }
        if ($this->items()->exists()) {
            return 'لا يمكن حذف صنف فيه مواد.';
        }

        return null;
    }
}
