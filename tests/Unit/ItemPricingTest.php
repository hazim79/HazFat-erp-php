<?php

namespace Tests\Unit;

use App\Models\Company\Item;
use App\Support\ItemPricing;
use PHPUnit\Framework\TestCase;

class ItemPricingTest extends TestCase
{
    private function item(array $attrs): Item
    {
        $item = new Item;
        foreach ($attrs as $k => $v) {
            $item->setRawAttributes(array_merge($item->getAttributes(), [$k => $v]));
        }

        return $item;
    }

    public function test_percent_over_average_cost_with_rounding(): void
    {
        $item = $this->item(['avg_cost' => 1050000, 'rounding' => 250]);
        // 1'050'000 × 1.095 = 1'149'750 → أقرب 250 = 1'149'750
        $this->assertSame(1149750.0, ItemPricing::compute($item, 'avg_cost', 9.5));
        // 1'050'000 × 1.123 = 1'179'150 → أقرب 250 = 1'179'250
        $this->assertSame(1179250.0, ItemPricing::compute($item, 'avg_cost', 12.3));
    }

    public function test_trade_discount_is_below_the_regular_price(): void
    {
        $item = $this->item(['regular_price' => 1200000, 'rounding' => 1000]);
        $this->assertSame(1140000.0, ItemPricing::compute($item, 'discount', 5));
    }

    public function test_fixed_price_is_left_to_the_user(): void
    {
        $this->assertNull(ItemPricing::compute($this->item([]), 'fixed', 10));
    }

    public function test_round_without_nearest_keeps_four_decimals(): void
    {
        $this->assertSame(10.1235, ItemPricing::round(10.12345, 0));
        $this->assertSame(1500.0, ItemPricing::round(1374, 500));
    }
}
