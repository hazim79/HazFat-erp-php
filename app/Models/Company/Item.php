<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

/** بطاقة مادة (MATCARD في المرجع). */
class Item extends CompanyModel
{
    use HasBak;

    protected function casts(): array
    {
        return [
            'tax_rate' => 'decimal:4', 'min_qty' => 'decimal:4', 'max_qty' => 'decimal:4', 'rounding' => 'decimal:4',
            'regular_price' => 'decimal:4', 'inventory_price' => 'decimal:4', 'avg_cost' => 'decimal:4',
            'last_cost' => 'decimal:4', 'max_cost' => 'decimal:4', 'reconcile_qty' => 'decimal:4',
            'last_cost_date' => 'date', 'reconcile_date' => 'date',
            'copy_previous_qty' => 'boolean', 'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Item $item) {
            if (Auth::check()) {
                $item->updated_by = Auth::id();
                $item->created_by ??= Auth::id();
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ItemType::class, 'item_type_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ItemUnit::class)->orderBy('unit_no');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class)->orderBy('unit_no')->orderBy('level');
    }

    public function pricingRules(): HasMany
    {
        return $this->hasMany(ItemPricingRule::class)->orderBy('level');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ItemBarcode::class)->orderBy('unit_no');
    }

    public function bonuses(): HasMany
    {
        return $this->hasMany(ItemBonus::class);
    }

    public function similarGroups(): BelongsToMany
    {
        return $this->belongsToMany(SimilarGroup::class, 'similar_group_items');
    }

    /** مكوّنات المادة المجمّعة أو الوجبة. */
    public function components(): HasMany
    {
        return $this->hasMany(ItemComponent::class)->orderBy('line_no');
    }

    /** المادة المجمّعة والوجبة تُفكَّك إلى مكوّناتها عند البيع. */
    public function isComposite(): bool
    {
        return in_array($this->type?->behavior, ['kit', 'meal'], true);
    }

    /**
     * الكلفة الحقيقية للوحدة الأساسية من المادة المجمّعة = مجموع (وسطي كلفة المكوّن × عامل وحدته × الكمية)،
     * وتُحسب بالتكرار إن كان المكوّن نفسه مجمّعاً.
     *
     * @param  array<int, array{component_item_id:int|string, unit_no:int|string, qty:float|string}>|null  $components
     */
    public function componentCost(?array $components = null, int $depth = 0): float
    {
        if ($depth > 5) {
            return 0.0;
        }
        $components ??= $this->components()->get(['component_item_id', 'unit_no', 'qty'])->toArray();
        $total = 0.0;
        foreach ($components as $c) {
            $item = static::with(['type', 'units'])->find((int) $c['component_item_id']);
            if (! $item) {
                continue;
            }
            $factor = (float) ($item->units->firstWhere('unit_no', (int) ($c['unit_no'] ?: 1))?->factor ?? 1);
            $unitCost = $item->isComposite() ? $item->componentCost(null, $depth + 1) : (float) $item->avg_cost;
            $total += $unitCost * $factor * (float) $c['qty'];
        }

        return round($total, 4);
    }

    public function price(int $unitNo, int $level): float
    {
        return (float) ($this->prices->where('unit_no', $unitNo)->firstWhere('level', $level)?->price ?? 0);
    }

    public static function findByBarcode(string $barcode): ?array
    {
        $row = ItemBarcode::where('barcode', trim($barcode))->first();

        return $row ? ['item' => static::find($row->item_id), 'unit_no' => $row->unit_no] : null;
    }

    /** الرصيد في كل مستودع (يحدّثه محرك الكلفة في المرحلة 4). */
    public function stockByStore(): array
    {
        return $this->getConnection()->table('item_stock')
            ->join('stores', 'stores.id', '=', 'item_stock.store_id')
            ->where('item_id', $this->id)
            ->orderBy('stores.id')
            ->get(['stores.id', 'stores.name', 'item_stock.qty'])
            ->all();
    }

    public function deletionBlocker(): ?string
    {
        $qty = (float) $this->getConnection()->table('item_stock')->where('item_id', $this->id)->sum('qty');
        if ($qty !== 0.0) {
            return 'لا يمكن حذف مادة لها رصيد في المستودعات.';
        }
        if (ItemComponent::where('component_item_id', $this->id)->exists()) {
            return 'لا يمكن حذف مادة داخلة في مكوّنات مادة مجمّعة أو وجبة.';
        }
        if (InvoiceLine::where('item_id', $this->id)->exists()) {
            return 'لا يمكن حذف مادة عليها حركات (فواتير).';
        }

        return null;
    }
}
