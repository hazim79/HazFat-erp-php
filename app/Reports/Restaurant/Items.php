<?php

namespace App\Reports\Restaurant;

use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** الأصناف المباعة في المطعم: الكمية والقيمة لكل مادة أو لكل قسم مطبخ (من الطلبات المدفوعة). */
class Items extends Report
{
    public function title(): string
    {
        return 'الأصناف المباعة في المطعم';
    }

    public function permission(): string
    {
        return 'restaurant.reports';
    }

    public function filters(): array
    {
        return ['by_station' => ['type' => 'check', 'label' => 'حسب قسم المطبخ']] + $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $q = DB::connection(CompanyDatabase::CONNECTION)->table('restaurant_order_lines as l')
            ->join('restaurant_orders as o', 'o.id', '=', 'l.order_id')->join('items as it', 'it.id', '=', 'l.item_id')
            ->leftJoin('kitchen_stations as s', 's.id', '=', 'l.station_id')
            ->where('o.status', 'paid')->where('l.status', '!=', 'void')->whereBetween('o.date', [$from, $to]);
        $data = $f['by_station']
            ? $q->groupBy('l.station_id', 's.name')->selectRaw("COALESCE(s.name, 'بلا قسم') AS name, SUM(l.qty) AS qty, SUM(l.qty * (l.price + l.modifiers_price)) AS value")->orderByRaw('value DESC')->get()
            : $q->groupBy('l.item_id', 'it.name')->selectRaw("CONCAT(l.item_id, ' ', it.name) AS name, SUM(l.qty) AS qty, SUM(l.qty * (l.price + l.modifiers_price)) AS value")->orderByRaw('qty DESC')->get();
        $grand = (float) $data->sum('value');
        $rows = $data->map(fn ($r) => ['name' => $r->name, 'qty' => (float) $r->qty, 'value' => (float) $r->value,
            'share' => $grand ? (float) $r->value / $grand * 100 : null])->all();

        return self::result([self::table(['name' => [$f['by_station'] ? 'القسم' : 'المادة', 'text'], 'qty' => ['الكمية', 'qty'],
            'value' => ['القيمة', 'money'], 'share' => ['النسبة', 'percent']], $rows, ['name' => 'المجموع', 'qty' => (float) $data->sum('qty'), 'value' => $grand])]);
    }
}
