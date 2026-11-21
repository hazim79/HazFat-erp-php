<?php

namespace App\Reports\Accounts;

use App\Reports\Ledger;
use App\Reports\Report;

/** كشف إجمالي المشاريع (مراكز الكلفة): المدين والدائن والصافي لكل مشروع، وتفصيله على الحسابات اختيارياً. */
class CostCenters extends Report
{
    public function title(): string
    {
        return 'كشف اجمالي المشاريع';
    }

    public function permission(): string
    {
        return 'report.cost_centers';
    }

    public function filters(): array
    {
        return $this->period() + [
            'cost_center' => ['type' => 'cost_center', 'label' => 'المشروع'],
            'detailed' => ['type' => 'check', 'label' => 'تفصيلي حسب الحسابات'],
        ];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $q = Ledger::lines()->leftJoin('cost_centers as cc', 'cc.id', '=', 'l.cost_center_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereBetween('j.date', [$from, $to])->whereNotNull('l.cost_center_id')
            ->when($f['cost_center'], fn ($q) => $q->where('l.cost_center_id', (int) $f['cost_center']));
        $groups = ['l.cost_center_id', 'cc.name'];
        if ($f['detailed']) {
            array_push($groups, 'l.account_id', 'a.name');
        }
        $data = $q->groupBy(...$groups)
            ->selectRaw(implode(',', $f['detailed'] ? ['l.cost_center_id', 'cc.name as cc', 'l.account_id', 'a.name as account'] : ['l.cost_center_id', 'cc.name as cc'])
                .', SUM(GREATEST(l.amount_local, 0)) AS debit, SUM(GREATEST(-l.amount_local, 0)) AS credit')
            ->orderBy('l.cost_center_id')->get();

        $rows = [];
        $td = $tc = 0.0;
        $last = null;
        foreach ($data as $r) {
            $td += (float) $r->debit;
            $tc += (float) $r->credit;
            if ($f['detailed'] && $last !== $r->cost_center_id) {
                $rows[] = ['name' => $r->cost_center_id.' '.$r->cc, '_class' => 'group'];
                $last = $r->cost_center_id;
            }
            $rows[] = ['name' => $f['detailed'] ? $r->account_id.' '.$r->account : $r->cost_center_id.' '.$r->cc, '_level' => $f['detailed'] ? 1 : 0,
                'debit' => (float) $r->debit, 'credit' => (float) $r->credit, 'net' => (float) $r->debit - (float) $r->credit];
        }

        return self::result([self::table([
            'name' => [$f['detailed'] ? 'المشروع / الحساب' : 'المشروع', 'text'], 'debit' => ['مدين', 'money'],
            'credit' => ['دائن', 'money'], 'net' => ['الصافي', 'money'],
        ], $rows, ['name' => 'المجموع', 'debit' => $td, 'credit' => $tc, 'net' => $td - $tc])]);
    }
}
