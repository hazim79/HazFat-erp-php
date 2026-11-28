<?php

namespace App\Reports\Accounts;

use App\Models\Company\Journal;
use App\Reports\Links;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** كشف إيصالات القبض والدفع (والأوامر). */
class Receipts extends Report
{
    private const KINDS = [5, 6, 7, 8, 9];

    public function title(): string
    {
        return 'كشف إيصالات القبض والدفع';
    }

    public function permission(): string
    {
        return 'report.receipts';
    }

    public function filters(): array
    {
        return $this->period() + [
            'kind' => ['type' => 'select', 'label' => 'النوع', 'options' => array_intersect_key(Journal::KINDS, array_flip(self::KINDS))],
            'account' => ['type' => 'account', 'label' => 'الحساب'],
        ];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $rows = DB::connection(CompanyDatabase::CONNECTION)->table('journals as j')
            ->leftJoin('accounts as a', 'a.id', '=', 'j.account_id')
            ->leftJoin('accounts as c', 'c.id', '=', 'j.cash_account_id')
            ->whereIn('j.kind', $f['kind'] !== '' ? [(int) $f['kind']] : self::KINDS)
            ->whereBetween('j.date', [$from, $to])
            ->where(fn ($w) => $w->whereNull('j.account_id')->orWhereNotIn('j.account_id', \App\Reports\Ledger::hiddenIds() ?: [0]))
            ->when($f['account'] ?? null, fn ($q, $a) => $q->where(fn ($w) => $w->where('j.account_id', $a)->orWhere('j.cash_account_id', $a)))
            ->orderBy('j.date')->orderBy('j.kind')->orderBy('j.serial_no')
            ->get(['j.id', 'j.kind', 'j.serial_no', 'j.date', 'j.amount', 'j.rate', 'j.person_name', 'j.notes', 'a.name as account', 'c.name as cash']);

        $receipts = $payments = 0.0;
        $out = [];
        foreach ($rows as $r) {
            $local = (float) $r->amount * (float) $r->rate;
            $in = in_array((int) $r->kind, [5, 7], true);
            $in ? $receipts += $local : $payments += $local;
            $out[] = ['doc' => Journal::kindName((int) $r->kind).' '.$r->serial_no, '_link' => Links::journal((int) $r->kind, $r->id),
                'date' => $r->date, 'account' => $r->account, 'cash' => $r->cash, 'person' => $r->person_name, 'notes' => $r->notes,
                'in' => $in ? $local : null, 'out' => $in ? null : $local];
        }

        return self::result([self::table([
            'doc' => ['المستند', 'text'], 'date' => ['التاريخ', 'date'], 'account' => ['الحساب', 'text'], 'cash' => ['الصندوق', 'text'],
            'person' => ['الدافع / المستلم', 'text'], 'notes' => ['البيان', 'text'], 'in' => ['مقبوض', 'money'], 'out' => ['مدفوع', 'money'],
        ], $out, ['doc' => 'المجموع', 'in' => $receipts, 'out' => $payments])], [['صافي المقبوض', \App\Support\Format::money($receipts - $payments)]]);
    }
}
