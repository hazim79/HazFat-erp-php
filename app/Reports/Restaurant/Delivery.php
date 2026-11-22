<?php

namespace App\Reports\Restaurant;

use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** التوصيل حسب السائق: عدد الطلبات وقيمتها وأجور التوصيل ومتوسط مدة التوصيل. */
class Delivery extends Report
{
    public function title(): string
    {
        return 'التوصيل حسب السائق';
    }

    public function permission(): string
    {
        return 'restaurant.reports';
    }

    public function filters(): array
    {
        return $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('restaurant_orders as o')
            ->leftJoin('drivers as d', 'd.id', '=', 'o.driver_id')->leftJoin('invoices as i', 'i.id', '=', 'o.invoice_id')
            ->where('o.type', 'delivery')->where('o.status', '!=', 'cancelled')->whereBetween('o.date', [$from, $to])
            ->groupBy('o.driver_id', 'd.name')
            ->selectRaw("COALESCE(d.name, 'بلا سائق') AS name, COUNT(*) AS n, SUM(o.delivery_status = 'delivered') AS done,
                SUM(COALESCE(i.net * i.rate, 0)) AS total, SUM(o.delivery_fee) AS fees,
                AVG(IF(o.delivered_at IS NOT NULL AND o.out_at IS NOT NULL, TIMESTAMPDIFF(MINUTE, o.out_at, o.delivered_at), NULL)) AS minutes")
            ->orderBy('o.driver_id')->get();

        $rows = $data->map(fn ($r) => ['name' => $r->name, 'n' => (int) $r->n, 'done' => (int) $r->done, 'total' => (float) $r->total,
            'fees' => (float) $r->fees, 'minutes' => $r->minutes !== null ? round((float) $r->minutes) : null])->all();

        return self::result([self::table(['name' => ['السائق', 'text'], 'n' => ['الطلبات', 'number'], 'done' => ['المسلّمة', 'number'],
            'total' => ['قيمة الطلبات', 'money'], 'fees' => ['أجور التوصيل', 'money'], 'minutes' => ['متوسط مدة التوصيل (د)', 'number']], $rows,
            ['name' => 'المجموع', 'n' => (int) $data->sum('n'), 'done' => (int) $data->sum('done'), 'total' => (float) $data->sum('total'), 'fees' => (float) $data->sum('fees')])]);
    }
}
