<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Reports\Ledger;
use App\Reports\Report;

/** دليل الحسابات: الشجرة بمستوياتها وحساباتها الختامية وأرصدتها. */
class AccountsTree extends Report
{
    public function title(): string
    {
        return 'دليل الحسابات';
    }

    public function permission(): string
    {
        return 'report.accounts_tree';
    }

    public function filters(): array
    {
        return ['level' => ['type' => 'select', 'label' => 'حتى المستوى', 'options' => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5], 'all' => 'كل المستويات']];
    }

    public function run(array $f): array
    {
        $tree = Ledger::tree();
        $totals = \App\Support\Accounting\Ledger::treeBalances();
        $rows = [];
        foreach ($tree as $a) {
            if ($f['level'] !== '' && $a->level + 1 > (int) $f['level']) {
                continue;
            }
            $rows[] = ['account' => $a->id.' '.$a->name, '_level' => $a->level, '_class' => $a->is_group ? 'group' : null,
                'kind' => $a->is_group ? 'رئيسي' : 'فرعي', 'final' => Account::FINAL_ACCOUNTS[$a->final_account] ?? '',
                'balance' => $totals[$a->id] ?? 0];
        }

        return self::result([self::table([
            'account' => ['الحساب', 'text'], 'kind' => ['النوع', 'text'], 'final' => ['الحساب الختامي', 'text'], 'balance' => ['الرصيد', 'money'],
        ], $rows)], [['عدد الحسابات', (string) count($rows)]]);
    }
}
