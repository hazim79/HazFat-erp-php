<?php

namespace App\Reports\Stores;

use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** أساس التحليلي والإحصائي: أسطر البيع (ومردودها بالسالب) أو الشراء، بالقيمة الصافية والكلفة والربح. */
abstract class SalesBase extends Report
{
    protected function sideFilter(): array
    {
        return ['side' => ['type' => 'select', 'label' => 'الحركة', 'options' => ['sales' => 'المبيعات', 'purchases' => 'المشتريات'], 'default' => 'sales', 'required' => true]];
    }

    /** الأسطر الظاهرة (بلا أسطر مكوّنات المواد المجمّعة)، مع إشارة المردود. */
    protected function lines(array $f): Builder
    {
        [$from, $to] = self::dates($f);
        $kinds = ($f['side'] ?? 'sales') === 'purchases' ? [1, 3] : [0, 2];

        return DB::connection(CompanyDatabase::CONNECTION)->table('invoice_lines as l')
            ->join('invoices as i', 'i.id', '=', 'l.invoice_id')
            ->join('items as it', 'it.id', '=', 'l.item_id')
            ->leftJoin('item_categories as c', 'c.id', '=', 'it.category_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'i.account_id')
            ->whereNull('l.parent_line_id')
            ->whereIn('i.kind', $kinds)
            ->whereBetween('i.date', [$from, $to])
            ->when($f['account'] ?? null, fn ($q, $v) => $q->where('i.account_id', (int) $v))
            ->when($f['item'] ?? null, fn ($q, $v) => $q->where('l.item_id', (int) $v))
            ->when($f['store'] ?? null, fn ($q, $v) => $q->where('i.store_id', (int) $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('it.category_id', (int) $v));
    }

    /** إشارة: البيع والشراء موجب، والمردود سالب. */
    protected const SIGN = 'IF(i.kind IN (2, 3), -1, 1)';
}
