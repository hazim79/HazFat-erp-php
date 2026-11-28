<section class="hz-window" aria-labelledby="pos-setup-title" style="max-width: none;">
    <div class="hz-window-title"><span aria-hidden="true"></span><h1 id="pos-setup-title">تعريفات نقاط البيع</h1><a href="{{ route('home') }}" aria-label="إغلاق">X</a></div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <x-accounts-datalist :names="$accountNames" />

        <div class="hz-group">
            <h2>نقاط البيع (أجهزة الكاشير)</h2>
            @foreach ($terminals as $i => $t)
                <fieldset class="hz-group" wire:key="term-{{ $t['id'] }}" style="margin-bottom: 8px;">
                    <legend>{{ $t['id'] }} — {{ $t['name'] }}</legend>
                    <div class="hz-fields" style="--cols: 4;">
                        <label class="hz-field"><span>الاسم</span><input type="text" wire:model="terminals.{{ $i }}.name"></label>
                        <label class="hz-field"><span>تصميم الفواتير</span><select wire:model="terminals.{{ $i }}.invoice_type_id">@foreach ($designs as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                        <label class="hz-field"><span>المستودع</span><select wire:model="terminals.{{ $i }}.store_id">@foreach ($stores as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                        <label class="hz-field"><span>الدفتر</span><select wire:model="terminals.{{ $i }}.book_id">@foreach ($books as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                        <x-account-field label="الصندوق" :model="'terminals.'.$i.'.cash_account_id'" :names="$accountNames" :value="$t['cash_account_id']" />
                        <x-account-field label="زبون افتراضي" :model="'terminals.'.$i.'.default_account_id'" :names="$accountNames" :value="$t['default_account_id']" />
                        <label class="hz-field"><span>السعر</span><select wire:model="terminals.{{ $i }}.price_level">@foreach ($priceNames as $k => $p)<option value="{{ $k + 1 }}">{{ $p }}</option>@endforeach</select></label>
                        <label class="hz-field"><span>ورق الإيصال</span><select wire:model="terminals.{{ $i }}.receipt_paper"><option value="80mm">حراري 80 ملم</option><option value="A5">A5</option><option value="A4">A4</option></select></label>
                        <label class="hz-field"><span>بادئة باركود الميزان</span><input type="text" wire:model="terminals.{{ $i }}.scale_prefix" placeholder="مثل 2"></label>
                        <label class="hz-field"><span>خانات رقم المادة</span><input type="number" wire:model="terminals.{{ $i }}.scale_item_digits"></label>
                        <label class="hz-field"><span>خانات القيمة</span><input type="number" wire:model="terminals.{{ $i }}.scale_value_digits"></label>
                        <label class="hz-field"><span>القيمة في الباركود</span><select wire:model="terminals.{{ $i }}.scale_value_type"><option value="weight">الوزن بالغرام</option><option value="price">السعر</option></select></label>
                    </div>
                    <div class="hz-fields" style="--cols: 2; margin-top: 6px;">
                        <label class="hz-field"><span>المواد المفضلة (أرقامها)</span><input type="text" wire:model="terminals.{{ $i }}.favorites" placeholder="1, 2, 15" style="direction: ltr;"></label>
                        <div style="display: flex; gap: 16px; align-items: center;">
                            <label class="hz-check"><input type="checkbox" wire:model="terminals.{{ $i }}.auto_print"> طباعة الإيصال تلقائياً</label>
                            <label class="hz-check"><input type="checkbox" wire:model="terminals.{{ $i }}.is_active"> فعّالة</label>
                            <a href="{{ route('pos.display', ['terminal' => $t['id']]) }}" target="_blank">شاشة الزبون</a>
                        </div>
                    </div>
                </fieldset>
            @endforeach
            <button type="button" class="hz-btn" wire:click="addTerminal">إضافة نقطة بيع</button>
        </div>

        <div class="hz-group hz-table-wrap">
            <h2>وسائل الدفع</h2>
            <table class="hz-table">
                <thead><tr><th>الرقم</th><th class="start">الاسم</th><th>النوع</th><th class="start">الحساب</th><th>الترتيب</th><th>فعّالة</th></tr></thead>
                <tbody>
                    @foreach ($methods as $i => $m)
                        <tr wire:key="pm-{{ $m['id'] }}">
                            <td>{{ $m['id'] }}</td>
                            <td class="start"><input class="hz-cell" type="text" wire:model="methods.{{ $i }}.name" aria-label="اسم الوسيلة {{ $m['id'] }}"></td>
                            <td><select class="hz-cell" wire:model.live="methods.{{ $i }}.kind" aria-label="نوع الوسيلة {{ $m['id'] }}">@foreach ($kinds as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                            <td class="start" style="min-width: 240px;">
                                @if (in_array($m['kind'], ['cash', 'credit'], true))
                                    <small>{{ $m['kind'] === 'cash' ? 'صندوق نقطة البيع' : 'حساب الزبون' }}</small>
                                @else
                                    <span class="hz-acc"><input class="hz-cell" type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="methods.{{ $i }}.account_id" aria-label="حساب الوسيلة {{ $m['id'] }}">
                                    <span class="hz-acc-name">{{ $m['account_id'] ? ($accountNames[$m['account_id']] ?? '') : '' }}</span></span>
                                @endif
                            </td>
                            <td><input class="hz-cell" type="number" wire:model="methods.{{ $i }}.sort" aria-label="ترتيب {{ $m['id'] }}" style="min-width: 50px;"></td>
                            <td><input type="checkbox" wire:model="methods.{{ $i }}.is_active" aria-label="فعّالة {{ $m['id'] }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" class="hz-btn" wire:click="addMethod" style="margin-top: 6px;">إضافة وسيلة دفع</button>
        </div>

        <div class="hz-group">
            <h2>الحسابات والولاء</h2>
            <div class="hz-fields" style="--cols: 2;">
                <x-account-field label="حساب فروقات الصندوق (العجز والزيادة)" model="settings.pos_difference_account_id" :names="$accountNames" :value="$settings['pos_difference_account_id']" />
                <x-account-field label="حساب خصم نقاط الولاء" model="settings.loyalty_account_id" :names="$accountNames" :value="$settings['loyalty_account_id']" />
                <label class="hz-field"><span>نقطة لكل (مبلغ)</span><input type="number" step="any" wire:model="settings.earn_per"></label>
                <label class="hz-field"><span>قيمة النقطة عند الاستبدال</span><input type="number" step="any" wire:model="settings.point_value"></label>
            </div>
        </div>
    </div>
    <div class="hz-actions">
        <button type="button" data-key="F5" wire:click="save">F5 حفظ</button>
        <a href="{{ route('pos.loyalty') }}">بطاقات الولاء</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
