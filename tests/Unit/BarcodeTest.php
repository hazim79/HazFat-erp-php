<?php

namespace Tests\Unit;

use App\Support\Barcode;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class BarcodeTest extends TestCase
{
    public function test_code128_table_is_well_formed(): void
    {
        $table = (new ReflectionClass(Barcode::class))->getConstant('C128');
        $this->assertCount(107, $table);
        $this->assertCount(107, array_unique($table));
        foreach (array_slice($table, 0, 106) as $i => $p) {
            $this->assertSame(11, array_sum(str_split($p)), "pattern {$i}");
            $this->assertSame(6, strlen($p), "pattern {$i}");
        }
        $this->assertSame(13, array_sum(str_split($table[106])));
    }

    public function test_code128_known_sequences(): void
    {
        $m = Barcode::code128('A');
        $this->assertStringStartsWith('11010010000', $m);                   // Start B
        $this->assertSame('10100011000', substr($m, 11, 11));               // 'A'
        $this->assertStringEndsWith('1100011101011', $m);                   // Stop
        // checksum: (104 + 1×33) mod 103 = 34 → pattern 131123
        $this->assertSame('10001011000', substr($m, 22, 11));
    }

    public function test_ean13_structure(): void
    {
        $this->assertTrue(Barcode::isEan13('8806094215533'));
        $this->assertFalse(Barcode::isEan13('8806094215537'));
        $m = Barcode::ean13('8806094215533');
        $this->assertSame(95, strlen($m));
        $this->assertStringStartsWith('101', $m);
        $this->assertSame('01010', substr($m, 45, 5));
        $this->assertStringEndsWith('101', $m);
        // الخانة الأخيرة 3 بنمط R = عكس L(3)=0111101
        $this->assertSame('1000010', substr($m, 85, 7));
        $this->assertStringContainsString('<svg', Barcode::svg('8806094215533', 38, 15));
    }
}
