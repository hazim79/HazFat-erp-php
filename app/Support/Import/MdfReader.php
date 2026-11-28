<?php

namespace App\Support\Import;

use RuntimeException;

/**
 * قارئ ملفات قواعد النظام المرجعي القديم (.mdf بصيغة صفحات 8KB) مباشرة، دون تثبيت محرك قاعدته؛ تُنقل البيانات إلى MySQL.
 * يقرأ جداول النظام (sysobjects وsyscolumns) لمعرفة الجداول وأعمدتها، ثم سجلات صفحات البيانات.
 * يكفي لنقل البطاقات والأرصدة من النظام المرجعي؛ لا يقرأ النصوص الطويلة (text/ntext/image).
 */
final class MdfReader
{
    private const PAGE = 8192;

    /** نوع العمود => [الاسم، الطول الثابت] */
    private const TYPES = [
        0x38 => ['int', 4], 0xAF => ['char', 0], 0xA7 => ['varchar', 0], 0x34 => ['smallint', 2], 0x3D => ['datetime', 8],
        0x3E => ['float', 8], 0x3C => ['money', 8], 0x6A => ['decimal', 0], 0x6C => ['numeric', 0], 0x68 => ['bit', 1],
        0x23 => ['text', 16], 0xEF => ['nchar', 0], 0xE7 => ['nvarchar', 0], 0x30 => ['tinyint', 1], 0x22 => ['image', 16],
        0x7F => ['bigint', 8], 0x3A => ['smalldatetime', 4], 0x3B => ['real', 4], 0x7A => ['smallmoney', 4],
        0x24 => ['uniqueidentifier', 16], 0x63 => ['ntext', 16], 0xA5 => ['varbinary', 0], 0xAD => ['binary', 0], 0xBD => ['timestamp', 8],
    ];

    /** @var array<string, array{id:int, columns:list<array<string,mixed>>}> اسم الجدول (بأحرف صغيرة) => معرّفه وأعمدته */
    private array $tables = [];

    private string $path;

    public function __construct(string $path)
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('ملف القاعدة غير موجود أو لا يمكن قراءته.');
        }
        $head = file_get_contents($path, false, null, 0, self::PAGE);
        if (strlen($head) < self::PAGE || filesize($path) % self::PAGE !== 0) {
            throw new RuntimeException('الملف ليس ملف قاعدة (.mdf) صالحاً من النظام المرجعي.');
        }
        $this->path = $path;
        $this->loadSchema();
        if (! $this->tables) {
            throw new RuntimeException('لم يُعثر على جداول في الملف؛ تأكد أنه ملف .mdf من النظام المرجعي.');
        }
    }

    /** @return list<string> */
    public function tableNames(): array
    {
        return array_values(array_map(fn ($t) => $t['name'], $this->tables));
    }

    public function has(string $table): bool
    {
        return isset($this->tables[strtolower($table)]);
    }

    /**
     * سجلات عدة جداول في قراءة واحدة للملف.
     * الملف قد يحوي صفحات قديمة متروكة فيها نسخ سابقة من السجلات؛ فإن أُعطي مفتاح الجدول تبقى لكل مفتاح
     * النسخة الأحدث (من الصفحة ذات رقم السجل LSN الأعلى).
     *
     * @param  list<string>  $names
     * @param  array<string, list<string>>  $keys  اسم الجدول => أعمدة المفتاح
     * @return array<string, list<array<string, mixed>>> اسم الجدول كما طُلب => السجلات
     */
    public function read(array $names, array $keys = []): array
    {
        $wanted = [];
        foreach ($names as $name) {
            if ($t = $this->tables[strtolower($name)] ?? null) {
                $wanted[$t['id']] = $name;
            }
        }
        $out = array_fill_keys($names, []);
        if (! $wanted) {
            return $out;
        }
        $latest = [];
        foreach ($this->records(array_keys($wanted)) as [$objId, $rec, $lsn]) {
            $name = $wanted[$objId];
            $row = $this->decodeRow($rec, $this->tables[strtolower($name)]['columns']);
            if (! isset($keys[$name])) {
                $out[$name][] = $row;

                continue;
            }
            $key = implode("\x1F", array_map(fn ($k) => (string) ($row[$k] ?? ''), $keys[$name]));
            if (! isset($latest[$name][$key]) || strcmp($lsn, $latest[$name][$key][0]) >= 0) {
                $latest[$name][$key] = [$lsn, $row];
            }
        }
        foreach ($latest as $name => $rows) {
            $out[$name] = array_values(array_map(fn ($r) => $r[1], $rows));
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $table): array
    {
        return $this->read([$table])[$table];
    }

    private function loadSchema(): void
    {
        $objects = [];
        $columns = [];
        foreach ($this->records([1, 3]) as [$objId, $r]) {
            $f = $r['fixed'];
            if (! $r['var']) {
                continue;
            }
            if ($objId === 1 && strlen($f) >= 24) {
                $id = unpack('l', substr($f, 0, 4))[1];
                $objects[$id] = ['type' => trim(substr($f, 4, 2)), 'name' => self::utf16($r['var'][0])];
            } elseif ($objId === 3 && strlen($f) >= 30) {
                $c = unpack('lid/Cxtype/Cts/sut/slength/Cprec/Cscale/scolid/sxoffset/Cbitpos', substr($f, 0, 17));
                $c['name'] = self::utf16($r['var'][0]);
                $c['type'] = self::TYPES[$c['xtype']][0] ?? 'unknown';
                $columns[$c['id']][] = $c;
            }
        }
        foreach ($objects as $id => $o) {
            if ($o['type'] === 'U' && $o['name'] !== 'dtproperties' && isset($columns[$id])) {
                $cols = $columns[$id];
                usort($cols, fn ($a, $b) => $a['colid'] <=> $b['colid']);
                $this->tables[strtolower($o['name'])] = ['id' => $id, 'name' => $o['name'], 'columns' => $cols];
            }
        }
    }

    /**
     * سجلات صفحات البيانات (نوع 1) للكائنات المطلوبة.
     *
     * @param  list<int>  $objIds
     * @return \Generator<array{0:int, 1:array{fixed:string, null:string, var:list<string>}, 2:string}> مع LSN الصفحة للمقارنة
     */
    private function records(array $objIds): \Generator
    {
        $want = array_flip($objIds);
        $fh = fopen($this->path, 'rb');
        try {
            while (($page = fread($fh, self::PAGE)) !== false && strlen($page) === self::PAGE) {
                if (ord($page[1]) !== 1) {
                    continue;
                }
                $objId = unpack('l', substr($page, 24, 4))[1];
                if (! isset($want[$objId])) {
                    continue;
                }
                $page = self::untear($page);
                $lsn = vsprintf('%010u%010u%05u', unpack('V2a/vb', substr($page, 32, 10)));
                $slots = unpack('v', substr($page, 22, 2))[1];
                for ($s = 0; $s < $slots; $s++) {
                    $off = unpack('v', substr($page, self::PAGE - 2 - 2 * $s, 2))[1];
                    if ($off === 0 || $off >= self::PAGE) {
                        continue;
                    }
                    try {
                        $rec = self::parse($page, $off);
                    } catch (\Throwable) {
                        $rec = null;
                    }
                    if ($rec) {
                        yield [$objId, $rec, $lsn];
                    }
                }
            }
        } finally {
            fclose($fh);
        }
    }

    /** تصحيح كشف الصفحة الممزقة: آخر بتّين من كل قطاع 512 بايت محفوظان في رأس الصفحة. */
    private static function untear(string $page): string
    {
        $flags = ord($page[4]) | (ord($page[5]) << 8);
        if (! ($flags & 0x100)) {
            return $page;
        }
        $bits = unpack('V', substr($page, 60, 4))[1];
        for ($s = 1; $s < 16; $s++) {
            $o = $s * 512 + 511;
            $page[$o] = chr((ord($page[$o]) & 0xFC) | (($bits >> (2 * $s)) & 3));
        }

        return $page;
    }

    /** @return array{fixed:string, null:string, var:list<string>}|null */
    private static function parse(string $p, int $off): ?array
    {
        $status = ord($p[$off]);
        // 0 سجل أساسي، 1 سجل منقول (الصف الذي كبر بعد تعديله فنُقل من مكانه في جداول بلا فهرس عنقودي) وفيه البيانات كاملة؛
        // 2 مؤشر النقل في المكان القديم (بلا بيانات)، وما بعده سجلات فهارس ونصوص: تُترك
        if (! in_array(($status >> 1) & 7, [0, 1], true)) {
            return null;
        }
        $fend = unpack('v', substr($p, $off + 2, 2))[1];
        if ($fend < 4 || $off + $fend + 2 > self::PAGE) {
            return null;
        }
        $fixed = substr($p, $off + 4, $fend - 4);
        $ncol = unpack('v', substr($p, $off + $fend, 2))[1];
        $nb = intdiv($ncol + 7, 8);
        $null = substr($p, $off + $fend + 2, $nb);
        $pos = $off + $fend + 2 + $nb;
        $var = [];
        if ($status & 0x20) {
            $nv = unpack('v', substr($p, $pos, 2))[1];
            $pos += 2;
            $prev = $pos + 2 * $nv - $off;
            for ($k = 0; $k < $nv; $k++) {
                $end = unpack('v', substr($p, $pos + 2 * $k, 2))[1] & 0x7FFF;
                $var[] = $end >= $prev ? substr($p, $off + $prev, $end - $prev) : '';
                $prev = max($prev, $end);
            }
        }

        return ['fixed' => $fixed, 'null' => $null, 'var' => $var];
    }

    private function decodeRow(array $r, array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $i = $c['colid'] - 1;
            $byte = intdiv($i, 8);
            $isNull = $byte < strlen($r['null']) ? (ord($r['null'][$byte]) >> ($i % 8)) & 1 : 0;
            if ($isNull) {
                $out[$c['name']] = null;

                continue;
            }
            if ($c['type'] === 'bit') {
                $out[$c['name']] = $c['xoffset'] > 0 && isset($r['fixed'][$c['xoffset'] - 4])
                    ? (ord($r['fixed'][$c['xoffset'] - 4]) >> $c['bitpos']) & 1 : null;

                continue;
            }
            if ($c['xoffset'] > 0) {
                $len = (self::TYPES[$c['xtype']][1] ?? 0) ?: $c['length'];
                $out[$c['name']] = self::decode($c, substr($r['fixed'], $c['xoffset'] - 4, $len));
            } else {
                $k = -$c['xoffset'] - 1;
                $out[$c['name']] = $k < count($r['var']) ? self::decode($c, $r['var'][$k]) : null;
            }
        }

        return $out;
    }

    private static function decode(array $c, string $b): mixed
    {
        if ($b === '' && ! in_array($c['type'], ['char', 'varchar', 'nchar', 'nvarchar'], true)) {
            return null;
        }
        try {
            return match ($c['type']) {
                'int' => unpack('l', $b)[1],
                'smallint' => unpack('s', $b)[1],
                'tinyint' => ord($b[0]),
                'bigint' => unpack('q', $b)[1],
                'float' => unpack('e', $b)[1],
                'real' => unpack('g', $b)[1],
                'money' => (unpack('l', substr($b, 4, 4))[1] * 4294967296 + unpack('V', substr($b, 0, 4))[1]) / 10000,
                'smallmoney' => unpack('l', $b)[1] / 10000,
                'char', 'varchar' => rtrim((string) iconv('CP1256', 'UTF-8//IGNORE', $b)),
                'nchar', 'nvarchar' => rtrim(self::utf16($b)),
                'datetime' => self::datetime(unpack('V', substr($b, 0, 4))[1] * 10 / 3, unpack('l', substr($b, 4, 4))[1]),
                'smalldatetime' => self::datetime(unpack('v', substr($b, 0, 2))[1] * 60000, unpack('v', substr($b, 2, 2))[1]),
                'decimal', 'numeric' => self::decimal($b, (int) $c['scale']),
                'text', 'ntext', 'image' => null,
                default => bin2hex($b),
            };
        } catch (\Throwable) {
            return null;
        }
    }

    private static function datetime(float $ms, int $days): string
    {
        $ts = (int) floor($ms / 1000);

        return (new \DateTimeImmutable('1900-01-01 00:00:00', new \DateTimeZone('UTC')))
            ->modify("{$days} days")->modify("+{$ts} seconds")->format('Y-m-d H:i:s');
    }

    private static function decimal(string $b, int $scale): float
    {
        $v = 0.0;
        for ($i = strlen($b) - 1; $i >= 1; $i--) {
            $v = $v * 256 + ord($b[$i]);
        }
        $v /= 10 ** $scale;

        return ord($b[0]) ? $v : -$v;
    }

    private static function utf16(string $b): string
    {
        return str_replace("\0", '', (string) mb_convert_encoding($b, 'UTF-8', 'UTF-16LE'));
    }
}
