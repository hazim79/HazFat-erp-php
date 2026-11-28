@php $m = fn ($v) => \App\Support\Format::money($v); @endphp
<section class="hz-window" aria-labelledby="dl-title" style="max-width: none;" wire:poll.15s>
    <div class="hz-window-title"><span aria-hidden="true"></span><h1 id="dl-title">التوصيل</h1><a href="{{ route('restaurant.tables') }}" aria-label="رجوع">X</a></div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <div class="hz-group hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>الطلب</th><th class="start">الزبون</th><th>الهاتف</th><th class="start">العنوان</th><th>المبلغ</th><th>الدفع</th><th>الحالة</th><th>السائق</th><th></th></tr></thead>
                <tbody>
                    @forelse ($orders as $o)
                        <tr wire:key="dl-{{ $o->id }}">
                            <td><a href="{{ route('restaurant.order', ['id' => $o->id]) }}">{{ $o->order_no }}</a></td>
                            <td class="start">{{ $o->customer_name }}</td><td>{{ $o->phone }}</td><td class="start">{{ $o->address }}</td>
                            <td>{{ $m($o->total()) }}</td><td>{{ $o->status === 'paid' ? 'مدفوع' : 'غير مدفوع' }}</td>
                            <td>{{ \App\Models\Company\RestaurantOrder::DELIVERY[$o->delivery_status] ?? '' }}</td>
                            <td>
                                @if ($o->delivery_status === 'pending')
                                    <select class="hz-cell" wire:model="drivers.{{ $o->id }}" aria-label="سائق الطلب {{ $o->order_no }}"><option value="">—</option>@foreach ($driverNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                @else
                                    {{ $allDrivers[$o->driver_id] ?? '' }}
                                @endif
                            </td>
                            <td>
                                @if ($o->delivery_status === 'pending')<button type="button" class="hz-btn primary" wire:click="out({{ $o->id }})">خرج مع السائق</button>
                                @elseif ($o->delivery_status === 'out')<button type="button" class="hz-btn primary" wire:click="delivered({{ $o->id }})">تم التسليم</button>
                                @else {{ $o->delivered_at?->format('H:i') }} @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9">لا طلبات توصيل الآن.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
