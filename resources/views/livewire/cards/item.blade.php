<x-card-window :title="lbl('item._title')" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 2">
            <label class="hz-field"><span>{{ lbl('item.id') }}</span><input type="number" wire:model="form.id" @disabled($recordId) autofocus></label>
            <label class="hz-field"><span>{{ lbl('item.name') }}</span><input type="text" wire:model="form.name"></label>
        </div>
    </div>

    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>{{ lbl('item.category_id') }}</span>
                <select wire:model="form.category_id">
                    <option value="">—</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}">{{ str_repeat('— ', substr_count($c->tree_code, '.')) }}{{ $c->name }}</option>@endforeach
                </select>
            </label>
            <label class="hz-field"><span>{{ lbl('item.item_type_id') }}</span>
                <select wire:model.live="form.item_type_id">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>{{ lbl('item.code') }}</span><input type="text" wire:model="form.code"></label>
            <label class="hz-field"><span>{{ lbl('item.name_en') }}</span><input type="text" wire:model="form.name_en" style="direction: ltr;"></label>
            <label class="hz-field"><span>{{ lbl('item.scientific_name') }}</span><input type="text" wire:model="form.scientific_name"></label>
            <label class="hz-field"><span>{{ lbl('item.tax_rate') }}</span><input type="number" step="0.01" wire:model="form.tax_rate"></label>
        </div>
    </div>

    <div class="hz-group">
        <div role="tablist" aria-label="أقسام البطاقة" style="display: flex; flex-wrap: wrap; gap: 0; border-bottom: 1px solid #D0D4DA; margin-bottom: 10px;">
            @foreach (['units' => 'الوحدات والأسعار'] + ($isComposite ? ['components' => 'المكوّنات والكلفة'] : []) + ['pricing' => 'التسعير', 'stock' => 'المخزون', 'bonus' => 'المواد الاضافية', 'tags' => 'الشروحات', 'accounts' => 'الحسابات'] as $key => $name)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                        style="min-height: 32px; padding: 0 14px; border: 1px solid {{ $tab === $key ? '#D0D4DA' : 'transparent' }}; border-bottom: 0; background: {{ $tab === $key ? '#FFFFFF' : '#F0F0F0' }}; font-weight: {{ $tab === $key ? 700 : 400 }}; cursor: pointer;">{{ $name }}</button>
            @endforeach
        </div>

        <div @style(['display: none' => $tab !== 'units'])>
            <div class="hz-table-wrap">
                <table class="hz-table">
                    <thead>
                        <tr>
                            <th class="start">{{ lbl('item.unit_name') }}</th><th>{{ lbl('item.factor') }}</th><th>{{ lbl('item.barcode') }}</th>
                            @foreach ($priceNames as $p)<th>{{ $p }}</th>@endforeach
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($units as $i => $unit)
                            <tr wire:key="unit-{{ $i }}">
                                <td class="start"><input type="text" wire:model="units.{{ $i }}.name" aria-label="{{ lbl('item.unit_name') }} {{ $i + 1 }}" style="width: 90px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                <td><input type="number" step="any" wire:model="units.{{ $i }}.factor" @disabled($i === 0) aria-label="{{ lbl('item.factor') }}" style="width: 70px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                <td><textarea wire:model="units.{{ $i }}.barcodes" rows="1" aria-label="{{ lbl('item.barcode') }}" placeholder="باركود لكل سطر" style="width: 150px; border: 0; border-bottom: 1px solid #8A8F98; direction: ltr; resize: vertical;"></textarea></td>
                                @foreach (range(1, 5) as $level)
                                    <td><input type="number" step="any" wire:model="prices.{{ $i + 1 }}.{{ $level }}" aria-label="{{ $priceNames[$level - 1] ?? 'السعر '.$level }}" style="width: 100px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                @endforeach
                                <td>@if ($i > 0)<button type="button" class="hz-btn" wire:click="removeUnit({{ $i }})">حذف</button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (count($units) < 3)
                <button type="button" class="hz-btn" style="margin-top: 8px;" wire:click="addUnit">إضافة وحدة</button>
            @endif
        </div>
        <div @style(['display: none' => $tab !== 'pricing'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('item.regular_price') }}</span><input type="number" step="any" wire:model="form.regular_price"></label>
                <label class="hz-field"><span>{{ lbl('item.inventory_price') }}</span><input type="number" step="any" wire:model="form.inventory_price"></label>
                <label class="hz-field"><span>{{ lbl('item.rounding') }}</span>
                    <select wire:model="form.rounding">
                        @foreach ([0, 0.01, 0.1, 1, 5, 10, 25, 50, 100, 250, 500, 1000, 5000, 10000] as $r)<option value="{{ $r }}">{{ $r == 0 ? 'بلا تقريب' : \App\Support\Format::money($r, $r < 1 ? 2 : 0) }}</option>@endforeach
                    </select>
                </label>
                <label class="hz-field"><span>{{ lbl('item.avg_cost') }}</span><input type="text" value="{{ $record ? \App\Support\Format::money($record->avg_cost) : '' }}" disabled></label>
                <label class="hz-field"><span>{{ lbl('item.last_cost') }}</span><input type="text" value="{{ $record ? \App\Support\Format::money($record->last_cost) : '' }}" disabled></label>
                <label class="hz-field"><span>{{ lbl('item.max_cost') }}</span><input type="text" value="{{ $record ? \App\Support\Format::money($record->max_cost) : '' }}" disabled></label>
            </div>
            <div class="hz-table-wrap" style="margin-top: 10px;">
                <table class="hz-table">
                    <thead><tr><th class="start">السعر</th><th>طريقة الحساب</th><th>النسبة %</th></tr></thead>
                    <tbody>
                        @foreach (range(1, 5) as $level)
                            <tr>
                                <td class="start">{{ $priceNames[$level - 1] ?? 'السعر '.$level }}</td>
                                <td>
                                    <select wire:model="rules.{{ $level }}.base" aria-label="طريقة حساب {{ $priceNames[$level - 1] ?? $level }}" style="border: 0; border-bottom: 1px solid #8A8F98;">
                                        @foreach ($bases as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                    </select>
                                </td>
                                <td><input type="number" step="any" wire:model="rules.{{ $level }}.percent" aria-label="النسبة" style="width: 90px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="button" class="hz-btn primary" style="margin-top: 8px;" wire:click="recalculate">حساب الأسعار من القواعد</button>
        </div>
        <div @style(['display: none' => $tab !== 'stock'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('item.min_qty') }}</span><input type="number" step="any" wire:model="form.min_qty"></label>
                <label class="hz-field"><span>{{ lbl('item.max_qty') }}</span><input type="number" step="any" wire:model="form.max_qty"></label>
                <label class="hz-check"><input type="checkbox" wire:model="form.is_active"> {{ lbl('item.is_active') }}</label>
                <label class="hz-field"><span>{{ lbl('item.reconcile_qty') }}</span><input type="number" step="any" wire:model="form.reconcile_qty"></label>
                <label class="hz-field"><span>{{ lbl('item.reconcile_date') }}</span><input type="date" wire:model="form.reconcile_date"></label>
                <label class="hz-check"><input type="checkbox" wire:model="form.copy_previous_qty"> {{ lbl('item.copy_previous_qty') }}</label>
            </div>
            <table class="hz-table" style="margin-top: 10px; max-width: 520px;">
                <thead><tr><th class="start">المستودع</th><th>الرصيد</th></tr></thead>
                <tbody>
                    @forelse ($stock as $s)
                        <tr><td class="start">{{ $s->id }} {{ $s->name }}</td><td>{{ \App\Support\Format::money($s->qty, 2) }}</td></tr>
                    @empty
                        <tr><td colspan="2">لا رصيد بعد (يُحسب من الفواتير في المرحلة 4).</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($similar->isNotEmpty())
                <p style="margin: 10px 0 0;"><strong style="color: var(--hz-label);">المواد المشابهة:</strong>
                    @foreach ($similar as $g){{ $g->name }}: {{ $g->items->pluck('name')->join('، ') }}. @endforeach</p>
            @endif
        </div>
        @if ($isComposite)
            <div @style(['display: none' => $tab !== 'components'])>
                <p style="margin: 0 0 8px; font-size: 13px;">مكوّنات الوحدة الأساسية من هذه المادة بموادها الأصلية وكمياتها. عند البيع تخرج المكوّنات من المستودع، وكلفة المادة مجموع كلفة مكوّناتها.</p>
                <datalist id="hz-items">@foreach ($items as $it)<option value="{{ $it->id }}">{{ $it->id }} {{ $it->name }}</option>@endforeach</datalist>
                <table class="hz-table">
                    <thead><tr><th class="start">المادة الأصلية</th><th>الوحدة</th><th>الكمية</th><th>كلفة الوحدة</th><th>الكلفة</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($components as $i => $c)
                            @php
                                $cid = (int) ($c['component_item_id'] ?: 0);
                                $unit = ($componentUnits[$cid] ?? collect())->firstWhere('unit_no', (int) ($c['unit_no'] ?: 1));
                                $unitCost = (float) ($componentCosts[$cid] ?? 0) * (float) ($unit?->factor ?? 1);
                            @endphp
                            <tr wire:key="comp-{{ $i }}">
                                <td class="start" style="min-width: 260px;">
                                    <span class="hz-acc">
                                        <input class="hz-cell" type="text" list="hz-items" wire:model.live.blur="components.{{ $i }}.component_item_id" aria-label="المادة الأصلية {{ $i + 1 }}">
                                        <span class="hz-acc-name">{{ $cid ? ($items->firstWhere('id', $cid)?->name ?? 'غير موجودة') : '' }}</span>
                                    </span>
                                </td>
                                <td><select class="hz-cell" wire:model.live="components.{{ $i }}.unit_no" aria-label="الوحدة {{ $i + 1 }}">@foreach (($componentUnits[$cid] ?? collect()) as $u)<option value="{{ $u->unit_no }}">{{ $u->name }}</option>@endforeach</select></td>
                                <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="components.{{ $i }}.qty" aria-label="الكمية {{ $i + 1 }}"></td>
                                <td>{{ \App\Support\Format::money($unitCost, 2) }}</td>
                                <td>{{ \App\Support\Format::money($unitCost * (float) ($c['qty'] ?: 0), 2) }}</td>
                                <td><button type="button" class="hz-btn" wire:click="removeComponent({{ $i }})">حذف</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="6">لا مكوّنات بعد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="hz-totals">
                    <button type="button" class="hz-btn" wire:click="addComponent" style="margin-inline-end: auto;">إضافة مكوّن</button>
                    <span>الكلفة الحقيقية للوحدة: <strong>{{ \App\Support\Format::money($componentsCost, 2) }}</strong></span>
                </div>
            </div>
        @endif
        <div @style(['display: none' => $tab !== 'bonus'])>
            <table class="hz-table">
                <thead><tr><th class="start">{{ lbl('item.bonus_item') }}</th><th>{{ lbl('item.bonus_min') }}</th><th>{{ lbl('item.bonus_qty') }}</th><th>مجانية</th><th></th></tr></thead>
                <tbody>
                    @forelse ($bonuses as $i => $b)
                        <tr wire:key="bonus-{{ $i }}">
                            <td class="start">
                                <select wire:model="bonuses.{{ $i }}.bonus_item_id" aria-label="{{ lbl('item.bonus_item') }}" style="border: 0; border-bottom: 1px solid #8A8F98;">
                                    <option value="">—</option>
                                    @foreach ($items as $it)<option value="{{ $it->id }}">{{ $it->id }} {{ $it->name }}</option>@endforeach
                                </select>
                            </td>
                            <td><input type="number" step="any" wire:model="bonuses.{{ $i }}.min_qty" aria-label="{{ lbl('item.bonus_min') }}" style="width: 90px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                            <td><input type="number" step="any" wire:model="bonuses.{{ $i }}.bonus_qty" aria-label="{{ lbl('item.bonus_qty') }}" style="width: 90px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                            <td><input type="checkbox" wire:model="bonuses.{{ $i }}.is_free" aria-label="مجانية"></td>
                            <td><button type="button" class="hz-btn" wire:click="removeBonus({{ $i }})">حذف</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">لا مواد إضافية.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <button type="button" class="hz-btn" style="margin-top: 8px;" wire:click="addBonus">إضافة مادة إضافية</button>
        </div>
        <div @style(['display: none' => $tab !== 'tags'])>
            <div class="hz-fields" style="--cols: 2">
                @foreach (range(1, 4) as $i)
                    <label class="hz-field"><span>{{ $tagNames[$i - 1] ?? 'الشرح '.$i }}</span><input type="text" wire:model="form.tag{{ $i }}"></label>
                @endforeach
                <label class="hz-field"><span>{{ lbl('item.formula') }}</span><input type="text" wire:model="form.formula" placeholder="مثل: ع1 * ع2" ></label>
            </div>
        </div>
        <div @style(['display: none' => $tab !== 'accounts'])>
            <div class="hz-fields" style="--cols: 2">
                <label class="hz-field"><span>{{ lbl('item.sales_account_id') }}</span>
                    <select wire:model="form.sales_account_id"><option value="">— من إعدادات الفاتورة —</option>@foreach ($leafs as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('item.purchase_account_id') }}</span>
                    <select wire:model="form.purchase_account_id"><option value="">— من إعدادات الفاتورة —</option>@foreach ($leafs as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach</select>
                </label>
            </div>
        </div>
    </div>
</x-card-window>
