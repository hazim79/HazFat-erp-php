<?php

namespace App\Reports\Audit;

use App\Models\Company\Journal;
use App\Models\User;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف القيود المحذوفة أو المعدلة: النسخ السابقة من جدول التدقيق journals_bak. */
class DeletedEntries extends Report
{
    public function title(): string
    {
        return 'كشف القيود المحذوفة أو المعدلة';
    }

    public function permission(): string
    {
        return 'report.deleted_entries';
    }

    public function filters(): array
    {
        return $this->period() + ['action' => ['type' => 'select', 'label' => 'العملية', 'options' => [1 => 'تعديل', 2 => 'حذف']]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $rows = DB::connection(CompanyDatabase::CONNECTION)->table('journals_bak as b')
            ->leftJoin('journals as cur', 'cur.id', '=', 'b.id')
            ->whereBetween(DB::raw('DATE(b.bak_date)'), [$from, $to])
            ->when($f['action'] !== '', fn ($q) => $q->where('b.bak_kind', (int) $f['action']))
            ->orderByDesc('b.bak_date')
            ->get(['b.*', 'cur.id as current_id']);
        $users = User::whereIn('id', $rows->pluck('bak_user_id')->filter()->unique())->pluck('name', 'id');

        $out = [];
        foreach ($rows as $r) {
            $out[] = ['when' => $r->bak_date, 'user' => $users[$r->bak_user_id] ?? '', 'action' => (int) $r->bak_kind === 2 ? 'حذف' : 'تعديل',
                'doc' => Journal::kindName((int) $r->kind).' '.$r->serial_no,
                '_link' => $r->current_id ? Links::journal((int) $r->kind, (int) $r->id, $r->source_id ? (int) $r->source_id : null) : null,
                'date' => $r->date, 'notes' => $r->notes, 'amount' => (float) $r->amount * (float) $r->rate, 'version' => $r->bak_version];
        }

        return self::result([self::table([
            'when' => ['وقت العملية', 'text'], 'user' => ['المستخدم', 'text'], 'action' => ['العملية', 'text'], 'doc' => ['القيد (قبل العملية)', 'text'],
            'date' => ['تاريخه', 'date'], 'notes' => ['البيان', 'text'], 'amount' => ['المبلغ قبل العملية', 'money'], 'version' => ['النسخة', 'number'],
        ], $out)]);
    }
}
