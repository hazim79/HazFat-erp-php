<?php

namespace App\Reports\Accounts;

use App\Models\Company\Paper;
use App\Models\Company\PaperLine;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف سندات الديون: الأوراق والشيكات بحالاتها واستحقاقاتها. */
class Papers extends Report
{
    public function title(): string
    {
        return 'كشف سندات الديون';
    }

    public function permission(): string
    {
        return 'report.papers';
    }

    public function filters(): array
    {
        return [
            'kind' => ['type' => 'select', 'label' => 'النوع', 'options' => Paper::KINDS],
            'status' => ['type' => 'select', 'label' => 'الحالة', 'options' => PaperLine::STATUSES],
            'account' => ['type' => 'account', 'label' => 'الحساب'],
            'due_from' => ['type' => 'date', 'label' => 'استحقاق من'],
            'due_to' => ['type' => 'date', 'label' => 'استحقاق إلى'],
        ];
    }

    public function run(array $f): array
    {
        $q = DB::connection(CompanyDatabase::CONNECTION)->table('paper_lines as pl')
            ->join('papers as p', 'p.id', '=', 'pl.paper_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'p.account_id')
            ->whereNotIn('p.account_id', \App\Reports\Ledger::hiddenIds() ?: [0])
            ->when($f['kind'] !== '', fn ($q) => $q->where('p.kind', (int) $f['kind']))
            ->when($f['status'] !== '', fn ($q) => $q->where('pl.status', (int) $f['status']))
            ->when($f['account'], fn ($q) => $q->where('p.account_id', (int) $f['account']))
            ->when($f['due_from'], fn ($q) => $q->where('pl.due_date', '>=', $f['due_from']))
            ->when($f['due_to'], fn ($q) => $q->where('pl.due_date', '<=', $f['due_to']))
            ->orderBy('pl.due_date')->orderBy('pl.id');

        $rows = [];
        $total = 0.0;
        foreach ($q->get(['p.id as paper_id', 'p.kind', 'p.serial_no', 'p.rate', 'a.name as account', 'pl.number', 'pl.bank', 'pl.amount',
            'pl.due_date', 'pl.status', 'pl.settled_at', 'pl.commission']) as $r) {
            $total += (float) $r->amount * (float) $r->rate;
            $rows[] = ['doc' => Paper::KINDS[$r->kind].' '.$r->serial_no, '_link' => route('entries.papers', ['id' => $r->paper_id]),
                'account' => $r->account, 'number' => $r->number, 'bank' => $r->bank, 'amount' => (float) $r->amount * (float) $r->rate,
                'due' => $r->due_date, 'status' => PaperLine::STATUSES[$r->status] ?? '', 'settled' => $r->settled_at,
                'commission' => (float) $r->commission ?: null];
        }

        return self::result([self::table([
            'doc' => ['السند', 'text'], 'account' => ['الحساب', 'text'], 'number' => ['رقم الورقة', 'text'], 'bank' => ['المصرف', 'text'],
            'amount' => ['المبلغ', 'money'], 'due' => ['الاستحقاق', 'date'], 'status' => ['الحالة', 'text'],
            'settled' => ['تاريخ التسديد', 'date'], 'commission' => ['العمولة', 'money'],
        ], $rows, ['doc' => 'المجموع ('.count($rows).')', 'amount' => $total])]);
    }
}
