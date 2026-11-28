<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Reports\Ledger;
use App\Reports\Report;
use App\Support\Format;
use InvalidArgumentException;

/** كشف الحساب: الرصيد السابق، ثم الحركات بالرصيد المتراكم، والانتقال إلى كل مستند. */
class AccountStatement extends Report
{
    public function title(): string
    {
        return 'كشف الحساب';
    }

    public function permission(): string
    {
        return 'report.account_statement';
    }

    public function filters(): array
    {
        return ['account' => ['type' => 'account', 'label' => 'الحساب']] + $this->period()
            + ['cost_center' => ['type' => 'cost_center', 'label' => 'المشروع']];
    }

    public function run(array $f): array
    {
        if (! $f['account']) {
            throw new InvalidArgumentException('اختر الحساب.');
        }
        [$from, $to] = self::dates($f);
        $account = Account::findOrFail((int) $f['account']);
        $ids = Ledger::leafIds($account->id);

        $base = fn () => Ledger::lines()->whereIn('l.account_id', $ids)
            ->when($f['cost_center'] ?? null, fn ($q, $cc) => $q->where('l.cost_center_id', (int) $cc));
        $opening = (float) $base()->where('j.date', '<', $from)->sum('l.amount_local');

        $rows = [['date' => null, 'doc' => 'الرصيد السابق', 'debit' => max(0, $opening), 'credit' => max(0, -$opening),
            'balance' => $opening, '_class' => 'muted']];
        $balance = $opening;
        $debit = $credit = 0.0;
        $lines = $base()->whereBetween('j.date', [$from, $to])
            ->leftJoin('accounts as ca', 'ca.id', '=', 'l.contra_account_id')
            ->orderBy('j.date')->orderBy('j.id')->orderBy('l.line_no')
            ->get(['l.amount_local', 'l.notes', 'l.account_id', 'j.id as journal_id', 'j.kind', 'j.serial_no', 'j.date', 'j.doc_no',
                'j.source_id', 'inv.invoice_type_id as inv_type', 'inv.kind as inv_kind', 'inv.serial_no as inv_serial', 'ca.name as contra']);
        foreach ($lines as $l) {
            $amount = (float) $l->amount_local;
            $balance += $amount;
            $debit += max(0, $amount);
            $credit += max(0, -$amount);
            $rows[] = [
                'doc' => Ledger::docName($l), '_link' => Ledger::link($l), 'date' => $l->date, 'doc_no' => $l->doc_no,
                'account' => $account->is_group ? $l->account_id : null, 'notes' => $l->notes, 'contra' => $l->contra,
                'debit' => $amount > 0 ? $amount : null, 'credit' => $amount < 0 ? -$amount : null, 'balance' => $balance,
            ];
        }

        $columns = ['doc' => ['المستند', 'text'], 'date' => ['التاريخ', 'date'], 'doc_no' => ['رقم الوثيقة', 'text']];
        if ($account->is_group) {
            $columns['account'] = ['الحساب', 'text'];
        }
        $columns += ['notes' => ['البيان', 'text'], 'contra' => ['الحساب المقابل', 'text'], 'debit' => ['مدين', 'money'],
            'credit' => ['دائن', 'money'], 'balance' => ['الرصيد', 'money']];

        return self::result([self::table($columns, $rows,
            ['doc' => 'المجموع', 'debit' => $debit + max(0, $opening), 'credit' => $credit + max(0, -$opening), 'balance' => $balance])], [
            ['الحساب', $account->id.' '.$account->name],
            ['الفترة', "{$from} — {$to}"],
            ['الرصيد السابق', Format::money($opening)],
            ['الرصيد النهائي', Format::money(abs($balance)).($balance >= 0 ? ' مدين' : ' دائن')],
        ]);
    }
}
