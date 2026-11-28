<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف الفواتير المستحقة: الفواتير الآجلة غير المسددة بكامل صافيها، مع أيام التأخير. */
class DueInvoices extends Report
{
    public function title(): string
    {
        return 'كشف الفواتير المستحقة';
    }

    public function permission(): string
    {
        return 'report.due_invoices';
    }

    public function filters(): array
    {
        return [
            'side' => ['type' => 'select', 'label' => 'النوع', 'options' => [0 => 'فواتير البيع', 1 => 'فواتير الشراء'], 'default' => 0, 'required' => true],
            'to' => ['label' => 'مستحقة حتى'] + $this->period()['to'],
            'account' => ['type' => 'account', 'label' => 'الحساب'],
        ];
    }

    public function run(array $f): array
    {
        $to = $f['to'] ?: date('Y-m-d');
        $rows = DB::connection(CompanyDatabase::CONNECTION)->table('invoices as i')
            ->leftJoin('accounts as a', 'a.id', '=', 'i.account_id')
            ->where('i.kind', (int) $f['side'])->where('i.pay_type', 1)
            ->whereRaw('i.net - i.paid_amount > 0.00005')
            ->whereRaw('COALESCE(i.due_date, i.date) <= ?', [$to])
            ->when($f['account'], fn ($q) => $q->where('i.account_id', (int) $f['account']))
            ->orderByRaw('COALESCE(i.due_date, i.date)')
            ->get(['i.id', 'i.invoice_type_id', 'i.kind', 'i.serial_no', 'i.date', 'i.due_date', 'i.net', 'i.paid_amount', 'i.rate', 'a.name as account']);

        $out = [];
        $t = 0.0;
        foreach ($rows as $r) {
            $due = $r->due_date ?? $r->date;
            $remaining = ((float) $r->net - (float) $r->paid_amount) * (float) $r->rate;
            $t += $remaining;
            $out[] = ['doc' => Invoice::kindName((int) $r->kind).' '.$r->serial_no, '_link' => Links::invoice($r->invoice_type_id, $r->id),
                'date' => $r->date, 'due' => $due, 'account' => $r->account, 'net' => (float) $r->net * (float) $r->rate,
                'remaining' => $remaining, 'days' => max(0, (int) ((strtotime($to) - strtotime($due)) / 86400))];
        }

        return self::result([self::table([
            'doc' => ['الفاتورة', 'text'], 'date' => ['التاريخ', 'date'], 'due' => ['الاستحقاق', 'date'], 'account' => ['الحساب', 'text'],
            'net' => ['الصافي', 'money'], 'remaining' => ['الباقي', 'money'], 'days' => ['أيام التأخير', 'number'],
        ], $out, ['doc' => 'المجموع ('.count($out).')', 'remaining' => $t])]);
    }
}
