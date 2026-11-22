<?php

namespace App\Reports\Pos;

use App\Models\Company\LoyaltyCard;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use App\Support\Pos\PosService;
use Illuminate\Support\Facades\DB;

/** كشف بطاقات الولاء: النقاط المكتسبة والمستبدلة في الفترة والرصيد وقيمته. */
class Loyalty extends Report
{
    public function title(): string
    {
        return 'كشف بطاقات الولاء';
    }

    public function permission(): string
    {
        return 'pos.reports';
    }

    public function filters(): array
    {
        return $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $moves = DB::connection(CompanyDatabase::CONNECTION)->table('loyalty_transactions')->whereBetween('date', [$from, $to])
            ->groupBy('card_id')->selectRaw('card_id, SUM(GREATEST(points, 0)) AS earned, SUM(GREATEST(-points, 0)) AS used, SUM(IF(points > 0, amount, 0)) AS purchases')
            ->get()->keyBy('card_id');
        $value = (float) PosService::loyalty()['point_value'];

        $rows = [];
        $t = ['purchases' => 0, 'earned' => 0, 'used' => 0, 'points' => 0, 'value' => 0];
        foreach (LoyaltyCard::orderBy('card_no')->get() as $c) {
            $m = $moves[$c->id] ?? null;
            $row = ['purchases' => (float) ($m->purchases ?? 0), 'earned' => (float) ($m->earned ?? 0), 'used' => (float) ($m->used ?? 0),
                'points' => (float) $c->points, 'value' => (float) $c->points * $value];
            foreach ($t as $k => $_) {
                $t[$k] += $row[$k];
            }
            $rows[] = ['card' => $c->card_no, '_link' => route('pos.loyalty', ['id' => $c->id]), 'name' => $c->name, 'phone' => $c->phone] + $row;
        }

        return self::result([self::table([
            'card' => ['البطاقة', 'text'], 'name' => ['الاسم', 'text'], 'phone' => ['الهاتف', 'text'], 'purchases' => ['المشتريات', 'money'],
            'earned' => ['نقاط مكتسبة', 'number'], 'used' => ['نقاط مستبدلة', 'number'], 'points' => ['الرصيد', 'number'], 'value' => ['قيمته', 'money'],
        ], $rows, ['card' => 'المجموع'] + $t)]);
    }
}
