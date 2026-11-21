<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Reports\Inventory;
use App\Reports\Links;
use App\Reports\Report;

/** كشف يومية مستودع: كل حركات المواد في المستودع خلال الفترة. */
class StoreDaily extends Report
{
    public function title(): string
    {
        return 'كشف يومية مستودع';
    }

    public function permission(): string
    {
        return 'report.store_daily';
    }

    public function filters(): array
    {
        return ['store' => ['type' => 'store', 'label' => 'المستودع', 'all' => 'كل المستودعات']] + $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $store = $f['store'] ? (int) $f['store'] : null;
        $expr = Inventory::signedExpr($store);
        $lines = Inventory::lines()->whereBetween('i.date', [$from, $to])
            ->selectRaw("it.name, l.item_id, l.notes, i.id, i.invoice_type_id, i.kind, i.serial_no, i.date, l.cost_price, {$expr} AS signed")
            ->orderBy('i.date')->orderBy('i.id')->orderBy('l.line_no')->get();

        $rows = [];
        $in = $out = 0.0;
        foreach ($lines as $l) {
            $s = (float) $l->signed;
            if ($s == 0.0) {
                continue;
            }
            $s > 0 ? $in += $s : $out -= $s;
            $rows[] = ['doc' => Invoice::kindName((int) $l->kind).' '.$l->serial_no, '_link' => Links::invoice($l->invoice_type_id, $l->id),
                'date' => $l->date, 'item' => $l->item_id.' '.$l->name, 'in' => $s > 0 ? $s : null, 'out' => $s < 0 ? -$s : null,
                'cost' => abs($s) * (float) $l->cost_price, 'notes' => $l->notes];
        }

        return self::result([self::table([
            'doc' => ['المستند', 'text'], 'date' => ['التاريخ', 'date'], 'item' => ['المادة', 'text'], 'in' => ['وارد', 'qty'],
            'out' => ['صادر', 'qty'], 'cost' => ['القيمة بالكلفة', 'money'], 'notes' => ['البيان', 'text'],
        ], $rows, ['doc' => 'المجموع', 'in' => $in, 'out' => $out])]);
    }
}
