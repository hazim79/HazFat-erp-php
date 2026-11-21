<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مكوّن مادة مجمّعة أو وجبة: المادة الأصلية وكميتها لكل وحدة أساسية من المجمّعة. */
class ItemComponent extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    protected function casts(): array
    {
        return ['qty' => 'decimal:6'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'component_item_id');
    }
}
