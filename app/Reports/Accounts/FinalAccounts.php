<?php

namespace App\Reports\Accounts;

use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\Setting;
use App\Reports\Inventory;
use App\Reports\Ledger;
use App\Reports\Report;
use App\Support\Format;

/**
 * الحسابات الختامية بالجرد الدوري (حسب الحساب الختامي لكل حساب):
 * حساب التشغيل ← حساب المتاجرة (بضاعة أول المدة + المشتريات − المبيعات − بضاعة آخر المدة) ← الأرباح والخسائر ← الميزانية.
 * بضاعة أول المدة = رصيد حساب المواد الافتتاحي (أو قيمة مستند أول المدة)، وبضاعة آخر المدة = الكميات × الوسطي في التاريخ.
 */
class FinalAccounts extends Report
{
    public function title(): string
    {
        return 'الحسابات الختامية والقوائم المالية';
    }

    public function permission(): string
    {
        return 'report.final_accounts';
    }

    public function filters(): array
    {
        return ['to' => ['label' => 'حتى تاريخ'] + $this->period()['to']];
    }

    /**
     * صافي الربح (أو الخسارة بالسالب) لفترة بالجرد الدوري: الإيرادات − المصروفات + بضاعة آخر المدة − بضاعة أول المدة.
     * تُحسب من حسابات التشغيل والمتاجرة والأرباح والخسائر فقط.
     */
    public static function netProfit(?string $from, string $to): float
    {
        $sums = Ledger::sums($from, $to);
        $pl = Account::where('is_group', false)->whereIn('final_account', [0, 1, 2])->pluck('id');
        $total = 0.0;
        foreach ($pl as $id) {
            $total += $sums[$id] ?? 0;
        }
        $yearStart = app()->bound(\App\Support\CurrentCompany::class) ? app(\App\Support\CurrentCompany::class)->year->start_date->toDateString() : null;
        if (! $from || ($yearStart && $from <= $yearStart)) {
            $itemsAccount = (int) Setting::get('items_account_id', 0);
            $opening = $itemsAccount ? (float) Ledger::lines()->where('l.account_id', $itemsAccount)->where('j.kind', 10)->sum('l.amount_local') : 0.0;
            $opening = $opening ?: (float) Inventory::lines()->where('i.kind', Invoice::OPENING)->where('i.date', '<=', $to)->sum('l.net_value_local');
        } else {
            $opening = Inventory::value(date('Y-m-d', strtotime($from.' -1 day')));
        }

        return round(-$total - $opening + Inventory::value($to), 4);
    }

    public function run(array $f): array
    {
        $to = $f['to'] ?: '9999-12-31';
        $sums = Ledger::sums(null, $to);
        $accounts = Account::where('is_group', false)->orderBy('tree_code')->get(['id', 'name', 'final_account', 'parent_id', 'tree_code']);
        $itemsAccount = (int) Setting::get('items_account_id', 0);

        // بضاعة أول وآخر المدة
        $openingFromAccount = $itemsAccount ? (float) Ledger::lines()->where('l.account_id', $itemsAccount)->where('j.kind', 10)->sum('l.amount_local') : 0.0;
        $openingStock = $openingFromAccount ?: (float) Inventory::lines()->where('i.kind', Invoice::OPENING)->where('i.date', '<=', $to)->sum('l.net_value_local');
        $closingStock = Inventory::value($to);

        $section = function (int $final) use ($accounts, $sums, $itemsAccount, $openingFromAccount) {
            $rows = [];
            $total = 0.0;
            foreach ($accounts->where('final_account', $final) as $a) {
                if ($final === 3 && $a->id === $itemsAccount && $openingFromAccount) {
                    continue;   // يحل محله المخزون آخر المدة
                }
                $b = round($sums[$a->id] ?? 0, 4);
                if ($b == 0.0) {
                    continue;
                }
                $total += $b;
                $rows[] = ['account' => $a->id.' '.$a->name, 'debit' => $b > 0 ? $b : null, 'credit' => $b < 0 ? -$b : null];
            }

            return [$rows, $total];
        };
        $cols = ['account' => ['البيان', 'text'], 'debit' => ['مدين', 'money'], 'credit' => ['دائن', 'money']];
        $side = fn (string $label, float $v, ?string $class = null) => ['account' => $label, 'debit' => $v > 0 ? $v : null, 'credit' => $v < 0 ? -$v : null, '_class' => $class];

        // حساب التشغيل
        [$opRows, $opTotal] = $section(0);
        $opRows[] = $side('نتيجة التشغيل (تُنقل إلى المتاجرة)', -$opTotal, 'total');

        // حساب المتاجرة
        [$trRows, $trTotal] = $section(1);
        array_unshift($trRows, $side('بضاعة أول المدة', $openingStock));
        if ($opTotal != 0.0) {
            $trRows[] = $side('نتيجة حساب التشغيل', $opTotal);
        }
        $trRows[] = $side('بضاعة آخر المدة', -$closingStock);
        $gross = -($trTotal + $opTotal + $openingStock - $closingStock);
        $trRows[] = $side($gross >= 0 ? 'مجمل الربح' : 'مجمل الخسارة', $gross, 'total');

        // الأرباح والخسائر
        [$plRows, $plTotal] = $section(2);
        array_unshift($plRows, $side($gross >= 0 ? 'مجمل الربح' : 'مجمل الخسارة', -$gross));
        $net = $gross - $plTotal;
        $plRows[] = $side($net >= 0 ? 'صافي الربح' : 'صافي الخسارة', $net, 'total');

        // الميزانية
        [$bsRows, $bsTotal] = $section(3);
        [$otherRows, $otherTotal] = $section(4);
        $bsRows = array_merge($bsRows, $otherRows);
        $bsRows[] = $side('المخزون (بضاعة آخر المدة)', $closingStock);
        $bsRows[] = $side($net >= 0 ? 'صافي الربح' : 'صافي الخسارة', -$net);
        $assets = array_sum(array_map(fn ($r) => (float) ($r['debit'] ?? 0), $bsRows));
        $liabilities = array_sum(array_map(fn ($r) => (float) ($r['credit'] ?? 0), $bsRows));

        return self::result([
            self::table($cols, $opRows, null, 'حساب التشغيل'),
            self::table($cols, $trRows, null, 'حساب المتاجرة'),
            self::table($cols, $plRows, null, 'حساب الأرباح والخسائر'),
            self::table($cols, $bsRows, ['account' => 'المجموع', 'debit' => $assets, 'credit' => $liabilities], 'الميزانية العمومية'),
        ], [
            ['بضاعة أول المدة', Format::money($openingStock)], ['بضاعة آخر المدة', Format::money($closingStock)],
            ['مجمل الربح', Format::money($gross)], ['صافي الربح', Format::money($net)],
            ['توازن الميزانية', abs($assets - $liabilities) < 0.01 ? 'متوازنة' : 'الفرق '.Format::money($assets - $liabilities)],
        ]);
    }
}
