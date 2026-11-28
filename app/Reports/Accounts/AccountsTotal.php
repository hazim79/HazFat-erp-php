<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Reports\Ledger;
use App\Reports\Links;
use App\Reports\Report;

/** كشف إجمالي للحسابات: الرصيد السابق، ومجموع المدين والدائن في الفترة، والرصيد النهائي لكل حساب. */
class AccountsTotal extends Report
{
    public function title(): string
    {
        return 'كشف اجمالي للحسابات';
    }

    public function permission(): string
    {
        return 'report.accounts_total';
    }

    public function filters(): array
    {
        return ['account' => ['type' => 'account', 'label' => 'تحت الحساب']] + $this->period()
            + ['nonzero' => ['type' => 'check', 'label' => 'الحسابات المتحركة فقط', 'default' => true]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $before = Ledger::sums(null, date('Y-m-d', strtotime($from.' -1 day')));
        $moves = Ledger::movements($from, $to);
        $ids = $f['account'] ? Ledger::leafIds((int) $f['account']) : Account::where('is_group', false)->whereNotIn('id', Ledger::hiddenIds() ?: [0])->pluck('id')->all();

        $rows = [];
        $t = ['opening' => 0, 'debit' => 0, 'credit' => 0, 'closing' => 0];
        foreach (Account::whereIn('id', $ids)->orderBy('tree_code')->get(['id', 'name']) as $a) {
            $o = $before[$a->id] ?? 0;
            $d = $moves[$a->id]['debit'] ?? 0;
            $c = $moves[$a->id]['credit'] ?? 0;
            if ($f['nonzero'] && ! $o && ! $d && ! $c) {
                continue;
            }
            $row = ['opening' => $o, 'debit' => $d, 'credit' => $c, 'closing' => $o + $d - $c];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $rows[] = ['account' => $a->id.' '.$a->name, '_link' => Links::report('account_statement', ['account' => $a->id, 'from' => $from, 'to' => $to])] + $row;
        }

        return self::result([self::table([
            'account' => ['الحساب', 'text'], 'opening' => ['الرصيد السابق', 'money'], 'debit' => ['مدين', 'money'],
            'credit' => ['دائن', 'money'], 'closing' => ['الرصيد', 'money'],
        ], $rows, ['account' => 'المجموع'] + $t)]);
    }
}
