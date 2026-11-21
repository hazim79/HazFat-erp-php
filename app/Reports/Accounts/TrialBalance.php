<?php

namespace App\Reports\Accounts;

use App\Reports\Ledger;
use App\Reports\Links;
use App\Reports\Report;

/**
 * ميزان المراجعة: لكل حساب الرصيد السابق، ومجموع المدين والدائن في الفترة، والرصيد النهائي مديناً أو دائناً،
 * مجمّعاً على الشجرة حتى المستوى المختار. المجموع من الحسابات الفرعية فقط فيتوازن دائماً.
 */
class TrialBalance extends Report
{
    public function title(): string
    {
        return 'ميزان المراجعة';
    }

    public function permission(): string
    {
        return 'report.trial_balance';
    }

    public function filters(): array
    {
        return $this->period() + [
            'level' => ['type' => 'select', 'label' => 'حتى المستوى', 'options' => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5], 'all' => 'كل المستويات'],
            'cost_center' => ['type' => 'cost_center', 'label' => 'المشروع'],
            'nonzero' => ['type' => 'check', 'label' => 'الحسابات المتحركة فقط', 'default' => true],
        ];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $cc = $f['cost_center'] ? (int) $f['cost_center'] : null;
        $before = Ledger::sums(null, date('Y-m-d', strtotime($from.' -1 day')), $cc);
        $moves = Ledger::movements($from, $to, $cc);

        $values = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($moves))) as $id) {
            $values[$id] = ['opening' => $before[$id] ?? 0, 'debit' => $moves[$id]['debit'] ?? 0, 'credit' => $moves[$id]['credit'] ?? 0];
        }
        $tree = Ledger::tree();
        $rolled = Ledger::rollUp($tree, $values, ['opening', 'debit', 'credit']);

        $rows = [];
        $t = ['open_d' => 0, 'open_c' => 0, 'debit' => 0, 'credit' => 0, 'close_d' => 0, 'close_c' => 0];
        foreach ($tree as $a) {
            $v = $rolled[$a->id] ?? ['opening' => 0, 'debit' => 0, 'credit' => 0];
            $closing = $v['opening'] + $v['debit'] - $v['credit'];
            $row = ['open_d' => max(0, $v['opening']), 'open_c' => max(0, -$v['opening']), 'debit' => $v['debit'], 'credit' => $v['credit'],
                'close_d' => max(0, $closing), 'close_c' => max(0, -$closing)];
            if (! $a->is_group) {
                foreach ($t as $k => $_) {
                    $t[$k] += $row[$k];
                }
            }
            if (($f['level'] !== '' && $a->level + 1 > (int) $f['level']) || ($f['nonzero'] && ! array_filter($row, fn ($x) => abs($x) > 0.00005))) {
                continue;
            }
            $rows[] = ['account' => $a->id.' '.$a->name, '_level' => $a->level, '_class' => $a->is_group ? 'group' : null,
                '_link' => $a->is_group ? null : Links::report('account_statement', ['account' => $a->id, 'from' => $from, 'to' => $to])]
                + array_map(fn ($x) => abs($x) > 0.00005 ? $x : null, $row);
        }

        return self::result([self::table([
            'account' => ['الحساب', 'text'], 'open_d' => ['سابق مدين', 'money'], 'open_c' => ['سابق دائن', 'money'],
            'debit' => ['حركة مدين', 'money'], 'credit' => ['حركة دائن', 'money'], 'close_d' => ['رصيد مدين', 'money'], 'close_c' => ['رصيد دائن', 'money'],
        ], $rows, ['account' => 'المجموع'] + $t)], [['الفترة', "{$from} — {$to}"],
            ['التوازن', abs($t['close_d'] - $t['close_c']) < 0.01 ? 'متوازن' : 'غير متوازن']]);
    }
}
