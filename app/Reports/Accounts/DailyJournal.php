<?php

namespace App\Reports\Accounts;

use App\Models\Company\Journal;
use App\Reports\Ledger;
use App\Reports\Report;

/** كشف الحركة اليومية: كل أسطر القيود في الفترة. */
class DailyJournal extends Report
{
    public function title(): string
    {
        return 'كشف الحركة اليومية';
    }

    public function permission(): string
    {
        return 'report.daily';
    }

    public function filters(): array
    {
        return $this->period() + ['kind' => ['type' => 'select', 'label' => 'نوع القيد', 'options' => Journal::KINDS + [20 => 'قيود الفواتير']]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $q = Ledger::lines()->join('accounts as a', 'a.id', '=', 'l.account_id')->whereBetween('j.date', [$from, $to]);
        if ($f['kind'] !== '' && $f['kind'] !== null) {
            (int) $f['kind'] === 20 ? $q->where('j.kind', '>=', 20) : $q->where('j.kind', (int) $f['kind']);
        }
        $lines = $q->orderBy('j.date')->orderBy('j.id')->orderBy('l.line_no')
            ->get(['l.amount_local', 'l.notes', 'l.account_id', 'a.name as account', 'j.id as journal_id', 'j.kind', 'j.serial_no',
                'j.date', 'j.source_id', 'inv.invoice_type_id as inv_type', 'inv.kind as inv_kind', 'inv.serial_no as inv_serial']);

        $rows = [];
        $debit = $credit = 0.0;
        $last = null;
        foreach ($lines as $l) {
            $amount = (float) $l->amount_local;
            $debit += max(0, $amount);
            $credit += max(0, -$amount);
            $first = $last !== $l->journal_id;
            $last = $l->journal_id;
            $rows[] = ['doc' => $first ? Ledger::docName($l) : '', '_link' => $first ? Ledger::link($l) : null, 'date' => $first ? $l->date : null,
                'account' => $l->account_id.' '.$l->account, 'notes' => $l->notes,
                'debit' => $amount > 0 ? $amount : null, 'credit' => $amount < 0 ? -$amount : null];
        }

        return self::result([self::table([
            'doc' => ['المستند', 'text'], 'date' => ['التاريخ', 'date'], 'account' => ['الحساب', 'text'], 'notes' => ['البيان', 'text'],
            'debit' => ['مدين', 'money'], 'credit' => ['دائن', 'money'],
        ], $rows, ['doc' => 'المجموع', 'debit' => $debit, 'credit' => $credit])]);
    }
}
