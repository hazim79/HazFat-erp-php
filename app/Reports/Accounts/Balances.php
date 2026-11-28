<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Reports\Ledger;
use App\Reports\Links;
use App\Reports\Report;

/** كشف أرصدة الحسابات حتى تاريخ: الحسابات الفرعية تحت حساب رئيسي بأرصدتها المدينة والدائنة. */
class Balances extends Report
{
    public function title(): string
    {
        return 'كشف أرصدة الحسابات';
    }

    public function permission(): string
    {
        return 'report.balances';
    }

    public function filters(): array
    {
        return [
            'account' => ['type' => 'account', 'label' => 'تحت الحساب'],
            'to' => ['label' => 'حتى تاريخ'] + $this->period()['to'],
            'nonzero' => ['type' => 'check', 'label' => 'الحسابات ذات الرصيد فقط', 'default' => true],
        ];
    }

    public function run(array $f): array
    {
        $to = $f['to'] ?: '9999-12-31';
        $sums = Ledger::sums(null, $to);
        $ids = $f['account'] ? Ledger::leafIds((int) $f['account']) : Account::where('is_group', false)->whereNotIn('id', Ledger::hiddenIds() ?: [0])->pluck('id')->all();
        $accounts = Account::whereIn('id', $ids)->orderBy('tree_code')->get(['id', 'name', 'phone', 'credit_limit']);

        $rows = [];
        $debit = $credit = 0.0;
        foreach ($accounts as $a) {
            $b = round($sums[$a->id] ?? 0, 4);
            if ($f['nonzero'] && $b == 0.0) {
                continue;
            }
            $debit += max(0, $b);
            $credit += max(0, -$b);
            $rows[] = ['account' => $a->id.' '.$a->name, '_link' => Links::report('account_statement', ['account' => $a->id, 'to' => $to]),
                'phone' => $a->phone, 'debit' => $b > 0 ? $b : null, 'credit' => $b < 0 ? -$b : null,
                'limit' => (float) $a->credit_limit ?: null];
        }

        return self::result([self::table([
            'account' => ['الحساب', 'text'], 'phone' => ['الهاتف', 'text'], 'debit' => ['رصيد مدين', 'money'],
            'credit' => ['رصيد دائن', 'money'], 'limit' => ['حد الإئتمان', 'money'],
        ], $rows, ['account' => 'المجموع ('.count($rows).' حساب)', 'debit' => $debit, 'credit' => $credit])],
            [['الصافي', \App\Support\Format::money(abs($debit - $credit)).($debit >= $credit ? ' مدين' : ' دائن')]]);
    }
}
