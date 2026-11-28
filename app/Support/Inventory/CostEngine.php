<?php

namespace App\Support\Inventory;

use App\Models\Company\Invoice;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/**
 * محرك الكلفة بالمتوسط المرجّح المتحرك (يحاكي UpdateBill/RebBill في النظام المرجعي).
 *
 * تُعالَج الحركات بترتيب (التاريخ، ترتيب النوع، رقم الفاتورة، المكوّنات قبل النواتج، رقم السطر).
 * أي تعديل على حركة قديمة يعيد احتساب كل الحركات من تاريخها: كلفة الوحدة (cost_price)،
 * ورصيد المادة بعد الحركة (stock_after)، والوسطي بعدها (avg_after)؛ ثم يحدّث بطاقة المادة
 * (الوسطي، آخر شراء، أعلى شراء) ورصيد كل مستودع.
 *
 * قواعد الكلفة:
 * - الشراء وأول المدة ومذكرة الإدخال: تدخل بكلفتها (قيمة البند بعد الحسم والنفقات ÷ الكمية) فيتغير الوسطي.
 * - ناتج التصنيع: يدخل بكلفة المكوّنات + المصاريف موزعةً على الكميات الناتجة.
 * - مردود الشراء: يخرج بسعر المردود (قيمته بعد الحسم ÷ الكمية) فيتغير الوسطي.
 * - البيع والإخراج والمكوّنات: تخرج بالوسطي، ومردود البيع يدخل بالوسطي.
 * - المادة المجمّعة والوجبة: لا رصيد لها؛ تخرج مكوّناتها (أسطر تابعة) وكلفتها مجموع كلفة المكوّنات.
 * - المناقلة: تنقل الرصيد بين المستودعين بالوسطي ولا تغيّر الرصيد الكلي.
 */
final class CostEngine
{
    /** ترتيب الأنواع داخل اليوم الواحد: الإدخالات قبل الإخراجات. */
    private const KIND_ORDER = [4 => 0, 1 => 1, 11 => 2, 2 => 3, 8 => 4, 7 => 5, 3 => 6, 12 => 7, 0 => 8];

    /** @var array<int, array{qty: float, avg: float}> */
    private array $state = [];

    /** @var array<int, float|null> آخر كلفة إدخال بالشراء أو أول المدة لكل مادة (لبيع مادة وسطيها صفر) */
    private array $lastIn = [];

    /**
     * يعيد احتساب الكلفة من تاريخ معين.
     *
     * @param  int[]  $extraItems  مواد حُذفت حركاتها (لتحديث بطاقاتها وأرصدتها حتى لو لم تبقَ لها حركات)
     */
    public static function recalc(string $fromDate, array $extraItems = []): void
    {
        (new self)->run($fromDate, $extraItems);
    }

    /** إعادة احتساب كل الحركات منذ بداية السنة (صيانة). */
    public static function rebuildAll(): void
    {
        $min = DB::connection(CompanyDatabase::CONNECTION)->table('invoices')->min('date');
        $items = DB::connection(CompanyDatabase::CONNECTION)->table('items')->pluck('id')->all();
        (new self)->run($min ?? '1900-01-01', $items);
    }

    private function run(string $fromDate, array $extraItems): void
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $order = 'CASE i.kind '.implode(' ', array_map(fn ($k, $o) => "WHEN {$k} THEN {$o}", array_keys(self::KIND_ORDER), self::KIND_ORDER)).' END';

        $rows = $db->table('invoice_lines as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->whereIn('i.kind', Invoice::STOCK_KINDS)
            ->whereIn('l.item_id', self::stockItems())
            ->where('i.date', '>=', $fromDate)
            ->orderBy('i.date')->orderByRaw($order)->orderBy('i.id')
            ->orderByRaw('COALESCE(l.direction, 0)')->orderBy('l.line_no')
            ->get(['l.id', 'l.item_id', 'l.qty_base', 'l.net_value_local', 'l.direction', 'l.cost_price', 'l.stock_after',
                'l.avg_after', 'i.id as invoice_id', 'i.kind', 'i.expense_amount', 'i.rate']);

        // مجاميع فواتير التصنيع: كمية النواتج، لتوزيع الكلفة عليها
        $productQty = [];
        $componentCost = [];
        foreach ($rows as $r) {
            if ((int) $r->kind === Invoice::MANUFACTURING && (int) $r->direction === 1) {
                $productQty[$r->invoice_id] = ($productQty[$r->invoice_id] ?? 0) + (float) $r->qty_base;
            }
        }

        $touched = array_fill_keys($extraItems, true);
        foreach ($rows as $r) {
            $item = (int) $r->item_id;
            $touched[$item] = true;
            $s = $this->stateOf($item, $fromDate, $order);
            $qty = (float) $r->qty_base;
            $kind = (int) $r->kind;
            $cost = $s['avg'];

            if ($kind === Invoice::TRANSFER) {
                // لا يتغير الرصيد الكلي ولا الوسطي
            } elseif ($kind === Invoice::MANUFACTURING && (int) $r->direction === 1) {
                $total = ($componentCost[$r->invoice_id] ?? 0) + (float) $r->expense_amount * (float) $r->rate;
                $share = ($productQty[$r->invoice_id] ?? 0) > 0 ? $total * $qty / $productQty[$r->invoice_id] : 0;
                $cost = $qty > 0 ? $share / $qty : 0;
                $s = $this->receive($s, $qty, $cost);
            } elseif ($kind === Invoice::MANUFACTURING) {
                $componentCost[$r->invoice_id] = ($componentCost[$r->invoice_id] ?? 0) + $qty * $s['avg'];
                $s['qty'] -= $qty;
            } elseif (in_array($kind, [Invoice::PURCHASE, Invoice::OPENING, Invoice::RECEIPT_NOTE], true)) {
                $cost = $qty > 0 ? (float) $r->net_value_local / $qty : 0;
                $s = $this->receive($s, $qty, $cost);
                if ($kind !== Invoice::RECEIPT_NOTE && $qty > 0) {
                    $this->lastIn[$item] = $cost;
                }
            } elseif ($kind === Invoice::PURCHASE_RETURN) {
                $cost = $qty > 0 ? (float) $r->net_value_local / $qty : $s['avg'];
                $s = $this->issueAt($s, $qty, $cost);
            } elseif ($kind === Invoice::SALE_RETURN) {
                // كما في UpdateBill: مردود البيع بالوسطي، فإن كان الوسطي صفراً فبقيمة المردود
                if ($s['avg'] == 0.0 && $qty > 0) {
                    $s['avg'] = $cost = (float) $r->net_value_local / $qty;
                }
                $s['qty'] += $qty;
            } else {
                // كما في UpdateBill: بيع مادة وسطيها صفر (بيع قبل تسجيل شرائها) بكلفة آخر شراء أو أول مدة، وإلا بسعر البيع
                if ($kind === Invoice::SALE && $s['avg'] == 0.0 && $qty > 0) {
                    $s['avg'] = $cost = $this->lastInCost($item, $fromDate, $order) ?? (float) $r->net_value_local / $qty;
                }
                $s['qty'] -= $qty;
            }

            $this->state[$item] = $s;
            $values = ['cost_price' => round($cost, 4), 'stock_after' => round($s['qty'], 4), 'avg_after' => round($s['avg'], 4)];
            if (abs((float) $r->cost_price - $values['cost_price']) > 0.00005
                || abs((float) $r->stock_after - $values['stock_after']) > 0.00005
                || abs((float) $r->avg_after - $values['avg_after']) > 0.00005) {
                $db->table('invoice_lines')->where('id', $r->id)->update($values);
            }
        }

        $this->updateItems(array_keys($touched), $fromDate, $order);
        self::rollUpComposites($fromDate);
    }

    /**
     * كلفة سطر المادة المجمّعة = مجموع كلفة أسطر مكوّناتها، ووسطي بطاقتها = كلفة مكوّناتها الحالية
     * (فيُبنى عليه سعر البيع).
     */
    private static function rollUpComposites(string $fromDate): void
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $db->update('UPDATE invoice_lines p
            JOIN invoices i ON i.id = p.invoice_id
            JOIN (SELECT parent_line_id, SUM(cost_price * qty_base) AS c FROM invoice_lines WHERE parent_line_id IS NOT NULL GROUP BY parent_line_id) x
              ON x.parent_line_id = p.id
            SET p.cost_price = IF(p.qty_base > 0, ROUND(x.c / p.qty_base, 4), 0)
            WHERE i.date >= ?', [$fromDate]);

        $composites = \App\Models\Company\Item::query()
            ->whereIn('item_type_id', fn ($q) => $q->select('id')->from('item_types')->whereIn('behavior', ['kit', 'meal']))
            ->whereIn('id', fn ($q) => $q->select('item_id')->from('item_components'))
            ->get();
        foreach ($composites as $item) {
            $cost = $item->componentCost();
            if (abs((float) $item->avg_cost - $cost) > 0.00005) {
                $db->table('items')->where('id', $item->id)->update(['avg_cost' => $cost]);
            }
        }
    }

    /** إخراج بسعر محدد (مردود الشراء): وسطي جديد = (الرصيد × الوسطي − الكمية × السعر) ÷ الرصيد الجديد. */
    private function issueAt(array $s, float $qty, float $cost): array
    {
        $newQty = $s['qty'] - $qty;
        if ($s['qty'] <= 0 || $newQty <= 0.00005) {
            return ['qty' => $newQty, 'avg' => $s['avg']];
        }

        return ['qty' => $newQty, 'avg' => max(0, ($s['qty'] * $s['avg'] - $qty * $cost) / $newQty)];
    }

    /** المواد التي لها رصيد (المخزنية والأولية)؛ الخدمية لا تدخل المستودع. */
    private static function stockItems(): \Closure
    {
        return fn ($q) => $q->select('it.id')->from('items as it')->join('item_types as t', 't.id', '=', 'it.item_type_id')
            ->whereIn('t.behavior', ['stock', 'raw']);
    }

    /** إدخال بكلفة: وسطي جديد = (الرصيد × الوسطي + الكمية × الكلفة) ÷ الرصيد الجديد. */
    private function receive(array $s, float $qty, float $cost): array
    {
        $newQty = $s['qty'] + $qty;
        if ($s['qty'] <= 0 || $newQty <= 0) {
            // رصيد سالب أو صفر: الوسطي = كلفة الإدخال
            return ['qty' => $newQty, 'avg' => $cost];
        }

        return ['qty' => $newQty, 'avg' => ($s['qty'] * $s['avg'] + $qty * $cost) / $newQty];
    }

    /** آخر كلفة شراء أو أول مدة للمادة: مما مرّ في هذه الدورة، وإلا من الحركات قبل تاريخ البدء. */
    private function lastInCost(int $item, string $fromDate, string $order): ?float
    {
        if (! array_key_exists($item, $this->lastIn)) {
            $last = DB::connection(CompanyDatabase::CONNECTION)->table('invoice_lines as l')
                ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->whereIn('i.kind', [Invoice::PURCHASE, Invoice::OPENING])->where('l.item_id', $item)
                ->where('i.date', '<', $fromDate)->where('l.qty_base', '>', 0)
                ->orderByDesc('i.date')->orderByRaw($order.' DESC')->orderByDesc('i.id')->orderByDesc('l.line_no')
                ->first(['l.net_value_local', 'l.qty_base']);
            $this->lastIn[$item] = $last ? (float) $last->net_value_local / (float) $last->qty_base : null;
        }

        return $this->lastIn[$item];
    }

    /** حالة المادة قبل تاريخ البدء: من آخر حركة سابقة محسوبة. */
    private function stateOf(int $item, string $fromDate, string $order): array
    {
        if (isset($this->state[$item])) {
            return $this->state[$item];
        }
        $last = DB::connection(CompanyDatabase::CONNECTION)->table('invoice_lines as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->whereIn('i.kind', Invoice::STOCK_KINDS)
            ->where('l.item_id', $item)
            ->where('i.date', '<', $fromDate)
            ->orderByDesc('i.date')->orderByRaw($order.' DESC')->orderByDesc('i.id')
            ->orderByRaw('COALESCE(l.direction, 0) DESC')->orderByDesc('l.line_no')
            ->first(['l.stock_after', 'l.avg_after']);

        return $this->state[$item] = ['qty' => (float) ($last->stock_after ?? 0), 'avg' => (float) ($last->avg_after ?? 0)];
    }

    /** بطاقة المادة (الوسطي، آخر وأعلى شراء) ورصيد كل مستودع. */
    private function updateItems(array $items, string $fromDate, string $order): void
    {
        if (! $items) {
            return;
        }
        $db = DB::connection(CompanyDatabase::CONNECTION);

        foreach (array_chunk($items, 500) as $chunk) {
            foreach ($chunk as $item) {
                $hasLines = isset($this->state[$item]) || $db->table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                    ->whereIn('i.kind', Invoice::STOCK_KINDS)->where('l.item_id', $item)->exists();
                $avg = $hasLines ? $this->stateOf($item, '9999-12-31', $order)['avg'] : 0.0;

                $purchases = $db->table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                    ->where('i.kind', Invoice::PURCHASE)->where('l.item_id', $item)->where('l.qty_base', '>', 0);
                $last = (clone $purchases)->orderByDesc('i.date')->orderByDesc('i.id')->orderByDesc('l.line_no')
                    ->first(['i.date', 'l.net_value_local', 'l.qty_base']);
                $max = (clone $purchases)->max(DB::raw('l.net_value_local / l.qty_base'));

                $db->table('items')->where('id', $item)->update([
                    'avg_cost' => round($avg, 4),
                    'last_cost' => $last ? round((float) $last->net_value_local / (float) $last->qty_base, 4) : 0,
                    'last_cost_date' => $last?->date,
                    'max_cost' => round((float) $max, 4),
                ]);
            }

            // أرصدة المستودعات من الحركات (المناقلة: إخراج من المستودع وإدخال إلى المستودع الآخر)
            $db->table('item_stock')->whereIn('item_id', $chunk)->delete();
            $signs = 'CASE WHEN i.kind IN (1,2,4,11) THEN 1 WHEN i.kind IN (0,3,12) THEN -1 '
                .'WHEN i.kind = 8 THEN IF(l.direction = 1, 1, -1) WHEN i.kind = 7 THEN -1 ELSE 0 END';
            $moves = $db->table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->whereIn('l.item_id', $chunk)->whereIn('i.kind', Invoice::STOCK_KINDS)->whereIn('l.item_id', self::stockItems())
                ->selectRaw("l.item_id, COALESCE(l.store_id, i.store_id) AS store_id, SUM(l.qty_base * ({$signs})) AS qty")
                ->groupBy('l.item_id', DB::raw('COALESCE(l.store_id, i.store_id)'));
            $incoming = $db->table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->whereIn('l.item_id', $chunk)->where('i.kind', Invoice::TRANSFER)->whereIn('l.item_id', self::stockItems())
                ->selectRaw('l.item_id, i.to_store_id AS store_id, SUM(l.qty_base) AS qty')
                ->groupBy('l.item_id', 'i.to_store_id');

            $totals = [];
            foreach ($moves->get()->concat($incoming->get()) as $m) {
                $key = $m->item_id.'-'.$m->store_id;
                $totals[$key] = ['item_id' => $m->item_id, 'store_id' => $m->store_id, 'qty' => ($totals[$key]['qty'] ?? 0) + (float) $m->qty];
            }
            $rows = array_values(array_filter($totals, fn ($t) => $t['store_id'] !== null && round($t['qty'], 4) != 0.0));
            if ($rows) {
                $db->table('item_stock')->insert($rows);
            }
        }
    }
}
