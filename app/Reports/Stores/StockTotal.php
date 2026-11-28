<?php

namespace App\Reports\Stores;

use App\Models\Company\Item;
use App\Reports\Inventory;
use App\Reports\Report;

/** كشف إجمالي لمستودع: لكل مادة الرصيد السابق والوارد والصادر في الفترة والرصيد النهائي. */
class StockTotal extends Report
{
    public function title(): string
    {
        return 'كشف اجمالي لمستودع';
    }

    public function permission(): string
    {
        return 'report.stock_total';
    }

    public function filters(): array
    {
        return ['store' => ['type' => 'store', 'label' => 'المستودع', 'all' => 'كل المستودعات']] + $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $store = $f['store'] ? (int) $f['store'] : null;
        $before = Inventory::quantities(date('Y-m-d', strtotime($from.' -1 day')), $store);
        $expr = Inventory::signedExpr($store);
        $moves = Inventory::lines()->whereBetween('i.date', [$from, $to])->groupBy('l.item_id')
            ->selectRaw("l.item_id, SUM(GREATEST({$expr}, 0)) AS qin, SUM(GREATEST(-({$expr}), 0)) AS qout")
            ->get()->keyBy('item_id');

        $rows = [];
        $t = ['opening' => 0, 'in' => 0, 'out' => 0, 'closing' => 0];
        foreach (Item::whereIn('id', array_unique(array_merge(array_keys($before), $moves->keys()->all())))->orderBy('id')->get(['id', 'name']) as $item) {
            $row = ['opening' => $before[$item->id] ?? 0, 'in' => (float) ($moves[$item->id]->qin ?? 0), 'out' => (float) ($moves[$item->id]->qout ?? 0)];
            $row['closing'] = $row['opening'] + $row['in'] - $row['out'];
            if (! array_filter($row, fn ($v) => abs($v) > 0.00005)) {
                continue;
            }
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $rows[] = ['item' => $item->id.' '.$item->name] + $row;
        }

        return self::result([self::table([
            'item' => ['المادة', 'text'], 'opening' => ['الرصيد السابق', 'qty'], 'in' => ['الوارد', 'qty'], 'out' => ['الصادر', 'qty'],
            'closing' => ['الرصيد', 'qty'],
        ], $rows, ['item' => 'المجموع'] + $t)]);
    }
}
