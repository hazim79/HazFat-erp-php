@extends('print.layout')
@section('title', 'تذكرة مطبخ '.$order->order_no)
@section('body')
<div class="sheet" style="font-size: 15px;">
    <div class="doc-title" style="font-size: 20px;">{{ $station?->name ?? 'المطبخ' }}</div>
    <div class="meta" style="font-size: 16px;">
        <div><strong>{{ \App\Models\Company\RestaurantOrder::TYPES[$order->type] }} — طلب {{ $order->order_no }}</strong></div>
        @if ($table)<div><strong>طاولة {{ $table->name }}</strong></div>@endif
        <div>{{ now()->format('H:i') }} — {{ $waiter?->name }}</div>
    </div>
    <table>
        <tbody>
            @foreach ($lines as $l)
                <tr><td class="start" style="font-size: 17px; padding: 4px 0;">
                    <strong>{{ \App\Reports\Cell::qty((float) $l->qty) }} × {{ $l->item?->name }}</strong>
                    @if ($l->modifiers)<div>{{ collect($l->modifiers)->pluck('name')->join('، ') }}</div>@endif
                    @if ($l->notes)<div>** {{ $l->notes }}</div>@endif
                </td></tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
