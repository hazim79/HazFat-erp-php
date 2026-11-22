@extends('print.layout')
@php $m = fn ($v) => \App\Support\Format::money($v); @endphp
@section('title', 'تقرير الوردية '.$shift->id)
@section('body')
<div class="sheet">
    @include('print._head')
    <div class="doc-title">تقرير الوردية {{ $shift->closed_at ? '(Z)' : '(X)' }} رقم {{ $shift->id }}</div>
    <div class="meta">
        <div>نقطة البيع: <strong>{{ $terminal?->name }}</strong></div>
        <div>الكاشير: <strong>{{ $user?->name }}</strong></div>
        <div>الفتح: {{ $shift->opened_at->format('Y-m-d H:i') }}</div>
        <div>الإغلاق: {{ $shift->closed_at?->format('Y-m-d H:i') ?? 'مفتوحة' }}</div>
    </div>
    <table class="totals" style="width: 100%;">
        <tr><td>النقد الافتتاحي</td><td class="num">{{ $m($shift->opening_cash) }}</td></tr>
        <tr><td>المبيعات ({{ $summary['sales_count'] }})</td><td class="num">{{ $m($summary['sales']) }}</td></tr>
        <tr><td>المردودات ({{ $summary['returns_count'] }})</td><td class="num">{{ $m($summary['returns']) }}</td></tr>
        <tr><td>الحسومات</td><td class="num">{{ $m($summary['discount']) }}</td></tr>
        @foreach ($summary['methods'] as $method)<tr><td>{{ $method['name'] }}</td><td class="num">{{ $m($method['total']) }}</td></tr>@endforeach
        @if ($summary['credit'])<tr><td>آجل على الزبائن</td><td class="num">{{ $m($summary['credit']) }}</td></tr>@endif
        <tr><td>النقد المتوقع</td><td class="num">{{ $m($summary['expected_cash']) }}</td></tr>
        @if ($shift->closed_at)
            <tr><td>النقد المعدود</td><td class="num">{{ $m($shift->counted_cash) }}</td></tr>
            <tr><td>{{ (float) $shift->difference < 0 ? 'العجز' : 'الزيادة' }}</td><td class="num">{{ $m(abs((float) $shift->difference)) }}</td></tr>
        @endif
    </table>
    @if ($shift->notes)<div style="margin-top: 6px;">{{ $shift->notes }}</div>@endif
    <div class="signs"><div>الكاشير</div><div>المحاسب</div></div>
</div>
@endsection
