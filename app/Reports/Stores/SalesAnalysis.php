<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Reports\Links;

/** كشف تحليلي للمبيعات والمشتريات: كل بند بكميته وقيمته الصافية وكلفته وربحه ونسبة الربح. */
class SalesAnalysis extends SalesBase
{
    public function title(): string
    {
        return 'كشف تحليلي للمبيعات والمشتريات';
    }

    public function permission(): string
    {
        return 'report.analysis';
    }

    public function filters(): array
    {
        return $this->sideFilter() + $this->period() + ['account' => ['type' => 'account', 'label' => 'الحساب'],
            'item' => ['type' => 'item', 'label' => 'المادة'], 'store' => ['type' => 'store', 'label' => 'المستودع']];
    }

    public function run(array $f): array
    {
        $sales = ($f['side'] ?? 'sales') === 'sales';
        $lines = $this->lines($f)->selectRaw('l.qty_base, l.net_value_local, l.cost_price, l.item_id, it.name, i.id, i.invoice_type_id, i.kind, i.serial_no, i.date, a.name as account, '.self::SIGN.' AS sign')
            ->orderBy('i.date')->orderBy('i.id')->orderBy('l.line_no')->get();

        $rows = [];
        $t = ['qty' => 0, 'value' => 0, 'cost' => 0, 'profit' => 0];
        foreach ($lines as $l) {
            $sign = (int) $l->sign;
            $row = ['qty' => $sign * (float) $l->qty_base, 'value' => $sign * (float) $l->net_value_local,
                'cost' => $sign * (float) $l->qty_base * (float) $l->cost_price];
            $row['profit'] = $sales ? $row['value'] - $row['cost'] : null;
            foreach ($t as $k => $_) {
                $t[$k] += (float) ($row[$k] ?? 0);
            }
            $rows[] = ['doc' => Invoice::kindName((int) $l->kind).' '.$l->serial_no, '_link' => Links::invoice($l->invoice_type_id, $l->id),
                'date' => $l->date, 'account' => $l->account, 'item' => $l->item_id.' '.$l->name] + $row
                + ['percent' => $sales && $row['cost'] != 0.0 ? $row['profit'] / abs($row['cost']) * 100 : null];
        }
        $columns = ['doc' => ['الفاتورة', 'text'], 'date' => ['التاريخ', 'date'], 'account' => ['الحساب', 'text'], 'item' => ['المادة', 'text'],
            'qty' => ['الكمية', 'qty'], 'value' => ['القيمة الصافية', 'money'], 'cost' => ['الكلفة', 'money']];
        if ($sales) {
            $columns += ['profit' => ['الربح', 'money'], 'percent' => ['نسبة الربح', 'percent']];
        }

        return self::result([self::table($columns, $rows, ['doc' => 'المجموع'] + $t
            + ['percent' => $sales && $t['cost'] != 0 ? $t['profit'] / abs($t['cost']) * 100 : null])]);
    }
}
