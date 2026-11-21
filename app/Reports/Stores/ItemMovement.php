<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Models\Company\Item;
use App\Reports\Inventory;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\Format;
use InvalidArgumentException;

/** كشف حركة مادة: الرصيد السابق ثم كل حركة إدخال وإخراج بالسعر والكلفة والرصيد بعدها. */
class ItemMovement extends Report
{
    public function title(): string
    {
        return 'كشف حركة مادة';
    }

    public function permission(): string
    {
        return 'report.item_movement';
    }

    public function filters(): array
    {
        return ['item' => ['type' => 'item', 'label' => 'المادة']] + $this->period() + ['store' => ['type' => 'store', 'label' => 'المستودع']];
    }

    public function run(array $f): array
    {
        if (! $f['item'] || ! ($item = Item::find((int) $f['item']))) {
            throw new InvalidArgumentException('اختر المادة.');
        }
        [$from, $to] = self::dates($f);
        $store = $f['store'] ? (int) $f['store'] : null;
        $expr = Inventory::signedExpr($store);
        $opening = (float) Inventory::lines()->where('l.item_id', $item->id)->where('i.date', '<', $from)->sum(\DB::raw($expr));

        $lines = Inventory::lines()->where('l.item_id', $item->id)->whereBetween('i.date', [$from, $to])
            ->leftJoin('accounts as a', 'a.id', '=', 'i.account_id')
            ->selectRaw("l.qty_base, l.price, l.factor, l.cost_price, l.value, i.id, i.invoice_type_id, i.kind, i.serial_no, i.date, i.rate, a.name as account, {$expr} AS signed")
            ->orderBy('i.date')->orderBy('i.id')->orderBy('l.line_no')->get();

        $rows = [['doc' => 'الرصيد السابق', 'balance' => $opening, '_class' => 'muted']];
        $balance = $opening;
        $in = $out = 0.0;
        foreach ($lines as $l) {
            $signed = (float) $l->signed;
            if ($signed == 0.0) {
                continue;
            }
            $balance += $signed;
            $signed > 0 ? $in += $signed : $out -= $signed;
            $rows[] = ['doc' => Invoice::kindName((int) $l->kind).' '.$l->serial_no, '_link' => Links::invoice($l->invoice_type_id, $l->id),
                'date' => $l->date, 'account' => $l->account, 'in' => $signed > 0 ? $signed : null, 'out' => $signed < 0 ? -$signed : null,
                'price' => (float) $l->factor > 0 ? (float) $l->price * (float) $l->rate / (float) $l->factor : null,
                'cost' => (float) $l->cost_price, 'balance' => $balance];
        }

        return self::result([self::table([
            'doc' => ['المستند', 'text'], 'date' => ['التاريخ', 'date'], 'account' => ['الحساب', 'text'], 'in' => ['وارد', 'qty'],
            'out' => ['صادر', 'qty'], 'price' => ['السعر', 'money'], 'cost' => ['الكلفة', 'money'], 'balance' => ['الرصيد', 'qty'],
        ], $rows, ['doc' => 'المجموع', 'in' => $in, 'out' => $out, 'balance' => $balance])], [
            ['المادة', $item->id.' '.$item->name], ['الوسطي الحالي', Format::money($item->avg_cost)],
        ]);
    }
}
