@extends('print.layout')
@php
    $d = (int) ($currency?->decimals ?? 0);
    $m = fn ($v) => \App\Support\Format::money($v, $d);
    $posted = in_array($invoice->kind, \App\Models\Company\Invoice::POSTED, true);
    $roll = $paper === '80mm';
@endphp
@section('title', 'فاتورة '.\App\Models\Company\Invoice::kindName($invoice->kind).' '.$invoice->serial_no)
@section('body')
<div class="sheet">
    @include('print._head')
    <div class="doc-title">فاتورة {{ \App\Models\Company\Invoice::kindName($invoice->kind) }} {{ $posted ? ($invoice->pay_type ? 'آجلة' : 'نقدية') : '' }}</div>
    <div class="meta">
        <div>رقم الفاتورة: <strong>{{ $invoice->serial_no }}</strong></div>
        <div>التاريخ: <strong>{{ $invoice->date->toDateString() }}</strong> {{ $invoice->time ? substr($invoice->time, 0, 5) : '' }}</div>
        @if ($invoice->account)<div>{{ in_array($invoice->kind, [1, 3, 6, 10], true) ? 'المورد' : 'الزبون' }}: <strong>{{ $invoice->account->name }}</strong></div>@endif
        @if ($invoice->doc_no)<div>رقم الوثيقة: {{ $invoice->doc_no }}</div>@endif
        @unless ($roll)<div>المستودع: {{ $store?->name }}</div>@endunless
        @if ($invoice->due_date)<div>الاستحقاق: {{ $invoice->due_date->toDateString() }}</div>@endif
    </div>
    <table>
        <thead><tr>@unless ($roll)<th>ت</th>@endunless<th class="start">المادة</th>@unless ($roll)<th>الوحدة</th>@endunless<th>الكمية</th><th>السعر</th><th>القيمة</th></tr></thead>
        <tbody>
            @foreach ($lines as $i => $l)
                <tr>
                    @unless ($roll)<td>{{ $i + 1 }}</td>@endunless
                    <td class="start">{{ $l->item?->name }}@if ($l->notes) <small>({{ $l->notes }})</small>@endif</td>
                    @unless ($roll)<td>{{ $l->item?->units->firstWhere('unit_no', $l->unit_no)?->name }}</td>@endunless
                    <td>{{ \App\Reports\Cell::qty((float) $l->qty) }}</td>
                    <td>{{ $m($l->price) }}</td>
                    <td>{{ $m($l->value) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($posted || (float) $invoice->total > 0)
        <table class="totals">
            <tr><td>المجموع</td><td class="num">{{ $m($invoice->total) }}</td></tr>
            @if ((float) $invoice->discount_amount != 0)<tr><td>{{ $invoice->discount_amount > 0 ? 'الحسم' : 'الإضافة' }}</td><td class="num">{{ $m(abs($invoice->discount_amount)) }}</td></tr>@endif
            @if ((float) $invoice->tax_amount != 0)<tr><td>الضريبة</td><td class="num">{{ $m($invoice->tax_amount) }}</td></tr>@endif
            <tr><td>الصافي</td><td class="num">{{ $m($invoice->net) }} {{ $currency?->symbol }}</td></tr>
            @if ($invoice->pay_type)
                <tr><td>المدفوع</td><td class="num">{{ $m($invoice->paid_amount) }}</td></tr>
                <tr><td>الباقي</td><td class="num">{{ $m($invoice->net - $invoice->paid_amount) }}</td></tr>
            @endif
            @if ($balance !== null)<tr><td>رصيد الحساب</td><td class="num">{{ $m(abs($balance)) }} {{ $balance >= 0 ? 'مدين' : 'دائن' }}</td></tr>@endif
        </table>
        @if ($words)<div class="words">{{ $words }}</div>@endif
    @endif
    @if ($invoice->notes)<div style="margin-top: 6px;">ملاحظات: {{ $invoice->notes }}</div>@endif
    @unless ($roll)
        <div class="signs">@foreach (array_filter(explode('|', (string) $s['signatures'])) as $sign)<div>{{ $sign }}</div>@endforeach</div>
    @endunless
    @if ($s['footer'])<div class="foot">{{ $s['footer'] }}</div>@endif
</div>
@endsection
