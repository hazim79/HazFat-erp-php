@extends('print.layout')
@php $m = fn ($v) => \App\Support\Format::money($v); $total = 0; @endphp
@section('title', 'حساب الطلب '.$order->order_no)
@section('body')
<div class="sheet">
    @include('print._head')
    <div class="doc-title">الحساب — طلب {{ $order->order_no }}</div>
    <div class="meta">
        <div>{{ \App\Models\Company\RestaurantOrder::TYPES[$order->type] }}{{ $table ? ' — طاولة '.$table->name : '' }}</div>
        <div>{{ $order->opened_at->format('Y-m-d H:i') }}</div>
        @if ($order->customer_name)<div>{{ $order->customer_name }} {{ $order->phone }}</div>@endif
    </div>
    <table>
        <thead><tr><th class="start">الصنف</th><th>الكمية</th><th>القيمة</th></tr></thead>
        <tbody>
            @foreach ($lines as $l)
                @php $v = (float) $l->qty * ((float) $l->price + (float) $l->modifiers_price); $total += $v; @endphp
                <tr><td class="start">{{ $l->item?->name }}@if ($l->modifiers) <small>({{ collect($l->modifiers)->pluck('name')->join('، ') }})</small>@endif</td>
                    <td>{{ \App\Reports\Cell::qty((float) $l->qty) }}</td><td>{{ $m($v) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        @if ((float) $order->delivery_fee > 0)<tr><td>أجور التوصيل</td><td class="num">{{ $m($order->delivery_fee) }}</td></tr>@endif
        <tr><td>المجموع</td><td class="num">{{ $m($total + (float) $order->delivery_fee) }}</td></tr>
    </table>
    <div class="words">{{ \App\Support\Tafqeet::words($total + (float) $order->delivery_fee, \App\Models\Company\Currency::local()) }}</div>
    @if ($s['footer'])<div class="foot">{{ $s['footer'] }}</div>@endif
</div>
@endsection
