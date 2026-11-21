<?php

namespace App\Reports\Stores;

use App\Models\Company\Shipment;
use App\Reports\Report;

/** كشف إيصالات الشحن. */
class Shipments extends Report
{
    public function title(): string
    {
        return 'كشف إيصالات الشحن';
    }

    public function permission(): string
    {
        return 'report.shipments';
    }

    public function filters(): array
    {
        return $this->period() + ['status' => ['type' => 'select', 'label' => 'الحالة', 'options' => Shipment::STATUSES]];
    }

    public function run(array $f): array
    {
        [$from, $to] = self::dates($f);
        $rows = [];
        $cost = 0.0;
        foreach (Shipment::whereBetween('date', [$from, $to])->when($f['status'] !== '', fn ($q) => $q->where('status', (int) $f['status']))
            ->orderBy('date')->orderBy('id')->get() as $s) {
            $cost += (float) $s->cost;
            $rows[] = ['id' => $s->id, '_link' => route('shipments', ['id' => $s->id]), 'date' => $s->date->toDateString(),
                'receiver' => $s->receiver, 'phone' => $s->receiver_phone, 'carrier' => $s->carrier, 'tracking' => $s->tracking_no,
                'pieces' => $s->pieces, 'cost' => (float) $s->cost, 'status' => Shipment::STATUSES[$s->status] ?? ''];
        }

        return self::result([self::table([
            'id' => ['الإيصال', 'text'], 'date' => ['التاريخ', 'date'], 'receiver' => ['المستلم', 'text'], 'phone' => ['الهاتف', 'text'],
            'carrier' => ['شركة الشحن', 'text'], 'tracking' => ['رقم التتبع', 'text'], 'pieces' => ['القطع', 'number'],
            'cost' => ['الأجور', 'money'], 'status' => ['الحالة', 'text'],
        ], $rows, ['id' => 'المجموع', 'cost' => $cost])]);
    }
}
