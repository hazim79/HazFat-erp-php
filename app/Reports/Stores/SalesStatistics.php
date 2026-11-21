<?php

namespace App\Reports\Stores;

/** كشف إحصائي للمبيعات والمشتريات: مجمّع حسب المادة أو الصنف أو الحساب أو الشهر، بالكمية والقيمة والكلفة والربح. */
class SalesStatistics extends SalesBase
{
    private const GROUPS = ['item' => 'المادة', 'category' => 'الصنف', 'account' => 'الحساب', 'month' => 'الشهر', 'store' => 'المستودع'];

    public function title(): string
    {
        return 'كشف احصائي للمبيعات والمشتريات';
    }

    public function permission(): string
    {
        return 'report.statistics';
    }

    public function filters(): array
    {
        return $this->sideFilter() + ['group' => ['type' => 'select', 'label' => 'التجميع حسب', 'options' => self::GROUPS, 'default' => 'item', 'required' => true]]
            + $this->period() + ['account' => ['type' => 'account', 'label' => 'الحساب'], 'category' => ['type' => 'category', 'label' => 'الصنف']];
    }

    public function run(array $f): array
    {
        $sales = ($f['side'] ?? 'sales') === 'sales';
        [$key, $label] = match ($f['group'] ?? 'item') {
            'category' => ['it.category_id', 'c.name'],
            'account' => ['i.account_id', 'a.name'],
            'month' => ["DATE_FORMAT(i.date, '%Y-%m')", "DATE_FORMAT(i.date, '%Y-%m')"],
            'store' => ['i.store_id', 'i.store_id'],
            default => ['l.item_id', 'it.name'],
        };
        $sign = self::SIGN;
        $data = $this->lines($f)
            ->selectRaw("{$key} AS gkey, MAX({$label}) AS glabel, COUNT(DISTINCT i.id) AS invoices, SUM({$sign} * l.qty_base) AS qty,
                SUM({$sign} * l.net_value_local) AS value, SUM({$sign} * l.qty_base * l.cost_price) AS cost")
            ->groupByRaw($key)->orderByRaw('value DESC')->get();

        $rows = [];
        $t = ['invoices' => 0, 'qty' => 0, 'value' => 0, 'cost' => 0, 'profit' => 0];
        $grand = (float) $data->sum('value');
        foreach ($data as $r) {
            $row = ['invoices' => (int) $r->invoices, 'qty' => (float) $r->qty, 'value' => (float) $r->value, 'cost' => (float) $r->cost];
            $row['profit'] = $row['value'] - $row['cost'];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $name = ($f['group'] ?? 'item') === 'month' ? $r->glabel : trim(($r->gkey ?? '').' '.($r->glabel ?? ''));
            $rows[] = ['name' => $name ?: 'غير محدد'] + $row + ['share' => $grand != 0.0 ? $row['value'] / $grand * 100 : null];
        }
        $columns = ['name' => [self::GROUPS[$f['group'] ?? 'item'], 'text'], 'invoices' => ['عدد الفواتير', 'number'], 'qty' => ['الكمية', 'qty'],
            'value' => ['القيمة الصافية', 'money'], 'cost' => ['الكلفة', 'money']];
        if ($sales) {
            $columns['profit'] = ['الربح', 'money'];
        }
        $columns['share'] = ['النسبة من المجموع', 'percent'];

        return self::result([self::table($columns, $rows, ['name' => 'المجموع'] + $t)]);
    }
}
