<?php

namespace App\Reports\Stores;

use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف فواتير: الفواتير حسب النوع والتاريخ والحساب والمستودع مع الصافي والمدفوع والباقي. */
class InvoicesList extends Report
{
    public function title(): string
    {
        return 'كشف فواتير';
    }

    public function permission(): string
    {
        return 'report.invoices';
    }

    public function filters(): array
    {
        return $this->period() + [
            'kind' => ['type' => 'select', 'label' => 'نوع الفاتورة', 'options' => InvoiceType::KINDS],
            'account' => ['type' => 'account', 'label' => 'الحساب'],
            'store' => ['type' => 'store', 'label' => 'المستودع'],
            'pay_type' => ['type' => 'select', 'label' => 'الدفع', 'options' => [0 => 'نقدي', 1 => 'آجل']],
        ];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $rows = DB::connection(CompanyDatabase::CONNECTION)->table('invoices as i')
            ->leftJoin('accounts as a', 'a.id', '=', 'i.account_id')
            ->leftJoin('stores as s', 's.id', '=', 'i.store_id')
            ->whereBetween('i.date', [$from, $to])
            ->when($f['kind'] !== '', fn ($q) => $q->where('i.kind', (int) $f['kind']))
            ->when($f['account'], fn ($q) => $q->where('i.account_id', (int) $f['account']))
            ->when($f['store'], fn ($q) => $q->where('i.store_id', (int) $f['store']))
            ->when($f['pay_type'] !== '', fn ($q) => $q->where('i.pay_type', (int) $f['pay_type']))
            ->orderBy('i.date')->orderBy('i.kind')->orderBy('i.serial_no')
            ->get(['i.id', 'i.invoice_type_id', 'i.kind', 'i.serial_no', 'i.doc_no', 'i.date', 'i.pay_type', 'i.total', 'i.discount_amount',
                'i.tax_amount', 'i.net', 'i.paid_amount', 'i.rate', 'a.name as account', 's.name as store']);

        $out = [];
        $t = ['total' => 0, 'discount' => 0, 'tax' => 0, 'net' => 0, 'paid' => 0, 'remaining' => 0];
        foreach ($rows as $r) {
            $rate = (float) $r->rate;
            $row = ['total' => (float) $r->total * $rate, 'discount' => (float) $r->discount_amount * $rate, 'tax' => (float) $r->tax_amount * $rate,
                'net' => (float) $r->net * $rate, 'paid' => (float) $r->paid_amount * $rate];
            $row['remaining'] = $row['net'] - $row['paid'];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $out[] = ['doc' => Invoice::kindName((int) $r->kind).' '.$r->serial_no, '_link' => Links::invoice($r->invoice_type_id, $r->id),
                'date' => $r->date, 'doc_no' => $r->doc_no, 'account' => $r->account, 'store' => $r->store,
                'pay' => $r->pay_type ? 'آجل' : 'نقدي'] + array_map(fn ($v) => abs($v) > 0.00005 ? $v : null, $row);
        }

        return self::result([self::table([
            'doc' => ['الفاتورة', 'text'], 'date' => ['التاريخ', 'date'], 'doc_no' => ['رقم الوثيقة', 'text'], 'account' => ['الحساب', 'text'],
            'store' => ['المستودع', 'text'], 'pay' => ['الدفع', 'text'], 'total' => ['المجموع', 'money'], 'discount' => ['الحسم', 'money'],
            'tax' => ['الضريبة', 'money'], 'net' => ['الصافي', 'money'], 'paid' => ['المدفوع', 'money'], 'remaining' => ['الباقي', 'money'],
        ], $out, ['doc' => 'المجموع ('.count($out).' فاتورة)'] + $t)]);
    }
}
