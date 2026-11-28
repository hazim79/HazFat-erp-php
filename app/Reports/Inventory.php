<?php

namespace App\Reports;

use App\Models\Company\Invoice;
use App\Support\CompanyDatabase;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** استعلامات مشتركة لتقارير المستودعات: الكميات والقيم في أي تاريخ ولأي مستودع. */
final class Inventory
{
    /** إشارة الحركة على المستودع المصدر. */
    public const SIGN = 'CASE WHEN i.kind IN (1,2,4,11) THEN 1 WHEN i.kind IN (0,3,12) THEN -1 '
        .'WHEN i.kind = 8 THEN IF(l.direction = 1, 1, -1) WHEN i.kind = 7 THEN -1 ELSE 0 END';

    /** أسطر الحركات المخزنية (للمواد التي لها رصيد) مع رأس الفاتورة. */
    public static function lines(): Builder
    {
        return DB::connection(CompanyDatabase::CONNECTION)->table('invoice_lines as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->join('items as it', 'it.id', '=', 'l.item_id')
            ->join('item_types as t', 't.id', '=', 'it.item_type_id')
            ->whereIn('i.kind', Invoice::STOCK_KINDS)
            ->whereIn('t.behavior', ['stock', 'raw']);
    }

    /**
     * حركة كل سطر على مستودع معين (أو على كل المستودعات): موجب إدخال، سالب إخراج.
     * المناقلة: إخراج من المستودع المصدر وإدخال في المستلم، وصفر على مستوى الشركة.
     */
    public static function signedExpr(?int $store): string
    {
        if (! $store) {
            return "IF(i.kind = 7, 0, l.qty_base * (".self::SIGN."))";
        }

        return "(CASE WHEN COALESCE(l.store_id, i.store_id) = {$store} THEN l.qty_base * (".self::SIGN.') ELSE 0 END)'
            ." + (CASE WHEN i.kind = 7 AND i.to_store_id = {$store} THEN l.qty_base ELSE 0 END)";
    }

    /** الكمية لكل مادة حتى تاريخ (وبعد تاريخ إن حُدِّد). @return array<int, float> */
    public static function quantities(?string $to, ?int $store = null, ?string $from = null): array
    {
        $expr = self::signedExpr($store);

        return self::lines()
            ->when($to, fn ($q) => $q->where('i.date', '<=', $to))
            ->when($from, fn ($q) => $q->where('i.date', '>=', $from))
            ->groupBy('l.item_id')->selectRaw("l.item_id, SUM({$expr}) AS qty")
            ->pluck('qty', 'item_id')->map(fn ($v) => (float) $v)->all();
    }

    /** وسطي الكلفة لكل مادة في تاريخ: الوسطي بعد آخر حركة حتى ذلك التاريخ. @return array<int, float> */
    public static function averages(string $to): array
    {
        $order = 'CASE i.kind WHEN 4 THEN 0 WHEN 1 THEN 1 WHEN 11 THEN 2 WHEN 2 THEN 3 WHEN 8 THEN 4 WHEN 7 THEN 5 WHEN 3 THEN 6 WHEN 12 THEN 7 ELSE 8 END';
        $ranked = self::lines()->where('i.date', '<=', $to)
            ->selectRaw("l.item_id, l.avg_after, ROW_NUMBER() OVER (PARTITION BY l.item_id ORDER BY i.date DESC, {$order} DESC, i.id DESC, COALESCE(l.direction, 0) DESC, l.line_no DESC) AS rn");

        return DB::connection(CompanyDatabase::CONNECTION)->query()->fromSub($ranked, 'x')->where('rn', 1)
            ->pluck('avg_after', 'item_id')->map(fn ($v) => (float) $v)->all();
    }

    /** قيمة المخزون في تاريخ (الكمية × الوسطي). */
    public static function value(string $to, ?int $store = null): float
    {
        $qty = self::quantities($to, $store);
        $avg = self::averages($to);
        $total = 0.0;
        foreach ($qty as $item => $q) {
            $total += $q * ($avg[$item] ?? 0);
        }

        return round($total, 4);
    }
}
