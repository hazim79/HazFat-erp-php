<?php

namespace Tests\Support;

/**
 * يبني ملف .mdf صغيراً بصيغة صفحات SQL Server 2000 (sysobjects وsyscolumns وصفحات البيانات)
 * لاختبار قارئ القواعد والاستيراد دون ملفات النظام المرجعي الحقيقية.
 */
final class MdfBuilder
{
    private const PAGE = 8192;

    private const TYPES = [
        'int' => [0x38, 4], 'smallint' => [0x34, 2], 'tinyint' => [0x30, 1], 'float' => [0x3E, 8], 'real' => [0x3B, 4],
        'money' => [0x3C, 8], 'smalldatetime' => [0x3A, 4], 'varchar' => [0xA7, 0],
    ];

    /** @var array<int, list<string>> objid => السجلات */
    private array $records = [1 => [], 3 => []];

    private int $nextId = 1001;

    /**
     * @param  list<array{0:string, 1:string, 2?:int}>  $columns  [الاسم، النوع، الطول للنصوص]
     * @param  list<array<string, mixed>>  $rows
     */
    public function table(string $name, array $columns, array $rows): self
    {
        $id = $this->nextId++;
        $this->records[1][] = $this->record(pack('l', $id).'U '.str_repeat("\0", 14).pack('l', 0), [mb_convert_encoding($name, 'UTF-16LE', 'UTF-8')], 2);

        $fixedOffset = 4;
        $varIndex = 0;
        $layout = [];
        foreach ($columns as $i => $col) {
            [$colName, $type] = $col;
            [$xtype, $len] = self::TYPES[$type];
            $length = $len ?: ($col[2] ?? 50);
            $xoffset = $len ? $fixedOffset : -(++$varIndex);
            if ($len) {
                $fixedOffset += $len;
            }
            $layout[] = ['name' => $colName, 'type' => $type, 'len' => $len, 'xoffset' => $xoffset];
            $fixed = pack('l', $id).chr($xtype).chr(0).pack('s', $xtype).pack('s', $length).chr(0).chr(0)
                .pack('s', $i + 1).pack('s', $xoffset).chr(0);
            $this->records[3][] = $this->record(str_pad($fixed, 30, "\0"), [mb_convert_encoding($colName, 'UTF-16LE', 'UTF-8')], 2);
        }

        foreach ($rows as $row) {
            $fixed = '';
            $vars = [];
            $nulls = array_fill(0, count($layout), 0);
            foreach ($layout as $i => $c) {
                $v = $row[$c['name']] ?? null;
                if ($v === null) {
                    $nulls[$i] = 1;
                }
                if ($c['len']) {
                    $fixed .= $v === null ? str_repeat("\0", $c['len']) : self::encode($c['type'], $v);
                } else {
                    $vars[] = $v === null ? '' : (string) iconv('UTF-8', 'CP1256', (string) $v);
                }
            }
            $this->records[$id][] = $this->record($fixed, $vars, count($layout), $nulls);
        }

        return $this;
    }

    public function save(string $path): void
    {
        $out = str_repeat("\0", self::PAGE);   // صفحة رأس الملف
        foreach ($this->records as $objId => $records) {
            $page = null;
            $slots = [];
            $pos = 96;
            $flush = function () use (&$page, &$slots, &$out, $objId) {
                if ($page === null) {
                    return;
                }
                $page[1] = chr(1);
                $page = substr_replace($page, pack('v', count($slots)), 22, 2);
                $page = substr_replace($page, pack('l', $objId), 24, 4);
                foreach ($slots as $s => $off) {
                    $page = substr_replace($page, pack('v', $off), self::PAGE - 2 - 2 * $s, 2);
                }
                $out .= $page;
                $page = null;
                $slots = [];
            };
            foreach ($records as $rec) {
                if ($page === null || $pos + strlen($rec) > self::PAGE - 2 * (count($slots) + 2)) {
                    $flush();
                    $page = str_repeat("\0", self::PAGE);
                    $pos = 96;
                }
                $page = substr_replace($page, $rec, $pos, strlen($rec));
                $slots[] = $pos;
                $pos += strlen($rec);
            }
            $flush();
        }
        file_put_contents($path, $out);
    }

    /** سجل أساسي: الحالة، نهاية الجزء الثابت، الثابت، عدد الأعمدة، خريطة القيم الفارغة، الأعمدة المتغيرة. */
    private function record(string $fixed, array $vars, int $ncol, array $nulls = []): string
    {
        $bitmap = str_repeat("\0", intdiv($ncol + 7, 8));
        foreach ($nulls as $i => $isNull) {
            if ($isNull) {
                $bitmap[intdiv($i, 8)] = chr(ord($bitmap[intdiv($i, 8)]) | (1 << ($i % 8)));
            }
        }
        $head = chr($vars ? 0x30 : 0x10).chr(0).pack('v', 4 + strlen($fixed));
        $body = $head.$fixed.pack('v', $ncol).$bitmap;
        if ($vars) {
            $start = strlen($body) + 2 + 2 * count($vars);
            $ends = '';
            $data = '';
            foreach ($vars as $v) {
                $data .= $v;
                $ends .= pack('v', $start + strlen($data));
            }
            $body .= pack('v', count($vars)).$ends.$data;
        }

        return $body;
    }

    private static function encode(string $type, mixed $v): string
    {
        return match ($type) {
            'int' => pack('l', (int) $v),
            'smallint' => pack('s', (int) $v),
            'tinyint' => chr((int) $v),
            'float' => pack('e', (float) $v),
            'real' => pack('g', (float) $v),
            'money' => (function () use ($v) {
                $n = (int) round((float) $v * 10000);

                return pack('V', $n & 0xFFFFFFFF).pack('l', $n >> 32);
            })(),
            'smalldatetime' => (function () use ($v) {
                $d = new \DateTimeImmutable((string) $v, new \DateTimeZone('UTC'));
                $days = (int) (new \DateTimeImmutable('1900-01-01', new \DateTimeZone('UTC')))->diff($d)->days;

                return pack('v', (int) $d->format('H') * 60 + (int) $d->format('i')).pack('v', $days);
            })(),
        };
    }
}
