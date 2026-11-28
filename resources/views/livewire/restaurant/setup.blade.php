<section class="hz-window" aria-labelledby="rs-setup-title" style="max-width: none;">
    <div class="hz-window-title"><span aria-hidden="true"></span><h1 id="rs-setup-title">تعريفات المطعم</h1><a href="{{ route('home') }}" aria-label="إغلاق">X</a></div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        <div class="hz-group">
            <h2>عام</h2>
            <div class="hz-fields">
                <label class="hz-field"><span>سعر البيع في المطعم</span><select wire:model="settings.price_level">@foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach</select></label>
                <label class="hz-field"><span>أجور التوصيل الافتراضية</span><input type="number" step="any" min="0" wire:model="settings.delivery_fee"></label>
                <label class="hz-field"><span>مادة أجور التوصيل</span>
                    <span class="hz-acc"><select wire:model="settings.delivery_fee_item_id"><option value="">—</option>@foreach ($serviceItems as $id => $n)<option value="{{ $id }}">{{ $id }} {{ $n }}</option>@endforeach</select>
                    @unless ($settings['delivery_fee_item_id'])<button type="button" class="hz-btn" wire:click="createFeeItem">إنشاؤها</button>@endunless</span>
                </label>
            </div>
        </div>

        <div class="rs-setup-grid">
            @foreach ([
                'halls' => ['الصالات', ['name' => 'الاسم', 'sort' => 'الترتيب'], 'hall'],
                'stations' => ['أقسام المطبخ', ['name' => 'الاسم', 'output' => 'الإخراج'], 'station'],
                'modifiers' => ['الإضافات والتعديلات', ['name' => 'الاسم', 'price' => 'السعر', 'is_active' => 'فعّالة'], 'modifier'],
                'drivers' => ['السائقون', ['name' => 'الاسم', 'phone' => 'الهاتف', 'is_active' => 'فعّال'], 'driver'],
            ] as $prop => [$title, $cols, $kind])
                <div class="hz-group hz-table-wrap">
                    <h2>{{ $title }}</h2>
                    <table class="hz-table">
                        <thead><tr><th>الرقم</th>@foreach ($cols as $c => $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($this->{$prop} as $i => $row)
                                <tr wire:key="{{ $prop }}-{{ $row['id'] }}">
                                    <td>{{ $row['id'] }}</td>
                                    @foreach ($cols as $c => $label)
                                        <td>
                                            @if ($c === 'is_active')<input type="checkbox" wire:model="{{ $prop }}.{{ $i }}.{{ $c }}" aria-label="{{ $label }} {{ $row['id'] }}">
                                            @elseif ($c === 'output')<select class="hz-cell" wire:model="{{ $prop }}.{{ $i }}.output" aria-label="الإخراج {{ $row['id'] }}">@foreach (\App\Models\Company\KitchenStation::OUTPUTS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                            @else<input class="hz-cell" type="{{ in_array($c, ['price', 'sort'], true) ? 'number' : 'text' }}" step="any" wire:model="{{ $prop }}.{{ $i }}.{{ $c }}" aria-label="{{ $label }} {{ $row['id'] }}">@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <button type="button" class="hz-btn" wire:click="add('{{ $kind }}')" style="margin-top: 6px;">إضافة</button>
                </div>
            @endforeach
        </div>

        <div class="hz-group hz-table-wrap">
            <h2>الطاولات</h2>
            <table class="hz-table">
                <thead><tr><th>الرقم</th><th>الاسم</th><th>الصالة</th><th>المقاعد</th><th>فعّالة</th></tr></thead>
                <tbody>
                    @foreach ($tables as $i => $t)
                        <tr wire:key="tb-{{ $t['id'] }}">
                            <td>{{ $t['id'] }}</td>
                            <td><input class="hz-cell" type="text" wire:model="tables.{{ $i }}.name" aria-label="اسم الطاولة {{ $t['id'] }}"></td>
                            <td><select class="hz-cell" wire:model="tables.{{ $i }}.hall_id" aria-label="صالة الطاولة {{ $t['id'] }}">@foreach ($halls as $h)<option value="{{ $h['id'] }}">{{ $h['name'] }}</option>@endforeach</select></td>
                            <td><input class="hz-cell" type="number" wire:model="tables.{{ $i }}.seats" aria-label="مقاعد {{ $t['id'] }}"></td>
                            <td><input type="checkbox" wire:model="tables.{{ $i }}.is_active" aria-label="فعّالة {{ $t['id'] }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" class="hz-btn" wire:click="add('table')" style="margin-top: 6px;">إضافة طاولة</button>
        </div>

        <div class="hz-group hz-table-wrap">
            <h2>قسم المطبخ وإضافات كل مادة</h2>
            <p style="margin: 0 0 6px; font-size: 13px;">الإضافات بأرقامها مفصولة بفاصلة: @foreach ($modifiers as $mod){{ $mod['id'] }} = {{ $mod['name'] }}@if (! $loop->last)، @endif @endforeach</p>
            <table class="hz-table">
                <thead><tr><th class="start">المادة</th><th>قسم المطبخ</th><th>الإضافات</th></tr></thead>
                <tbody>
                    @foreach ($itemNames as $id => $name)
                        <tr wire:key="im-{{ $id }}">
                            <td class="start">{{ $id }} {{ $name }}</td>
                            <td><select class="hz-cell" wire:model="itemMap.{{ $id }}.station" aria-label="قسم {{ $name }}"><option value="">—</option>@foreach ($stations as $s)<option value="{{ $s['id'] }}">{{ $s['name'] }}</option>@endforeach</select></td>
                            <td><input class="hz-cell" type="text" wire:model="itemMap.{{ $id }}.mods" aria-label="إضافات {{ $name }}" style="direction: ltr;"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="hz-actions">
        <button type="button" data-key="F5" wire:click="save">F5 حفظ</button>
        <a href="{{ route('restaurant.tables') }}">خريطة الطاولات</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
