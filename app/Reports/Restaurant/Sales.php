<?php

namespace App\Reports\Restaurant;

use App\Models\Company\RestaurantOrder;
use App\Models\User;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** مبيعات المطعم حسب نوع الطلب أو الطاولة أو الصالة أو النادل: عدد الطلبات وصافي فواتيرها ومتوسطها. */
class Sales extends Report
{
    private const GROUPS = ['type' => 'نوع الطلب', 'table' => 'الطاولة', 'hall' => 'الصالة', 'waiter' => 'النادل'];

    public function title(): string
    {
        return 'مبيعات المطعم';
    }

    public function permission(): string
    {
        return 'restaurant.reports';
    }

    public function filters(): array
    {
        return ['group' => ['type' => 'select', 'label' => 'حسب', 'options' => self::GROUPS, 'default' => 'type', 'required' => true]] + $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        [$key, $label] = match ($f['group'] ?? 'type') {
            'table' => ['o.table_id', 't.name'], 'hall' => ['t.hall_id', 'h.name'], 'waiter' => ['o.waiter_id', 'o.waiter_id'], default => ['o.type', 'o.type'],
        };
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('restaurant_orders as o')
            ->join('invoices as i', 'i.id', '=', 'o.invoice_id')
            ->leftJoin('dining_tables as t', 't.id', '=', 'o.table_id')->leftJoin('halls as h', 'h.id', '=', 't.hall_id')
            ->where('o.status', 'paid')->whereBetween('o.date', [$from, $to])
            ->groupByRaw($key)->selectRaw("{$key} AS k, MAX({$label}) AS label, COUNT(*) AS n, SUM(i.net * i.rate) AS total, SUM(o.guests) AS guests")
            ->orderByRaw('total DESC')->get();
        $users = User::pluck('name', 'id');

        $rows = [];
        $t = ['n' => 0, 'total' => 0, 'guests' => 0];
        foreach ($data as $r) {
            $name = match ($f['group'] ?? 'type') {
                'type' => RestaurantOrder::TYPES[$r->k] ?? $r->k, 'waiter' => $users[$r->k] ?? '', default => $r->label ?? 'بلا طاولة',
            };
            $row = ['n' => (int) $r->n, 'total' => (float) $r->total, 'guests' => (int) $r->guests ?: null];
            $t['n'] += $row['n'];
            $t['total'] += $row['total'];
            $t['guests'] += (int) $row['guests'];
            $rows[] = ['name' => $name] + $row + ['avg' => $row['n'] ? $row['total'] / $row['n'] : null];
        }

        return self::result([self::table(['name' => [self::GROUPS[$f['group'] ?? 'type'], 'text'], 'n' => ['الطلبات', 'number'],
            'guests' => ['الضيوف', 'number'], 'total' => ['الصافي', 'money'], 'avg' => ['متوسط الطلب', 'money']], $rows,
            ['name' => 'المجموع'] + $t + ['avg' => $t['n'] ? $t['total'] / $t['n'] : null])]);
    }
}
