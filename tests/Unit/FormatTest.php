<?php

namespace Tests\Unit;

use App\Support\Format;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public function test_money_uses_reference_apostrophe_thousands(): void
    {
        $this->assertSame("550'000", Format::money(550000));
        $this->assertSame("4'331'600", Format::money('4331600.0000'));
        $this->assertSame("-1'250", Format::money(-1250));
        $this->assertSame("1'310.50", Format::money(1310.5, 2));
        $this->assertSame('0', Format::money(null));
    }
}
