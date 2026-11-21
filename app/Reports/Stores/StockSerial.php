<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Reports\Inventory;
use App\Reports\Links;
use App\Reports\Report;

/** جرد مستودع بالأرقام التسلسلية: الأرقام الموجودة حالياً في المستودع (أُدخلت ولم تخرج). */
class StockSerial extends Report
{
    public function title(): string
    {
        return 'جرد مستودع بالأرقام التسلسلية';
    }

    public function permission(): string
    {
        return 'report.stock_serial';
    }

    public function filters(): array
    {
        return ['store' => ['type' => 'store', 'label' => 'المستودع', 'all' => 'كل المستودعات'], 'item' => ['type' => 'item', 'label' => 'المادة'],
            'to' => ['label' => 'حتى تاريخ'] + $this->period()['to']];
    }

    public function run(array $f): array
    {
        $store = $f['store'] ? (int) $f['store'] : null;
        $expr = Inventory::signedExpr($store);
        $lines = Inventory::lines()->whereNotNull('l.serial_number')->where('i.date', '<=', $f['to'] ?: '9999-12-31')
            ->when($f['item'], fn ($q) => $q->where('l.item_id', (int) $f['item']))
            ->selectRaw("l.item_id, it.name, l.serial_number, i.id, i.invoice_type_id, i.kind, i.serial_no, i.date, {$expr} AS signed")
            ->orderBy('i.date')->orderBy('i.id')->get();

        $state = [];
        foreach ($lines as $l) {
            $key = $l->item_id.'|'.$l->serial_number;
            $state[$key] = ['count' => ($state[$key]['count'] ?? 0) + ((float) $l->signed <=> 0), 'line' => (float) $l->signed > 0 ? $l : ($state[$key]['line'] ?? $l)];
        }
        $rows = [];
        foreach ($state as $s) {
            if ($s['count'] <= 0) {
                continue;
            }
            $l = $s['line'];
            $rows[] = ['item' => $l->item_id.' '.$l->name, 'serial' => $l->serial_number,
                'doc' => Invoice::kindName((int) $l->kind).' '.$l->serial_no, '_link' => null, 'date' => $l->date];
        }

        return self::result([self::table(['item' => ['المادة', 'text'], 'serial' => ['الرقم التسلسلي', 'text'],
            'doc' => ['مستند الإدخال', 'text'], 'date' => ['تاريخ الإدخال', 'date']], $rows, ['item' => 'العدد: '.count($rows)])]);
    }
}
