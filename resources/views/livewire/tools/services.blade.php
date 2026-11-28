<section class="hz-window" aria-labelledby="services-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="services-title">خدمات متفرقة</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        <div class="hz-tabs" role="tablist">
            <button type="button" role="tab" @class(['active' => $tab === 'account']) aria-selected="{{ $tab === 'account' ? 'true' : 'false' }}" wire:click="$set('tab', 'account')">نقل حركة حساب إلى حساب آخر</button>
            <button type="button" role="tab" @class(['active' => $tab === 'item']) aria-selected="{{ $tab === 'item' ? 'true' : 'false' }}" wire:click="$set('tab', 'item')">نقل حركة مادة إلى مادة أخرى</button>
            <button type="button" role="tab" @class(['active' => $tab === 'prices']) aria-selected="{{ $tab === 'prices' ? 'true' : 'false' }}" wire:click="$set('tab', 'prices')">تسعير المواد جماعياً</button>
        </div>

        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif

        @if ($tab === 'account')
            <div class="hz-group" wire:key="tab-account">
                <h2>نقل حركة حساب إلى حساب آخر</h2>
                <p style="margin: 0 0 8px; font-size: 13px;">تنتقل أسطر القيود والفواتير والسندات والأوراق التي على الحساب الأول في الفترة إلى الحساب الثاني، ثم يُعاد بناء الأرصدة. تفيد في تصحيح حساب خاطئ أو في تغيير رقم حساب عليه حركات (انقل حركته كلها ثم احذفه). اترك التاريخين فارغين لنقل كل الحركة.</p>
                <x-accounts-datalist :names="$accountNames" />
                <div class="hz-fields" style="--cols: 2">
                    <x-account-field label="من الحساب" model="acc.from" :names="$accountNames" :value="$acc['from']" />
                    <x-account-field label="إلى الحساب" model="acc.to" :names="$accountNames" :value="$acc['to']" />
                    <label class="hz-field"><span>من تاريخ</span><input type="date" wire:model="acc.from_date"></label>
                    <label class="hz-field"><span>إلى تاريخ</span><input type="date" wire:model="acc.to_date"></label>
                </div>
                <div style="margin-top: 8px;"><button type="button" class="hz-btn primary" wire:click="moveAccount" wire:loading.attr="disabled"
                    wire:confirm="سيُنقل كل ما على الحساب في الفترة إلى الحساب الآخر. متابعة؟">تنفيذ النقل</button></div>
            </div>
        @elseif ($tab === 'item')
            <div class="hz-group" wire:key="tab-item">
                <h2>نقل حركة مادة إلى مادة أخرى</h2>
                <p style="margin: 0 0 8px; font-size: 13px;">تنتقل أسطر الفواتير والمستندات للمادة الأولى في الفترة إلى المادة الثانية، ويُعاد احتساب الكلفة والأرصدة للمادتين. إن لم تكن للمادة الثانية الوحدة نفسها بالعامل نفسه، يُحوَّل السطر إلى الوحدة الأساسية.</p>
                <datalist id="hz-items">@foreach ($itemNames as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</datalist>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>من المادة</span><span class="hz-acc"><input type="text" inputmode="numeric" list="hz-items" wire:model.live.blur="item.from" aria-label="من المادة"><span class="hz-acc-name">{{ $item['from'] ? ($itemNames[$item['from']] ?? 'مادة غير موجودة') : '' }}</span></span></label>
                    <label class="hz-field"><span>إلى المادة</span><span class="hz-acc"><input type="text" inputmode="numeric" list="hz-items" wire:model.live.blur="item.to" aria-label="إلى المادة"><span class="hz-acc-name">{{ $item['to'] ? ($itemNames[$item['to']] ?? 'مادة غير موجودة') : '' }}</span></span></label>
                    <label class="hz-field"><span>من تاريخ</span><input type="date" wire:model="item.from_date"></label>
                    <label class="hz-field"><span>إلى تاريخ</span><input type="date" wire:model="item.to_date"></label>
                </div>
                <div style="margin-top: 8px;"><button type="button" class="hz-btn primary" wire:click="moveItem" wire:loading.attr="disabled"
                    wire:confirm="ستُنقل حركة المادة في الفترة إلى المادة الأخرى. متابعة؟">تنفيذ النقل</button></div>
            </div>
        @else
            <div class="hz-group" wire:key="tab-prices">
                <h2>تسعير المواد جماعياً</h2>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>الصنف (مع فروعه)</span>
                        <select wire:model="filter.category_id"><option value="">كل الأصناف</option>
                            @foreach ($categories as $c)<option value="{{ $c->id }}">{{ str_repeat('— ', substr_count($c->tree_code, '.')) }}{{ $c->name }}</option>@endforeach
                        </select></label>
                    <label class="hz-field"><span>نوع المادة</span>
                        <select wire:model="filter.item_type_id"><option value="">كل الأنواع</option>
                            @foreach ($types as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select></label>
                </div>
                <table class="hz-table" style="margin-top: 8px;">
                    <thead><tr><th class="start">السعر</th><th class="start">الطريقة</th><th>القيمة</th></tr></thead>
                    <tbody>
                    @foreach (range(1, 5) as $level)
                        <tr>
                            <td class="start">{{ $priceNames[$level - 1] ?? 'السعر '.$level }}</td>
                            <td class="start"><select wire:model.live="rules.{{ $level }}.mode" aria-label="طريقة {{ $priceNames[$level - 1] ?? 'السعر '.$level }}">
                                @foreach ($modes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                            </select></td>
                            <td><input type="number" step="any" wire:model="rules.{{ $level }}.value" @disabled($rules[$level]['mode'] === 'keep') style="width: 110px;" aria-label="قيمة {{ $priceNames[$level - 1] ?? 'السعر '.$level }}"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p style="margin: 6px 0 0; font-size: 12px; color: var(--hz-label);">تُقرَّب الأسعار حسب "تقريب السعر لأقرب" في بطاقة كل مادة، ولا يتغير أي سعر قبل أن تعتمده.</p>
                <div style="margin-top: 8px;"><button type="button" class="hz-btn" wire:click="proposePrices" wire:loading.attr="disabled">عرض الأسعار المقترحة</button></div>
            </div>

            @if ($proposals)
                <div class="hz-group hz-table-wrap" wire:key="tab-proposals">
                    <h2>الأسعار المقترحة ({{ count($proposals) }})</h2>
                    <table class="hz-table">
                        <thead><tr><th></th><th class="start">المادة</th><th>الوحدة</th><th>السعر</th><th>الحالي</th><th>الجديد</th></tr></thead>
                        <tbody>
                        @foreach ($proposals as $p)
                            <tr wire:key="pp-{{ $p['key'] }}">
                                <td><input type="checkbox" value="{{ $p['key'] }}" wire:model="chosen" aria-label="اعتماد {{ $p['item_name'] }} {{ $p['level_name'] }}"></td>
                                <td class="start">{{ $p['item_id'] }} {{ $p['item_name'] }}</td>
                                <td>{{ $p['unit_name'] }}</td>
                                <td>{{ $p['level_name'] }}</td>
                                <td class="num">{{ \App\Support\Format::money($p['old_price']) }}</td>
                                <td class="num">{{ \App\Support\Format::money($p['new_price']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div style="margin-top: 8px;"><button type="button" class="hz-btn primary" wire:click="applyPrices" wire:loading.attr="disabled">اعتماد الأسعار المحددة</button></div>
                </div>
            @endif
        @endif
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
