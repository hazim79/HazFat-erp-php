<?php

namespace Tests\Unit;

use App\Models\Company\Currency;
use App\Support\Tafqeet;
use PHPUnit\Framework\TestCase;

class TafqeetTest extends TestCase
{
    public function test_numbers_in_words(): void
    {
        $this->assertSame('خمسة وعشرون', Tafqeet::number(25));
        $this->assertSame('مئة وخمسة عشر', Tafqeet::number(115));
        $this->assertSame('ألفان وثلاثمئة', Tafqeet::number(2300));
        $this->assertSame('ثلاثة آلاف', Tafqeet::number(3000));
        $this->assertSame('مئة وخمسون ألف', Tafqeet::number(150000));
        $this->assertSame('مليون ومئتان وخمسون ألف', Tafqeet::number(1250000));
    }

    public function test_amount_with_currency_names(): void
    {
        $dinar = new Currency(['name' => 'دينار', 'name_plural' => 'دنانير', 'part_name' => 'فلس', 'part_plural' => 'فلوس']);
        $this->assertSame('فقط مئة وخمسون ألف دينار لا غير', Tafqeet::words(150000, $dinar));
        $this->assertSame('فقط ثلاثة دنانير لا غير', Tafqeet::words(3, $dinar));

        $dollar = new Currency(['name' => 'دولار', 'name_plural' => 'دولارات', 'part_name' => 'سنت', 'part_plural' => 'سنتات']);
        $this->assertSame('فقط عشرة دولارات وخمسون سنت لا غير', Tafqeet::words(10.5, $dollar));
    }
}
