<?php

namespace App\Reports\Pos;

use App\Models\Company\PosTerminal;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** التحصيل حسب وسيلة الدفع (المردود بالسالب)، لكل وسيلة وعدد الفواتير. */
class Payments extends Report
{
    public function title(): string
    {
        return 'التحصيل حسب وسيلة الدفع';
    }

    public function permission(): string
    {
        return 'pos.reports';
    }

    public function filters(): array
    {
        return $this->period() + ['terminal' => ['type' => 'select', 'label' => 'نقطة البيع', 'options' => PosTerminal::orderBy('id')->pluck('name', 'id')->all()]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('invoice_payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->leftJoin('pos_shifts as s', 's.id', '=', 'i.pos_shift_id')
            ->whereBetween('i.date', [$from, $to])
            ->when($f['terminal'] !== '', fn ($q) => $q->where('s.terminal_id', (int) $f['terminal']))
            ->groupBy('p.payment_method_id', 'm.name')
            ->selectRaw('p.payment_method_id, m.name, COUNT(DISTINCT i.id) AS n, SUM(IF(i.kind = 2, -1, 1) * p.amount * i.rate) AS total')
            ->orderBy('p.payment_method_id')->get();
        $grand = (float) $data->sum('total');
        $rows = $data->map(fn ($r) => ['method' => $r->name, 'n' => (int) $r->n, 'total' => (float) $r->total,
            'share' => $grand != 0.0 ? (float) $r->total / $grand * 100 : null])->all();

        return self::result([self::table(['method' => ['وسيلة الدفع', 'text'], 'n' => ['عدد الفواتير', 'number'], 'total' => ['المبلغ', 'money'],
            'share' => ['النسبة', 'percent']], $rows, ['method' => 'المجموع', 'total' => $grand])]);
    }
}
