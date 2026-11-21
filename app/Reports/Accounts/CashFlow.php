<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Models\Company\Setting;
use App\Reports\Ledger;
use App\Reports\Report;
use App\Support\Format;

/** جدول التدفقات النقدية: حركة حسابات الأموال الجاهزة (الصناديق والمصارف) مجمّعة حسب الحساب المقابل. */
class CashFlow extends Report
{
    public function title(): string
    {
        return 'جدول التدفقات النقدية';
    }

    public function permission(): string
    {
        return 'report.cash_flow';
    }

    public function filters(): array
    {
        return ['account' => ['type' => 'account', 'label' => 'حساب الأموال', 'default' => Setting::get('funds_account_id', 18)]] + $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $cash = Ledger::leafIds((int) ($f['account'] ?: Setting::get('funds_account_id', 18)));
        $opening = (float) Ledger::lines()->whereIn('l.account_id', $cash)->where('j.date', '<', $from)->sum('l.amount_local');

        $moves = Ledger::lines()->whereIn('l.account_id', $cash)->whereBetween('j.date', [$from, $to])
            ->where(fn ($q) => $q->whereNull('l.contra_account_id')->orWhereNotIn('l.contra_account_id', $cash))
            ->leftJoin('accounts as c', 'c.id', '=', 'l.contra_account_id')
            ->groupBy('l.contra_account_id', 'c.name')
            ->selectRaw('l.contra_account_id, c.name, SUM(GREATEST(l.amount_local, 0)) AS inflow, SUM(GREATEST(-l.amount_local, 0)) AS outflow')
            ->orderBy('l.contra_account_id')->get();

        $in = $out = [];
        $tin = $tout = 0.0;
        foreach ($moves as $m) {
            $label = $m->contra_account_id ? $m->contra_account_id.' '.$m->name : 'قيود مركبة ومتعددة الأطراف';
            if ((float) $m->inflow > 0) {
                $in[] = ['account' => $label, 'amount' => (float) $m->inflow];
                $tin += (float) $m->inflow;
            }
            if ((float) $m->outflow > 0) {
                $out[] = ['account' => $label, 'amount' => (float) $m->outflow];
                $tout += (float) $m->outflow;
            }
        }
        $cols = ['account' => ['الحساب المقابل', 'text'], 'amount' => ['المبلغ', 'money']];

        return self::result([
            self::table($cols, $in, ['account' => 'مجموع التدفقات الداخلة', 'amount' => $tin], 'التدفقات الداخلة'),
            self::table($cols, $out, ['account' => 'مجموع التدفقات الخارجة', 'amount' => $tout], 'التدفقات الخارجة'),
        ], [
            ['رصيد أول الفترة', Format::money($opening)], ['صافي التدفق', Format::money($tin - $tout)],
            ['رصيد آخر الفترة', Format::money($opening + $tin - $tout)], ['عدد الصناديق والمصارف', (string) count($cash)],
        ]);
    }
}
