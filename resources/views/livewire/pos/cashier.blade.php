@php $m = fn ($v) => \App\Support\Format::money($v); @endphp
<div @class(['pos', 'pos-return' => $returnMode])>
    <section class="pos-cart" aria-label="الفاتورة الحالية">
        <div class="pos-scan">
            <label for="pos-scan" class="pos-mode">{{ $returnMode ? 'مردود' : 'بيع' }}</label>
            <input id="pos-scan" type="text" wire:model="scan" wire:keydown.enter.prevent="scanCode" autofocus autocomplete="off"
                   placeholder="امسح الباركود أو اكتب رقم المادة (3*رقم للكمية)" aria-label="الباركود أو رقم المادة">
        </div>
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}
            @if ($lastInvoiceId)<a href="{{ route('print.invoice', ['id' => $lastInvoiceId, 'paper' => $terminal->receipt_paper]) }}" target="_blank">طباعة الإيصال</a>@endif
        </div>@endif

        <div class="pos-lines" role="list">
            @forelse ($cart as $i => $l)
                <div role="listitem" wire:key="cl-{{ $i }}-{{ $l['item_id'] }}" wire:click="select({{ $i }})" @class(['pos-line', 'selected' => $selectedLine === $i])>
                    <div class="pos-line-name">{{ $l['name'] }} <small>{{ $l['unit_name'] }}</small></div>
                    <div class="pos-line-qty">
                        <button type="button" wire:click.stop="changeQty({{ $i }}, -1)" aria-label="إنقاص الكمية">−</button>
                        <span>{{ \App\Reports\Cell::qty($l['qty']) }}</span>
                        <button type="button" wire:click.stop="changeQty({{ $i }}, 1)" aria-label="زيادة الكمية">+</button>
                    </div>
                    <div class="pos-line-price">{{ $m($l['price']) }}</div>
                    <div class="pos-line-value">{{ $m($l['qty'] * $l['price'] - $l['line_discount']) }}</div>
                    <button type="button" class="pos-line-del" wire:click.stop="removeLine({{ $i }})" aria-label="حذف {{ $l['name'] }}">×</button>
                </div>
            @empty
                <p class="pos-empty">امسح أول مادة أو اخترها من الأزرار.</p>
            @endforelse
        </div>

        <div class="pos-total" aria-live="polite">
            <span>{{ $totals['count'] }} سطر</span>
            @if ($totals['discount'] > 0)<span>الحسم {{ $m($totals['discount']) }}</span>@endif
            <strong>{{ $m($totals['net']) }}</strong>
        </div>

        <div class="pos-keys">
            <button type="button" data-key="F5" class="pos-pay" wire:click="startPayment">F5 الدفع</button>
            <button type="button" data-key="F2" x-on:click="const q = prompt('الكمية للسطر المختار'); if (q) $wire.setQty({{ $selectedLine ?? 'null' }}, q)" @disabled($selectedLine === null)>F2 الكمية</button>
            @if ($canPrice)<button type="button" x-on:click="const p = prompt('السعر الجديد'); if (p) $wire.setPrice({{ $selectedLine ?? 'null' }}, p)" @disabled($selectedLine === null)>تعديل السعر</button>@endif
            <button type="button" data-key="F8" wire:click="removeLine">F8 حذف السطر</button>
            <button type="button" data-key="F6" wire:click="hold">F6 تعليق</button>
            <button type="button" data-key="F9" wire:click="toggleReturn" @class(['on' => $returnMode])>F9 مردود</button>
            <button type="button" wire:click="clearCart" wire:confirm="إلغاء الفاتورة الحالية؟">إلغاء</button>
        </div>
    </section>

    <section class="pos-side" aria-label="المواد والزبون">
        <div class="pos-customer">
            <label class="hz-field"><span>الزبون</span>
                <select wire:model.live="customerId"><option value="">زبون نقدي</option>@foreach ($customers as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>بطاقة الولاء</span>
                <span class="hz-acc"><input type="text" wire:model="cardNo" wire:keydown.enter.prevent="applyCard" aria-label="رقم البطاقة أو الهاتف">
                <button type="button" class="hz-btn" wire:click="applyCard">تطبيق</button></span>
            </label>
            @if ($card)<div class="pos-card">{{ $card->name }} — {{ \App\Support\Format::money($card->points, 0) }} نقطة</div>@endif
            @if ($canDiscount)<label class="hz-field"><span>حسم</span><input type="number" min="0" step="any" wire:model.live.blur="discount"></label>@endif
        </div>
        <div class="pos-cats" role="tablist" aria-label="الأصناف">
            <button type="button" role="tab" aria-selected="{{ $category === null ? 'true' : 'false' }}" wire:click="$set('category', null)">المفضلة</button>
            @foreach ($categories as $id => $name)
                <button type="button" role="tab" aria-selected="{{ (string) $category === (string) $id ? 'true' : 'false' }}" wire:click="$set('category', '{{ $id }}')">{{ $name }}</button>
            @endforeach
        </div>
        <div class="pos-buttons">
            @forelse ($buttons as $b)
                <button type="button" wire:click="addItem({{ $b->id }})">{{ $b->name }}</button>
            @empty
                <p class="pos-empty">لا مواد هنا. أضف المواد المفضلة من تعريفات نقاط البيع.</p>
            @endforelse
        </div>
        @if ($held->isNotEmpty())
            <div class="pos-held">
                <h2>الفواتير المعلّقة (F7)</h2>
                @foreach ($held as $h)<button type="button" @if ($loop->first) data-key="F7" @endif wire:click="recall({{ $h->id }})">{{ $h->label }}</button>@endforeach
            </div>
        @endif
    </section>

    @if ($paying)
        <div class="pos-modal" role="dialog" aria-modal="true" aria-labelledby="pay-title">
            <div class="pos-modal-box">
                <h2 id="pay-title">{{ $returnMode ? 'إرجاع المبلغ' : 'الدفع' }} — الصافي {{ $m($totals['net']) }}</h2>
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
                    <span @class(['bad' => abs($paid - $totals['net']) > 0.004])>المتبقي: <strong>{{ $m($totals['net'] - $paid) }}</strong></span>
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
<script>
    $wire.on('pos-print', ({ url }) => window.open(url, 'pos-receipt', 'width=420,height=700'));
    // يبقى المؤشر في حقل المسح بعد كل عملية (قارئ الباركود يكتب فيه مباشرة)
    Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => {
        const scan = document.getElementById('pos-scan');
        if (scan && !document.querySelector('.pos-modal') && !['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) scan.focus();
    })));
</script>
@endscript
