@extends('print.layout')
@php $d = (int) ($currency?->decimals ?? 0); $debit = 0; $credit = 0; @endphp
@section('title', \App\Models\Company\Journal::kindName($journal->kind).' '.$journal->serial_no)
@section('body')
<div class="sheet">
    @include('print._head')
    <div class="doc-title">{{ \App\Models\Company\Journal::kindName($journal->kind) }}</div>
    <div class="meta">
        <div>رقم السند: <strong>{{ $journal->serial_no }}</strong></div>
        <div>التاريخ: <strong>{{ $journal->date->toDateString() }}</strong></div>
        @if ($journal->cashAccount)<div>الصندوق: {{ $journal->cashAccount->name }}</div>@endif
        @if ($journal->person_name)<div>الاسم: {{ $journal->person_name }}</div>@endif
        @if ($journal->doc_no)<div>رقم الوثيقة: {{ $journal->doc_no }}</div>@endif
    </div>
    <table>
        <thead><tr><th>ت</th><th class="start">الحساب</th><th>مدين</th><th>دائن</th><th class="start">البيان</th></tr></thead>
        <tbody>
            @foreach ($journal->lines as $i => $l)
                @php $a = (float) $l->amount; $a > 0 ? $debit += $a : $credit -= $a; @endphp
                <tr><td>{{ $i + 1 }}</td><td class="start">{{ $l->account_id }} {{ $l->account?->name }}</td>
                    <td>{{ $a > 0 ? \App\Support\Format::money($a, $d) : '' }}</td><td>{{ $a < 0 ? \App\Support\Format::money(-$a, $d) : '' }}</td>
                    <td class="start">{{ $l->notes }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr><th></th><th class="start">المجموع</th><th>{{ \App\Support\Format::money($debit, $d) }}</th><th>{{ \App\Support\Format::money($credit, $d) }}</th><th></th></tr></tfoot>
    </table>
    @if ($words)<div class="words">{{ $words }}</div>@endif
    @if ($journal->notes)<div style="margin-top: 6px;">البيان: {{ $journal->notes }}</div>@endif
    <div class="signs">@foreach (array_filter(explode('|', (string) $s['signatures'])) as $sign)<div>{{ $sign }}</div>@endforeach</div>
</div>
@endsection
