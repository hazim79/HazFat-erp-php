<?php

namespace App\Reports\Audit;

use App\Models\Company\Invoice;
use App\Models\User;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف الفواتير المحذوفة أو المعدلة: النسخ السابقة من جدول التدقيق invoices_bak. */
class DeletedInvoices extends Report
{
    public function title(): string
    {
        return 'كشف الفواتير المحذوفة أو المعدلة';
    }

    public function permission(): string
    {
        return 'report.deleted_invoices';
    }

    public function filters(): array
    {
        return $this->period() + ['action' => ['type' => 'select', 'label' => 'العملية', 'options' => [1 => 'تعديل', 2 => 'حذف']]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $rows = DB::connection(CompanyDatabase::CONNECTION)->table('invoices_bak as b')
            ->leftJoin('accounts as a', 'a.id', '=', 'b.account_id')
            ->leftJoin('invoices as cur', 'cur.id', '=', 'b.id')
            ->whereBetween(DB::raw('DATE(b.bak_date)'), [$from, $to])
            ->when($f['action'] !== '', fn ($q) => $q->where('b.bak_kind', (int) $f['action']))
            ->orderByDesc('b.bak_date')
            ->get(['b.*', 'a.name as account', 'cur.id as current_id']);
        $users = User::whereIn('id', $rows->pluck('bak_user_id')->filter()->unique())->pluck('name', 'id');

        $out = [];
        foreach ($rows as $r) {
            $out[] = ['when' => $r->bak_date, 'user' => $users[$r->bak_user_id] ?? '', 'action' => (int) $r->bak_kind === 2 ? 'حذف' : 'تعديل',
                'doc' => Invoice::kindName((int) $r->kind).' '.$r->serial_no,
                '_link' => $r->current_id ? Links::invoice((int) $r->invoice_type_id, (int) $r->id) : null,
                'date' => $r->date, 'account' => $r->account, 'net' => (float) $r->net * (float) $r->rate, 'version' => $r->bak_version];
        }

        return self::result([self::table([
            'when' => ['وقت العملية', 'text'], 'user' => ['المستخدم', 'text'], 'action' => ['العملية', 'text'], 'doc' => ['الفاتورة (قبل العملية)', 'text'],
            'date' => ['تاريخها', 'date'], 'account' => ['الحساب', 'text'], 'net' => ['الصافي قبل العملية', 'money'], 'version' => ['النسخة', 'number'],
        ], $out)]);
    }
}
