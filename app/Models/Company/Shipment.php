<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** إيصال شحن (DHL). */
class Shipment extends CompanyModel
{
    use HasBak;

    public const STATUSES = [0 => 'قيد الشحن', 1 => 'مُسلَّم', 2 => 'مرتجع'];

    protected function casts(): array
    {
        return ['date' => 'date', 'delivered_at' => 'date', 'cost' => 'decimal:4', 'weight' => 'decimal:3', 'status' => 'integer'];
    }
}
