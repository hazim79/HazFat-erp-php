@php
    $m = fn ($v) => \App\Support\Format::money($v);
    $types = \App\Models\Company\RestaurantOrder::TYPES;
    $statuses = \App\Models\Company\RestaurantOrderLine::STATUSES;
@endphp
<div class="pos rs-order">
    <section class="pos-cart" aria-label="الطلب">
        <div class="pos-scan" style="justify-content: space-between;">
            <span class="pos-mode">{{ $types[$order->type] }}{{ $table ? ' — طاولة '.$table->name : '' }}</span>
            <strong>طلب رقم {{ $order->order_no }}</strong>
            @if ($order->type === 'delivery')<span>{{ $order->customer_name }} — {{ $order->phone }}</span>@endif
            <a class="hz-btn" href="{{ route('restaurant.tables') }}">الطاولات</a>
        </div>
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif

        <div class="pos-lines" role="list">
            @forelse ($lines as $l)
                <div role="listitem" wire:key="ol-{{ $l->id }}" @class(['pos-line', 'muted' => $l->status === 'void'])>
                    <div class="pos-line-name">
                        {{ $l->item?->name }}
                        <span @class(['rs-status', $l->status])>{{ $statuses[$l->status] }}</span>
                        @if ($l->modifiers)<div class="rs-mods">{{ collect($l->modifiers)->pluck('name')->join('، ') }}</div>@endif
                        @if ($l->notes)<div class="rs-mods">ملاحظة: {{ $l->notes }}</div>@endif
                        @if ($l->void_reason)<div class="rs-mods">سبب الإلغاء: {{ $l->void_reason }}</div>@endif
                    </div>
                    <div class="pos-line-qty">
                        @if ($l->status === 'new')
                            <button type="button" wire:click="changeQty({{ $l->id }}, -1)" aria-label="إنقاص">−</button>
                            <span>{{ \App\Reports\Cell::qty((float) $l->qty) }}</span>
                            <button type="button" wire:click="changeQty({{ $l->id }}, 1)" aria-label="زيادة">+</button>
                        @else
                            <span>{{ \App\Reports\Cell::qty((float) $l->qty) }}</span>
                        @endif
                    </div>
                    <div class="pos-line-price">{{ $m((float) $l->price + (float) $l->modifiers_price) }}</div>
                    <div class="pos-line-value">{{ $l->status === 'void' ? '' : $m((float) $l->qty * ((float) $l->price + (float) $l->modifiers_price)) }}</div>
                    @if ($l->status === 'new')
                        <button type="button" class="pos-line-del" wire:click="voidLine({{ $l->id }})" aria-label="حذف {{ $l->item?->name }}">×</button>
                    @elseif ($l->status !== 'void' && $canVoid)
                        <button type="button" class="pos-line-del" x-on:click="const r = prompt('سبب إلغاء الصنف بعد إرساله للمطبخ'); if (r) $wire.voidLine({{ $l->id }}, r)" aria-label="إلغاء {{ $l->item?->name }}">⊘</button>
                    @else
                        <span></span>
                    @endif
                </div>
            @empty
                <p class="pos-empty">اختر الأصناف من القائمة.</p>
            @endforelse
        </div>

        <div class="pos-total">
            @if ((float) $order->delivery_fee > 0)<span>التوصيل {{ $m($order->delivery_fee) }}</span>@endif
            <strong>{{ $m($total) }}</strong>
        </div>
        <div class="pos-keys">
            <button type="button" class="pos-pay" data-key="F5" wire:click="send">F5 إرسال للمطبخ</button>
            <button type="button" data-key="F3" wire:click="printBill">F3 طباعة الحساب</button>
            <button type="button" class="pos-pay" data-key="F9" wire:click="startPayment" style="background: #0A64AD;">F9 الدفع</button>
            @if ($order->type === 'dine_in')<button type="button" wire:click="$set('transferring', true)">نقل الطاولة</button>@endif
            <button type="button" x-on:click="const r = prompt('سبب إلغاء الطلب كله'); if (r) $wire.cancelOrder(r)">إلغاء الطلب</button>
        </div>
    </section>

    <section class="pos-side" aria-label="قائمة الطعام">
        <div class="pos-cats" role="tablist" aria-label="الأصناف">
            @foreach ($categories as $id => $name)
                <button type="button" role="tab" aria-selected="{{ (string) $category === (string) $id ? 'true' : 'false' }}" wire:click="$set('category', '{{ $id }}')">{{ $name }}</button>
            @endforeach
        </div>
        <div class="pos-buttons">
            @forelse ($items as $it)
                <button type="button" wire:click="tapItem({{ $it->id }})" x-on:contextmenu.prevent="$wire.withNote({{ $it->id }})">
                    {{ $it->name }}<br><small>{{ isset($prices[$it->id]) ? $m($prices[$it->id]) : '' }}</small>
                </button>
            @empty
                <p class="pos-empty">لا مواد في هذا الصنف.</p>
            @endforelse
        </div>
        <p class="pd-hint">الضغط المطوّل أو زر الفأرة الأيمن على المادة: إضافة مع ملاحظة.</p>
    </section>

    @if ($pickItem)
        <div class="pos-modal" role="dialog" aria-modal="true" aria-labelledby="pick-title">
            <div class="pos-modal-box">
                <h2 id="pick-title">{{ $pickName }}</h2>
                @foreach ($pickModifiers as $mod)
                    <label class="hz-check" style="font-size: 16px;"><input type="checkbox" value="{{ $mod->id }}" wire:model="pickMods"> {{ $mod->name }} @if ((float) $mod->price > 0)(+{{ $m($mod->price) }})@endif</label>
                @endforeach
                <div class="pos-pay-row"><label for="pick-notes">ملاحظة</label><input id="pick-notes" type="text" wire:model="pickNotes"></div>
                <div class="pos-pay-row"><label for="pick-qty">الكمية</label><input id="pick-qty" type="number" min="1" step="any" wire:model="pickQty"></div>
                <div class="pos-keys">
                    <button type="button" class="pos-pay" data-key="F5" wire:click="addPicked">F5 إضافة</button>
                    <button type="button" data-key="Escape" wire:click="$set('pickItem', null)">رجوع Esc</button>
                </div>
            </div>
        </div>
    @endif

    @if ($transferring)
        <div class="pos-modal" role="dialog" aria-modal="true" aria-labelledby="tr-title">
            <div class="pos-modal-box">
                <h2 id="tr-title">نقل الطلب إلى طاولة فارغة</h2>
                <div class="rs-tables">@foreach ($freeTables as $id => $name)<button type="button" class="rs-table" wire:click="transfer({{ $id }})"><strong>{{ $name }}</strong></button>@endforeach</div>
                <div class="pos-keys"><button type="button" data-key="Escape" wire:click="$set('transferring', false)">رجوع Esc</button></div>
            </div>
        </div>
    @endif

    @if ($paying)
        <div class="pos-modal" role="dialog" aria-modal="true" aria-labelledby="pay-title">
            <div class="pos-modal-box">
                <h2 id="pay-title">الدفع — {{ $m($total) }}</h2>
                @foreach ($methods as $method)
                    <div class="pos-pay-row">
                        <button type="button" class="hz-btn" wire:click="payWith({{ $method->id }})">{{ $method->name }}</button>
                        <input type="number" step="any" min="0" wire:model.live.blur="payments.{{ $method->id }}" aria-label="المبلغ {{ $method->name }}">
                    </div>
                @endforeach
                @php
                    $paid = array_sum(array_map(fn ($v) => (float) ($v ?: 0), $payments));
                    $cashId = $methods->firstWhere('kind', 'cash')?->id;
                    $change = (float) ($tendered ?: 0) - (float) ($payments[$cashId] ?? 0);
                @endphp
                <div class="pos-pay-row"><label for="tendered">المستلم نقداً</label><input id="tendered" type="number" step="any" min="0" wire:model.live.blur="tendered"></div>
                <div class="pos-pay-sum">
                    <span>المدفوع: <strong>{{ $m($paid) }}</strong></span>
                    <span @class(['bad' => abs($paid - $total) > 0.004])>المتبقي: <strong>{{ $m($total - $paid) }}</strong></span>
                    @if ($change > 0)<span>الباقي للزبون: <strong>{{ $m($change) }}</strong></span>@endif
                </div>
                @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
                <div class="pos-keys">
                    <button type="button" class="pos-pay" data-key="F5" wire:click="finish">F5 إتمام</button>
                    <button type="button" data-key="Escape" wire:click="$set('paying', false)">رجوع Esc</button>
                </div>
            </div>
        </div>
    @endif
</div>
@script
<script>$wire.on('rs-print', ({ url }) => window.open(url, '_blank', 'width=420,height=700'));</script>
@endscript
