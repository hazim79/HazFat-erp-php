<?php

namespace App\Reports\Restaurant;

use App\Models\User;
use App\Reports\Report;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;

/** الأصناف الملغاة بعد إرسالها للمطبخ: من ألغاها، ولماذا، وقيمتها. */
class Voids extends Report
{
    public function title(): string
    {
        return 'الأصناف الملغاة بعد الإرسال للمطبخ';
    }

    public function permission(): string
    {
        return 'restaurant.reports';
    }

    public function filters(): array
    {
        return $this->period();
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $data = DB::connection(CompanyDatabase::CONNECTION)->table('restaurant_order_lines as l')
            ->join('restaurant_orders as o', 'o.id', '=', 'l.order_id')->join('items as it', 'it.id', '=', 'l.item_id')
            ->where('l.status', 'void')->whereBetween('o.date', [$from, $to])->orderBy('l.updated_at')
            ->get(['o.date', 'o.order_no', 'it.name', 'l.qty', 'l.price', 'l.modifiers_price', 'l.void_reason', 'l.voided_by', 'l.updated_at']);
        $users = User::pluck('name', 'id');
        $rows = $data->map(fn ($r) => ['date' => $r->date, 'order' => $r->order_no, 'item' => $r->name, 'qty' => (float) $r->qty,
            'value' => (float) $r->qty * ((float) $r->price + (float) $r->modifiers_price), 'reason' => $r->void_reason,
            'user' => $users[$r->voided_by] ?? '', 'time' => substr((string) $r->updated_at, 11, 5)])->all();

        return self::result([self::table(['date' => ['التاريخ', 'date'], 'time' => ['الوقت', 'text'], 'order' => ['الطلب', 'text'],
            'item' => ['الصنف', 'text'], 'qty' => ['الكمية', 'qty'], 'value' => ['القيمة', 'money'], 'reason' => ['السبب', 'text'],
            'user' => ['ألغاه', 'text']], $rows, ['date' => 'المجموع', 'value' => array_sum(array_column($rows, 'value'))])]);
    }
}
