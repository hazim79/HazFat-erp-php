<?php

namespace App\Reports\Accounts;

use App\Models\Company\SalesmanVisit;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/**
 * كشف زيارات المندوبين: تفصيلي لكل زيارة، أو إجمالي لكل مندوب (الزيارات، الناجحة منها، المحصّل،
 * ومبيعات زبائنه في الفترة حسب "حساب المندوب" في بطاقة الزبون).
 */
class Visits extends Report
{
    public function title(): string
    {
        return 'كشف زيارات المندوبين';
    }

    public function permission(): string
    {
        return 'report.visits';
    }

    public function filters(): array
    {
        return $this->period() + [
            'salesman' => ['type' => 'leaf_account', 'label' => 'المندوب'],
            'account' => ['type' => 'leaf_account', 'label' => 'الزبون'],
            'result' => ['type' => 'select', 'label' => 'النتيجة', 'options' => SalesmanVisit::RESULTS],
            'summary' => ['type' => 'check', 'label' => 'إجمالي حسب المندوب'],
        ];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $q = $db->table('salesman_visits as v')
            ->leftJoin('accounts as s', 's.id', '=', 'v.salesman_account_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'v.account_id')
            ->leftJoin('areas as ar', 'ar.id', '=', 'v.area_id')
            ->whereBetween('v.date', [$from, $to])
            ->when($f['salesman'], fn ($q) => $q->where('v.salesman_account_id', (int) $f['salesman']))
            ->when($f['account'], fn ($q) => $q->where('v.account_id', (int) $f['account']))
            ->when($f['result'] !== '', fn ($q) => $q->where('v.result', (int) $f['result']));

        if ($f['summary']) {
            $data = $q->groupBy('v.salesman_account_id', 's.name')
                ->selectRaw('v.salesman_account_id, s.name, COUNT(*) AS visits, SUM(v.result IN (0, 1)) AS success,
                    COUNT(DISTINCT v.account_id) AS customers, SUM(v.collected) AS collected')
                ->orderBy('v.salesman_account_id')->get();
            // مبيعات زبائن كل مندوب في الفترة (الصافي بالعملة المحلية، والمردود بالسالب)
            $sales = $db->table('invoices as i')->join('accounts as c', 'c.id', '=', 'i.account_id')
                ->whereIn('i.kind', [0, 2])->whereBetween('i.date', [$from, $to])->whereNotNull('c.salesman_account_id')
                ->groupBy('c.salesman_account_id')
                ->selectRaw('c.salesman_account_id, SUM(IF(i.kind = 2, -1, 1) * i.net * i.rate) AS total')
                ->pluck('total', 'salesman_account_id');

            $rows = [];
            $t = ['visits' => 0, 'success' => 0, 'customers' => 0, 'collected' => 0, 'sales' => 0];
            foreach ($data as $r) {
                $row = ['visits' => (int) $r->visits, 'success' => (int) $r->success, 'customers' => (int) $r->customers,
                    'collected' => (float) $r->collected, 'sales' => (float) ($sales[$r->salesman_account_id] ?? 0)];
                foreach ($t as $k => $_) {
                    $t[$k] += $row[$k];
                }
                $rows[] = ['salesman' => $r->salesman_account_id.' '.$r->name] + $row
                    + ['rate' => $row['visits'] ? $row['success'] / $row['visits'] * 100 : null];
            }

            return self::result([self::table([
                'salesman' => ['المندوب', 'text'], 'visits' => ['الزيارات', 'number'], 'success' => ['الناجحة', 'number'],
                'rate' => ['نسبة النجاح', 'percent'], 'customers' => ['عدد الزبائن', 'number'], 'collected' => ['المحصّل', 'money'],
                'sales' => ['مبيعات زبائنه', 'money'],
            ], $rows, ['salesman' => 'المجموع'] + $t)]);
        }

        $rows = [];
        $collected = 0.0;
        foreach ($q->orderBy('v.date')->orderBy('v.time_in')->get(['v.*', 's.name as salesman', 'a.name as account', 'ar.name as area']) as $v) {
            $collected += (float) $v->collected;
            $rows[] = ['date' => $v->date, '_link' => route('cards.visit', ['id' => $v->id]), 'time' => trim(substr((string) $v->time_in, 0, 5).' - '.substr((string) $v->time_out, 0, 5), ' -'),
                'salesman' => $v->salesman, 'account' => $v->account, 'area' => $v->area,
                'purpose' => SalesmanVisit::PURPOSES[$v->purpose] ?? '', 'result' => SalesmanVisit::RESULTS[$v->result] ?? '',
                'collected' => (float) $v->collected ?: null, 'next' => $v->next_visit, 'notes' => $v->notes];
        }

        return self::result([self::table([
            'date' => ['التاريخ', 'date'], 'time' => ['الوقت', 'text'], 'salesman' => ['المندوب', 'text'], 'account' => ['الزبون', 'text'],
            'area' => ['المنطقة', 'text'], 'purpose' => ['الغرض', 'text'], 'result' => ['النتيجة', 'text'], 'collected' => ['المحصّل', 'money'],
            'next' => ['الزيارة القادمة', 'date'], 'notes' => ['ملاحظات', 'text'],
        ], $rows, ['date' => 'المجموع ('.count($rows).' زيارة)', 'collected' => $collected])]);
    }
}
