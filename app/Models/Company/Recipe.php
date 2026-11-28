<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** نموذج تصنيع (FactH): مواد داخلة، ومواد ناتجة، ومصاريف إضافية. */
class Recipe extends CompanyModel
{
    use HasBak;

    public function lines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('line_no');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(RecipeCost::class)->orderBy('line_no');
    }
}
