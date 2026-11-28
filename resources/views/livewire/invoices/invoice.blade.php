@php
    use App\Models\Company\Invoice;
    $money = fn ($v) => \App\Support\Format::money($v, $decimals);
    $posted = in_array($kind, Invoice::POSTED, true);
    $needsAccount = in_array($kind, Invoice::NEEDS_ACCOUNT, true);
    $isMfg = $kind === Invoice::MANUFACTURING;
@endphp
<x-card-window :title="$design->name.' — '.($kinds[$kind] ?? '')" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    <datalist id="hz-items">@foreach ($itemNames as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</datalist>

    @if ($priceProposals)
        <div class="hz-group" role="region" aria-labelledby="price-proposals-title" style="border-color: #E0B000; background: #FFFBEA;">
            <h2 id="price-proposals-title">تغيّرت كلفة مواد في هذه الحركة: هل تعتمد أسعار البيع الجديدة؟</h2>
            <p style="margin: 0 0 8px; font-size: 13px;">لن يتغير أي سعر إلا ما تختاره هنا. يمكنك تعديل السعر المقترح قبل الاعتماد.</p>
            <div class="hz-table-wrap">
                <table class="hz-table">
                    <thead><tr><th>اعتماد</th><th class="start">المادة</th><th>الوحدة</th><th>السعر</th><th>الكلفة السابقة</th><th>الكلفة الجديدة</th><th>السعر الحالي</th><th>السعر المقترح</th></tr></thead>
                    <tbody>
                        @foreach ($priceProposals as $i => $p)
                            <tr wire:key="pp-{{ $p['key'] }}">
                                <td><input type="checkbox" value="{{ $p['key'] }}" wire:model="approvedPrices" aria-label="اعتماد سعر {{ $p['item_name'] }} {{ $p['level_name'] }}"></td>
                                <td class="start">{{ $p['item_id'] }} {{ $p['item_name'] }}</td>
                                <td>{{ $p['unit_name'] }}</td>
                                <td>{{ $p['level_name'] }}</td>
                                <td>{{ \App\Support\Format::money($p['old_cost']) }}</td>
                                <td>{{ \App\Support\Format::money($p['new_cost']) }}</td>
                                <td>{{ \App\Support\Format::money($p['old_price']) }}</td>
                                <td><input class="hz-cell" type="number" step="any" min="0" wire:model="priceProposals.{{ $i }}.new_price" aria-label="السعر المقترح {{ $p['item_name'] }} {{ $p['level_name'] }}" style="max-width: 130px;"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display: flex; gap: 8px; margin-top: 8px;">
                <button type="button" class="hz-btn primary" wire:click="approvePrices">اعتماد الأسعار المختارة</button>
                <button type="button" class="hz-btn" wire:click="dismissPrices">إبقاء الأسعار الحالية</button>
            </div>
        </div>
    @endif

    <div class="hz-group">
        <div class="hz-fields" style="--cols: 4;">
            <label class="hz-field"><span>نوع الفاتورة</span>
                <select wire:model.live="form.kind" @disabled($recordId)>@foreach ($kinds as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>رقم الفاتورة</span><input type="text" value="{{ $form['serial_no'] ?: 'جديد' }}" disabled></label>
            <label class="hz-field"><span>التاريخ</span><input type="date" wire:model="form.date"></label>
            <label class="hz-field"><span>رقم الوثيقة</span><input type="text" wire:model="form.doc_no"></label>
            <label class="hz-field"><span>الدفتر</span>
                <select wire:model="form.book_id">@foreach ($books as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>{{ $kind === Invoice::TRANSFER ? 'من مستودع' : 'المستودع' }}</span>
                <select wire:model.live="form.store_id">@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->id }} {{ $s->name }}</option>@endforeach</select>
            </label>
            @if ($kind === Invoice::TRANSFER)
                <label class="hz-field"><span>إلى مستودع</span>
                    <select wire:model="form.to_store_id"><option value="">—</option>@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->id }} {{ $s->name }}</option>@endforeach</select>
                </label>
            @endif
            @if ($posted || in_array($kind, Invoice::SALE_SIDE, true))
                <label class="hz-field"><span>السعر</span>
                    <select wire:model="form.price_level">@foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach</select>
                </label>
            @endif
            <label class="hz-field"><span>العملة</span>
                <select wire:model.live="form.currency_id">@foreach ($currencies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>سعر التعادل</span><input type="number" step="any" wire:model="form.rate"></label>
            <label class="hz-field"><span>المشروع</span>
                <select wire:model="form.cost_center_id"><option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </label>
            @if ($posted)
                <label class="hz-field"><span>طريقة الدفع</span>
                    <select wire:model.live="form.pay_type"><option value="0">نقدي</option><option value="1">آجل</option></select>
                </label>
                @if ((int) $form['pay_type'] === 1)
                    <label class="hz-field"><span>الاستحقاق</span><input type="date" wire:model="form.due_date"></label>
                @endif
            @endif
        </div>
        <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
            @if ($needsAccount)
                <x-account-field :label="in_array($kind, [1, 3, 6, 10], true) ? 'المورد' : 'الزبون'" model="form.account_id" :names="$accountNames" :value="$form['account_id']" :balance="$accountBalance" autofocus />
            @endif
            @if ($posted)
                <x-account-field label="الصندوق" model="form.cash_account_id" :names="$accountNames" :value="$form['cash_account_id']" />
            @endif
            @if ($isMfg)
                <div class="hz-field"><span>نموذج التصنيع</span>
                    <span class="hz-acc" style="gap: 8px;">
                        <select wire:model="recipeId" aria-label="نموذج التصنيع" style="flex: 1 1 auto;"><option value="">—</option>@foreach ($recipes as $r)<option value="{{ $r->id }}">{{ $r->id }} {{ $r->name }}</option>@endforeach</select>
                        <input type="number" step="any" min="0" wire:model="recipeMultiplier" aria-label="المضاعف" style="flex: 0 0 70px; width: 70px;">
                        <button type="button" class="hz-btn" wire:click="loadRecipe">تحميل</button>
                    </span>
                </div>
            @endif
        </div>
    </div>

    <div class="hz-group">
        <div class="hz-table-wrap">
            <table class="hz-table">
                <thead>
                    <tr>
                        <th>#</th><th class="start">المادة</th>
                        @if ($isMfg)<th>الحركة</th>@endif
                        <th>الوحدة</th><th>الكمية</th>
                        @unless ($isMfg || $kind === Invoice::TRANSFER)<th>السعر</th><th>الحسم</th><th>القيمة</th>@endunless
                        <th class="start">البيان</th><th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $i => $row)
                        @php $itemId = $row['item_id'] ?? null; @endphp
                        <tr wire:key="il-{{ $i }}">
                            <td class="row-no">{{ $i + 1 }}</td>
                            <td class="start" style="min-width: 280px;">
                                <span class="hz-acc">
                                    <input class="hz-cell" type="text" list="hz-items" wire:model.live.blur="lines.{{ $i }}.item" aria-label="المادة {{ $i + 1 }}" placeholder="رقم/رمز/باركود">
                                    <span class="hz-acc-name">
                                        {{ $itemId ? ($itemNames[$itemId] ?? '') : '' }}
                                        @if ($itemId && isset($stock[$itemId]))<small style="color: var(--hz-label);">(الرصيد {{ \App\Support\Format::money($stock[$itemId], 2) }})</small>@endif
                                    </span>
                                </span>
                            </td>
                            @if ($isMfg)
                                <td><select class="hz-cell" wire:model="lines.{{ $i }}.direction" aria-label="الحركة {{ $i + 1 }}"><option value="0">داخلة</option><option value="1">ناتجة</option></select></td>
                            @endif
                            <td>
                                <select class="hz-cell" wire:model.live="lines.{{ $i }}.unit_no" aria-label="الوحدة {{ $i + 1 }}" @disabled(! $itemId)>
                                    @foreach (($units[$itemId] ?? collect()) as $u)<option value="{{ $u->unit_no }}">{{ $u->name }}</option>@endforeach
                                </select>
                            </td>
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.qty" aria-label="الكمية {{ $i + 1 }}"></td>
                            @unless ($isMfg || $kind === Invoice::TRANSFER)
                                <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.price" aria-label="السعر {{ $i + 1 }}"></td>
                                <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.line_discount" aria-label="حسم البند {{ $i + 1 }}"></td>
                                <td>{{ $itemId ? $money((float) ($row['qty'] ?: 0) * (float) ($row['price'] ?: 0) - (float) ($row['line_discount'] ?: 0)) : '' }}</td>
                            @endunless
                            <td class="start"><input class="hz-cell" type="text" wire:model.blur="lines.{{ $i }}.notes" aria-label="بيان {{ $i + 1 }}" style="text-align: start; min-width: 120px;"></td>
                            <td><button type="button" class="hz-row-del" wire:click="removeRow({{ $i }})" aria-label="حذف السطر {{ $i + 1 }}">×</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="hz-group">
        <div class="hz-fields" style="--cols: 4;">
            @unless ($isMfg || $kind === Invoice::TRANSFER)
                <label class="hz-field"><span>الحسم</span>
                    <select wire:model.live="form.discount_type">@foreach (Invoice::DISCOUNT_TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>قيمة الحسم</span><input type="number" step="any" min="0" wire:model.live.blur="form.discount_value"></label>
            @endunless
            @if ($posted && in_array($design->tax_mode, ['invoice', 'both'], true))
                <label class="hz-field"><span>نسبة الضريبة %</span><input type="number" step="any" min="0" wire:model.live.blur="form.tax_rate"></label>
            @endif
            @if ($posted && (int) $form['pay_type'] === 1)
                <label class="hz-field"><span>المدفوع</span><input type="number" step="any" min="0" wire:model.live.blur="form.paid_amount"></label>
            @endif
            <label class="hz-field"><span>{{ $isMfg ? 'مصاريف التصنيع' : 'النفقات' }}</span><input type="number" step="any" min="0" wire:model.live.blur="form.expense_amount"></label>
        </div>
        @if (! $isMfg && (float) ($form['expense_amount'] ?: 0) > 0)
            <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
                <x-account-field label="النفقات: الحساب المدين" model="form.expense_debit_account_id" :names="$accountNames" :value="$form['expense_debit_account_id']" />
                <x-account-field label="النفقات: الحساب الدائن" model="form.expense_credit_account_id" :names="$accountNames" :value="$form['expense_credit_account_id']" />
            </div>
        @endif
        <div class="hz-fields" style="--cols: 1; margin-top: 8px;">
            <label class="hz-field"><span>البيان</span><input type="text" wire:model="form.notes" style="text-align: start;"></label>
        </div>
        @unless ($isMfg || $kind === Invoice::TRANSFER)
            <div class="hz-totals" aria-live="polite">
                <span>المجموع: <strong>{{ $money($totals['total']) }}</strong></span>
                @if ($totals['discount'] != 0)<span>{{ $totals['discount'] > 0 ? 'الحسم' : 'الإضافة' }}: <strong>{{ $money(abs($totals['discount'])) }}</strong></span>@endif
                @if ($totals['tax'] != 0)<span>الضريبة: <strong>{{ $money($totals['tax']) }}</strong></span>@endif
                <span style="font-size: 15px;">الصافي: <strong>{{ $money($totals['net']) }}</strong></span>
                @if ($posted && (int) $form['pay_type'] === 1)<span>الباقي: <strong>{{ $money($totals['remaining']) }}</strong></span>@endif
            </div>
        @endunless
    </div>
</x-card-window>
