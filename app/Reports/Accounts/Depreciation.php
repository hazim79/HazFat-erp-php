<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Reports\Ledger;
use App\Reports\Report;

/** كشف اهتلاكات الأصول: الحسابات التي لها نسبة اهتلاك، بقيمتها والاهتلاك السنوي والمتراكم والقيمة الدفترية. */
class Depreciation extends Report
{
    public function title(): string
    {
        return 'كشف اهتلاكات الأصول';
    }

    public function permission(): string
    {
        return 'report.depreciation';
    }

    public function filters(): array
    {
        return ['to' => ['label' => 'حتى تاريخ'] + $this->period()['to']];
    }

    public function run(array $f): array
    {
        $sums = Ledger::sums(null, $f['to'] ?: null);
        $rows = [];
        $t = ['cost' => 0, 'annual' => 0, 'accumulated' => 0, 'book' => 0];
        foreach (Account::where('depreciation_rate', '>', 0)->whereNotIn('id', \App\Reports\Ledger::hiddenIds() ?: [0])->orderBy('tree_code')->get() as $a) {
            $cost = $sums[$a->id] ?? 0;
            $annual = round($cost * (float) $a->depreciation_rate / 100, 4);
            $accumulated = (float) $a->depreciation_opening + $annual;
            $row = ['cost' => $cost, 'annual' => $annual, 'accumulated' => $accumulated, 'book' => $cost - $accumulated];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $rows[] = ['account' => $a->id.' '.$a->name, 'rate' => (float) $a->depreciation_rate,
                'opening' => (float) $a->depreciation_opening, 'dep_account' => $a->depreciation_account_id] + $row;
        }

        return self::result([self::table([
            'account' => ['الأصل', 'text'], 'cost' => ['القيمة', 'money'], 'rate' => ['النسبة', 'percent'],
            'opening' => ['اهتلاك سابق', 'money'], 'annual' => ['اهتلاك السنة', 'money'], 'accumulated' => ['مجمع الاهتلاك', 'money'],
            'book' => ['القيمة الدفترية', 'money'], 'dep_account' => ['حساب الاهتلاك', 'text'],
        ], $rows, ['account' => 'المجموع'] + $t)]);
    }
}
