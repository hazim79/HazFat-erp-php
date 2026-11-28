<?php

namespace Tests\Unit;

use App\Support\Format;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public function test_money_uses_reference_apostrophe_thousands(): void
    {
        $this->assertSame("550'000", Format::plain(550000));
        $this->assertSame("4'331'600", Format::plain('4331600.0000'));
        $this->assertSame("-1'250", Format::plain(-1250));
        $this->assertSame("1'310.50", Format::plain(1310.5, 2));
        $this->assertSame('0', Format::plain(null));
    }

    public function test_money_isolates_direction_for_rtl_pages(): void
    {
        $this->assertSame("\u{2066}1'250'000\u{2069}", Format::money(1250000));
        $this->assertSame("-750'000", Format::strip(Format::money(-750000)));
    }

}
