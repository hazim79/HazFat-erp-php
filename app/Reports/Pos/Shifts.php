<?php

namespace App\Reports\Pos;

use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Models\User;
use App\Reports\Report;
use App\Support\Pos\PosService;

/** كشف الورديات: لكل وردية المبيعات والنقد المتوقع والمعدود والفرق، مع رابط تقريرها. */
class Shifts extends Report
{
    public function title(): string
    {
        return 'كشف الورديات';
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
        $shifts = PosShift::whereBetween(\DB::raw('DATE(opened_at)'), [$from, $to])
            ->when($f['terminal'] !== '', fn ($q) => $q->where('terminal_id', (int) $f['terminal']))->orderBy('id')->get();
        $users = User::whereIn('id', $shifts->pluck('user_id'))->pluck('name', 'id');
        $terminals = PosTerminal::pluck('name', 'id');

        $rows = [];
        $t = ['sales' => 0, 'returns' => 0, 'difference' => 0];
        foreach ($shifts as $s) {
            $sum = PosService::summary($s);
            $t['sales'] += $sum['sales'];
            $t['returns'] += $sum['returns'];
            $t['difference'] += (float) $s->difference;
            $rows[] = ['id' => $s->id, '_link' => route('print.shift', ['id' => $s->id]), 'terminal' => $terminals[$s->terminal_id] ?? '',
                'user' => $users[$s->user_id] ?? '', 'opened' => $s->opened_at->format('Y-m-d H:i'), 'closed' => $s->closed_at?->format('Y-m-d H:i') ?? 'مفتوحة',
                'sales' => $sum['sales'], 'returns' => $sum['returns'], 'expected' => $sum['expected_cash'],
                'counted' => $s->closed_at ? (float) $s->counted_cash : null, 'difference' => $s->closed_at ? (float) $s->difference : null];
        }

        return self::result([self::table([
            'id' => ['الوردية', 'text'], 'terminal' => ['نقطة البيع', 'text'], 'user' => ['الكاشير', 'text'], 'opened' => ['الفتح', 'text'],
            'closed' => ['الإغلاق', 'text'], 'sales' => ['المبيعات', 'money'], 'returns' => ['المردودات', 'money'],
            'expected' => ['النقد المتوقع', 'money'], 'counted' => ['المعدود', 'money'], 'difference' => ['الفرق', 'money'],
        ], $rows, ['id' => 'المجموع'] + $t)]);
    }
}
