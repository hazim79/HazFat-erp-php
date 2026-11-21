<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** بطاقة تشابه مواد: مجموعة مواد بديلة لبعضها. */
class SimilarGroup extends CompanyModel
{
    use HasBak;

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'similar_group_items')->orderBy('items.id');
    }
}
