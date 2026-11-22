<div class="rs" wire:poll.3s>
    <div class="rs-bar">
        <div class="pos-cats" role="tablist" aria-label="أقسام المطبخ">
            <button type="button" role="tab" aria-selected="{{ $station === '' ? 'true' : 'false' }}" wire:click="$set('station', '')">كل الأقسام</button>
            @foreach ($stations as $id => $name)
                <button type="button" role="tab" aria-selected="{{ $station === (string) $id ? 'true' : 'false' }}" wire:click="$set('station', '{{ $id }}')">{{ $name }}</button>
            @endforeach
            <button type="button" role="tab" aria-selected="{{ $station === '0' ? 'true' : 'false' }}" wire:click="$set('station', '0')">بلا قسم</button>
        </div>
        <a class="hz-btn" href="{{ route('restaurant.tables') }}">الطاولات</a>
    </div>
    @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
    <div class="rs-kitchen" aria-live="polite">
        @forelse ($groups as $orderId => $lines)
            @php
                $o = $orders[$orderId];
                $minutes = (int) $lines->min('sent_at')?->diffInMinutes(now());
            @endphp
            <article @class(['rs-ticket', 'late' => $minutes >= \App\Livewire\Restaurant\Kitchen::LATE_MINUTES]) wire:key="kt-{{ $orderId }}">
                <h2>
                    <span>{{ \App\Models\Company\RestaurantOrder::TYPES[$o->type] }} — طلب {{ $o->order_no }}{{ $o->table_id ? ' — طاولة '.($tables[$o->table_id] ?? '') : '' }}</span>
                    <span>{{ $minutes }} د</span>
                </h2>
                <ul>
                    @foreach ($lines as $l)
                        <li>
                            <span>
                                <strong>{{ \App\Reports\Cell::qty((float) $l->qty) }} × {{ $l->item?->name }}</strong>
                                @if ($l->modifiers)<div class="rs-mods">{{ collect($l->modifiers)->pluck('name')->join('، ') }}</div>@endif
                                @if ($l->notes)<div class="rs-mods">{{ $l->notes }}</div>@endif
                            </span>
                            @if ($l->status === 'sent')
                                <button type="button" class="prep" wire:click="advance({{ $l->id }}, 'preparing')">بدء</button>
                            @elseif ($l->status === 'preparing')
                                <button type="button" wire:click="advance({{ $l->id }}, 'ready')">جاهز</button>
                            @else
                                <button type="button" style="background: #44515C;" wire:click="advance({{ $l->id }}, 'served')">قُدِّم</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($lines->whereIn('status', ['sent', 'preparing'])->count() > 1)
                    <button type="button" style="margin-top: 8px; width: 100%;" wire:click="orderReady({{ $orderId }})">الطلب كله جاهز</button>
                @endif
            </article>
        @empty
            <p class="pos-empty">لا أصناف بانتظار التحضير.</p>
        @endforelse
    </div>
</div>
