@php $m = fn ($v) => \App\Support\Format::money($v); @endphp
<div class="rs" wire:poll.10s>
    <div class="rs-bar">
        <div class="pos-cats" role="tablist" aria-label="الصالات">
            @foreach ($halls as $id => $name)
                <button type="button" role="tab" aria-selected="{{ $hallId === $id ? 'true' : 'false' }}" wire:click="$set('hallId', {{ $id }})">{{ $name }}</button>
            @endforeach
        </div>
        <div class="rs-actions">
            <button type="button" class="hz-btn primary" wire:click="newTakeaway">+ طلب سفري</button>
            <button type="button" class="hz-btn primary" wire:click="$toggle('deliveryForm')">+ طلب توصيل</button>
            <a class="hz-btn" href="{{ route('restaurant.kitchen') }}">شاشة المطبخ</a>
            <a class="hz-btn" href="{{ route('restaurant.delivery') }}">التوصيل</a>
        </div>
    </div>
    @if (session('rs-message'))<div class="hz-note ok" role="status">{{ session('rs-message') }}</div>@endif
    @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
    @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if ($deliveryForm)
        <div class="hz-group">
            <div class="hz-fields">
                <label class="hz-field"><span>اسم الزبون</span><input type="text" wire:model="delivery.customer_name" autofocus></label>
                <label class="hz-field"><span>الهاتف</span><input type="text" wire:model="delivery.phone"></label>
                <label class="hz-field"><span>المنطقة</span><select wire:model="delivery.area_id"><option value="">—</option>@foreach ($areas as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                <label class="hz-field"><span>العنوان</span><input type="text" wire:model="delivery.address"></label>
                <label class="hz-field"><span>أجور التوصيل</span><input type="number" min="0" step="any" wire:model="delivery.delivery_fee"></label>
                <button type="button" class="hz-btn primary" wire:click="newDelivery">فتح الطلب</button>
            </div>
        </div>
    @endif

    <div class="rs-tables" role="list" aria-label="الطاولات">
        @forelse ($tables as $t)
            @php
                $o = $byTable[$t->id] ?? null;
                $ready = $o ? $o->lines->where('status', 'ready')->count() : 0;
                $total = $o ? $o->lines->where('status', '!=', 'void')->sum(fn ($l) => (float) $l->qty * ((float) $l->price + (float) $l->modifiers_price)) : 0;
            @endphp
            <button type="button" role="listitem" wire:click="openTable({{ $t->id }})" @class(['rs-table', 'busy' => $o, 'ready' => $ready])
                    aria-label="طاولة {{ $t->name }} {{ $o ? 'مشغولة' : 'فارغة' }}">
                <strong>{{ $t->name }}</strong>
                <small>{{ $t->seats }} مقاعد</small>
                @if ($o)
                    <span>طلب {{ $o->order_no }} — {{ $m($total) }}</span>
                    <small>منذ {{ (int) $o->opened_at->diffInMinutes(now()) }} دقيقة{{ $ready ? ' — '.$ready.' جاهز' : '' }}</small>
                @else
                    <span>فارغة</span>
                @endif
            </button>
        @empty
            <p class="pos-empty">لا طاولات في هذه الصالة. أضفها من تعريفات المطعم.</p>
        @endforelse
    </div>

    @if ($others->isNotEmpty())
        <h2 class="rs-h">طلبات السفري والتوصيل المفتوحة</h2>
        <div class="rs-tables">
            @foreach ($others as $o)
                <a href="{{ route('restaurant.order', ['id' => $o->id]) }}" @class(['rs-table', 'busy', 'ready' => $o->lines->where('status', 'ready')->count()])>
                    <strong>{{ \App\Models\Company\RestaurantOrder::TYPES[$o->type] }} {{ $o->order_no }}</strong>
                    <span>{{ $o->customer_name }}</span>
                    <small>{{ $m($o->lines->where('status', '!=', 'void')->sum(fn ($l) => (float) $l->qty * ((float) $l->price + (float) $l->modifiers_price)) + (float) $o->delivery_fee) }}</small>
                </a>
            @endforeach
        </div>
    @endif
</div>
