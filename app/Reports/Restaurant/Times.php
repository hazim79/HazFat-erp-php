<?php

namespace App\Reports\Restaurant;

use App\Livewire\Restaurant\Kitchen;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** أوقات التحضير لكل قسم مطبخ: عدد الأصناف ومتوسط وأطول مدة من الإرسال حتى الجاهزية، والمتأخر منها. */
class Times extends Report
{
    public function title(): string
    {
        return 'أوقات التحضير في المطبخ';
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
        $late = Kitchen::LATE_MINUTES;
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('restaurant_order_lines as l')
            ->join('restaurant_orders as o', 'o.id', '=', 'l.order_id')->leftJoin('kitchen_stations as s', 's.id', '=', 'l.station_id')
            ->whereNotNull('l.ready_at')->whereNotNull('l.sent_at')->whereBetween('o.date', [$from, $to])
            ->groupBy('l.station_id', 's.name')
            ->selectRaw("COALESCE(s.name, 'بلا قسم') AS name, COUNT(*) AS n, AVG(TIMESTAMPDIFF(SECOND, l.sent_at, l.ready_at)) / 60 AS avg_min,
                MAX(TIMESTAMPDIFF(SECOND, l.sent_at, l.ready_at)) / 60 AS max_min, SUM(TIMESTAMPDIFF(MINUTE, l.sent_at, l.ready_at) >= {$late}) AS late")
            ->get();
        $rows = $data->map(fn ($r) => ['name' => $r->name, 'n' => (int) $r->n, 'avg' => round((float) $r->avg_min, 1),
            'max' => round((float) $r->max_min, 1), 'late' => (int) $r->late])->all();

        return self::result([self::table(['name' => ['القسم', 'text'], 'n' => ['الأصناف', 'number'], 'avg' => ['متوسط التحضير (د)', 'qty'],
            'max' => ['أطول مدة (د)', 'qty'], 'late' => ["المتأخر (≥ {$late} د)", 'number']], $rows)]);
    }
}
