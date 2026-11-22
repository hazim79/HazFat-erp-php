<?php

namespace App\Reports\Pos;

use App\Models\Company\PosTerminal;
use App\Models\User;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** أداء الكاشير: لكل مستخدم عدد الفواتير والمبيعات والمردودات والحسومات ومتوسط الفاتورة. */
class Cashiers extends Report
{
    public function title(): string
    {
        return 'تقرير أداء الكاشير';
    }

    public function permission(): string
    {
        return 'pos.reports';
    }

    public function filters(): array
    {
        return $this->period() + ['terminal' => ['type' => 'select', 'label' => 'نقطة البيع', 'options' => PosTerminal::orderBy('id')->pluck('name', 'id')->all()]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('invoices as i')->join('pos_shifts as s', 's.id', '=', 'i.pos_shift_id')
            ->whereBetween('i.date', [$from, $to])
            ->when($f['terminal'] !== '', fn ($q) => $q->where('s.terminal_id', (int) $f['terminal']))
            ->groupBy('s.user_id')
            ->selectRaw('s.user_id, SUM(i.kind = 0) AS sales_n, SUM(IF(i.kind = 0, i.net * i.rate, 0)) AS sales,
                SUM(i.kind = 2) AS returns_n, SUM(IF(i.kind = 2, i.net * i.rate, 0)) AS returns, SUM(IF(i.kind = 0, i.discount_amount * i.rate, 0)) AS discount,
                COUNT(DISTINCT s.id) AS shifts')
            ->get();
        $users = User::whereIn('id', $data->pluck('user_id'))->pluck('name', 'id');

        $rows = [];
        $t = ['shifts' => 0, 'sales_n' => 0, 'sales' => 0, 'returns_n' => 0, 'returns' => 0, 'discount' => 0, 'net' => 0];
        foreach ($data as $r) {
            $row = ['shifts' => (int) $r->shifts, 'sales_n' => (int) $r->sales_n, 'sales' => (float) $r->sales, 'returns_n' => (int) $r->returns_n,
                'returns' => (float) $r->returns, 'discount' => (float) $r->discount];
            $row['net'] = $row['sales'] - $row['returns'];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $rows[] = ['user' => $users[$r->user_id] ?? $r->user_id] + $row + ['avg' => $row['sales_n'] ? $row['sales'] / $row['sales_n'] : null];
        }

        return self::result([self::table([
            'user' => ['الكاشير', 'text'], 'shifts' => ['الورديات', 'number'], 'sales_n' => ['فواتير البيع', 'number'], 'sales' => ['المبيعات', 'money'],
            'returns_n' => ['المردودات', 'number'], 'returns' => ['قيمة المردود', 'money'], 'discount' => ['الحسومات', 'money'],
            'net' => ['الصافي', 'money'], 'avg' => ['متوسط الفاتورة', 'money'],
        ], $rows, ['user' => 'المجموع'] + $t + ['avg' => $t['sales_n'] ? $t['sales'] / $t['sales_n'] : null])]);
    }
}
