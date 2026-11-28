<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** طلب مطعم: صالة (طاولة) أو سفري أو توصيل، بمسلسل يومي. */
class RestaurantOrder extends CompanyModel
{
    use HasBak;

    public $incrementing = true;

    public const TYPES = ['dine_in' => 'صالة', 'takeaway' => 'سفري', 'delivery' => 'توصيل'];

    public const DELIVERY = ['pending' => 'بانتظار السائق', 'out' => 'مع السائق', 'delivered' => 'تم التسليم'];

    protected function casts(): array
    {
        return ['date' => 'date', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'out_at' => 'datetime', 'delivered_at' => 'datetime',
            'delivery_fee' => 'decimal:4', 'table_id' => 'integer', 'order_no' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestaurantOrderLine::class, 'order_id')->orderBy('id');
    }

    /** مجموع الأسطر غير الملغاة مع الإضافات وأجور التوصيل. */
    public function total(): float
    {
        return (float) $this->lines()->where('status', '!=', 'void')->get()
            ->sum(fn ($l) => (float) $l->qty * ((float) $l->price + (float) $l->modifiers_price)) + (float) $this->delivery_fee;
    }
}
