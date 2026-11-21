@extends('print.layout')
@php
    $d = (int) ($currency?->decimals ?? 0);
    $receipt = $journal->kind === \App\Models\Company\Journal::RECEIPT;
@endphp
@section('title', \App\Models\Company\Journal::kindName($journal->kind).' '.$journal->serial_no)
@section('body')
@for ($copy = 1; $copy <= $copies; $copy++)
<div class="sheet">
    @include('print._head')
    <div class="doc-title">{{ $receipt ? 'إيصال قبض' : 'إيصال دفع' }} @if ($copies > 1)<small>({{ $copy === 1 ? 'الأصل' : 'نسخة' }})</small>@endif</div>
    <div class="meta">
        <div>رقم الإيصال: <strong>{{ $journal->serial_no }}</strong></div>
        <div>التاريخ: <strong>{{ $journal->date->toDateString() }}</strong></div>
        <div>المبلغ: <strong>{{ \App\Support\Format::money($journal->amount, $d) }} {{ $currency?->symbol }}</strong></div>
        @if ($journal->cheque_no)<div>رقم الشيك: {{ $journal->cheque_no }}</div>@endif
    </div>
    <p style="line-height: 2; margin: 8px 0;">
        {{ $receipt ? 'استلمنا من السيد' : 'دفعنا إلى السيد' }}: <strong>{{ $journal->person_name ?: $journal->account?->name }}</strong>
        @if ($journal->person_name && $journal->account) ({{ $journal->account->name }})@endif
        <br>مبلغاً وقدره: <strong>{{ \App\Support\Format::money($journal->amount, $d) }}</strong> {{ $currency?->name }}
        @if ($words)<br><span class="words" style="display: inline-block;">{{ $words }}</span>@endif
        @if ($journal->notes)<br>وذلك عن: {{ $journal->notes }}@endif
    </p>
    @if ($balance !== null)<div>رصيد الحساب بعد الإيصال: {{ \App\Support\Format::money(abs($balance), $d) }} {{ $balance >= 0 ? 'مدين' : 'دائن' }}</div>@endif
    <div class="signs">@foreach (array_filter(explode('|', (string) $s['signatures'])) as $sign)<div>{{ $sign }}</div>@endforeach</div>
</div>
@endfor
@endsection
