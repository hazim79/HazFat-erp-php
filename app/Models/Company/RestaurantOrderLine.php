<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر طلب: المادة وإضافاتها وملاحظتها، وحالتها في المطبخ. */
class RestaurantOrderLine extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const STATUSES = ['new' => 'جديد', 'sent' => 'أُرسل للمطبخ', 'preparing' => 'قيد التحضير', 'ready' => 'جاهز', 'served' => 'قُدِّم', 'void' => 'ملغى'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'price' => 'decimal:4', 'modifiers' => 'array', 'modifiers_price' => 'decimal:4',
            'sent_at' => 'datetime', 'ready_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
