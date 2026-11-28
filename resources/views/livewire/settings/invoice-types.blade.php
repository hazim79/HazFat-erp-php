<x-card-window title="تصميم اعدادات الفواتير" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 4;">
            <label class="hz-field"><span>التصميم</span>
                <select wire:change="load($event.target.value)" aria-label="اختيار التصميم">
                    <option value="">—</option>@foreach ($designs as $d)<option value="{{ $d->id }}" @selected($recordId === $d->id)>{{ $d->id }} {{ $d->name }}</option>@endforeach
                </select>
            </label>
            <label class="hz-field"><span>رقم التصميم</span><input type="number" wire:model="form.id" @disabled($recordId)></label>
            <label class="hz-field"><span>اسم التصميم</span><input type="text" wire:model="form.name"></label>
            <label class="hz-field"><span>ترتيب القائمة</span><input type="number" wire:model="form.menu_order"></label>
            <label class="hz-field"><span>الاختصار</span><input type="text" wire:model="form.shortcut" placeholder="Ctrl+F2"></label>
            <label class="hz-field"><span>النوع الافتراضي</span>
                <select wire:model="form.default_kind">@foreach ($form['allowed_kinds'] ?? [] as $k)<option value="{{ $k }}">{{ $kinds[(int) $k] ?? $k }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>مكان الضريبة</span>
                <select wire:model="form.tax_mode">@foreach (\App\Livewire\Settings\InvoiceTypes::TAX_MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
        </div>
    </div>
    <div class="hz-group">
        <h2>أنواع الفواتير في هذا التصميم</h2>
        <div style="display: flex; flex-wrap: wrap; gap: 8px 18px;">
            @foreach ($kinds as $k => $v)
                <label class="hz-check"><input type="checkbox" value="{{ $k }}" wire:model.live="form.allowed_kinds"> {{ $v }}</label>
            @endforeach
        </div>
    </div>
    <div class="hz-group">
        <h2>الحسابات</h2>
        <div class="hz-fields" style="--cols: 2;">
            @foreach (\App\Livewire\Settings\InvoiceTypes::ACCOUNT_FIELDS as $field => $label)
                <x-account-field :label="$label" :model="'form.'.$field" :names="$accountNames" :value="$form[$field] ?? null" />
            @endforeach
        </div>
    </div>
    <div class="hz-group">
        <h2>القيم الافتراضية</h2>
        <div class="hz-fields" style="--cols: 4;">
            <label class="hz-field"><span>المستودع</span><select wire:model="form.default_store_id">@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
            <label class="hz-field"><span>العملة</span><select wire:model="form.default_currency_id">@foreach ($currencies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
            <label class="hz-field"><span>الدفتر</span><select wire:model="form.default_book_id">@foreach ($books as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            <label class="hz-field"><span>طريقة الدفع</span><select wire:model="form.default_pay_type"><option value="0">نقدي</option><option value="1">آجل</option></select></label>
            <label class="hz-field"><span>السعر</span><select wire:model="form.default_price_level">@foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach</select></label>
            <label class="hz-field"><span>الكمية الافتراضية</span><input type="number" step="any" wire:model="form.default_quantity"></label>
            <label class="hz-field"><span>أقل نسبة ربح %</span><input type="number" step="any" wire:model="form.min_profit_percent"></label>
            <label class="hz-field"><span>أعلى نسبة ربح %</span><input type="number" step="any" wire:model="form.max_profit_percent"></label>
        </div>
    </div>
    <div class="hz-group">
        <h2>خيارات السلوك</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 6px 18px;">
            @foreach ($options as $key => $label)
                <label class="hz-check"><input type="checkbox" value="{{ $key }}" wire:model="form.options"> {{ $label }}</label>
            @endforeach
        </div>
    </div>
</x-card-window>
