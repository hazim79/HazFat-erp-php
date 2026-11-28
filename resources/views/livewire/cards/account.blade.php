<x-card-window :title="lbl('account._title')" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 2">
            <label class="hz-field"><span>{{ lbl('account.id') }}</span>
                <input type="number" wire:model="form.id" @disabled($recordId) autofocus>
            </label>
            <label class="hz-field"><span>{{ lbl('account.name') }}</span><input type="text" wire:model="form.name" style="background: #CCE8FF33;"></label>
        </div>
    </div>

    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>{{ lbl('account.parent_id') }}</span>
                <select wire:model.live="form.parent_id">
                    <option value="">— حساب رئيسي أعلى —</option>
                    @foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->id }} {{ $g->name }}</option>@endforeach
                </select>
            </label>
            <label class="hz-field"><span>{{ lbl('account.is_group') }}</span>
                <select wire:model="form.is_group"><option value="0">فرعي</option><option value="1">رئيسي</option></select>
            </label>
            <label class="hz-field"><span>{{ lbl('account.final_account') }}</span>
                <select wire:model="form.final_account">
                    @foreach (\App\Models\Company\Account::FINAL_ACCOUNTS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </label>
            <label class="hz-field"><span>{{ lbl('account.code') }}</span><input type="text" wire:model="form.code"></label>
            <label class="hz-field"><span>{{ lbl('account.security_level') }}</span>
                <select wire:model="form.security_level">
                    @for ($i = 0; $i <= 16; $i++)<option value="{{ $i }}">{{ $i === 0 ? 'خفيفة جداً' : ($i === 16 ? 'شديدة جداً' : $i) }}</option>@endfor
                </select>
            </label>
            <label class="hz-field"><span>{{ lbl('account.salesman_account_id') }}</span>
                <select wire:model="form.salesman_account_id">
                    <option value="">—</option>
                    @foreach ($leafs as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach
                </select>
            </label>
            <label class="hz-field"><span>{{ lbl('account.balance') }}</span>
                <input type="text" value="{{ $balance === null ? '' : \App\Support\Format::money($balance) }}" disabled>
            </label>
        </div>
    </div>

    <div class="hz-group">
        <div role="tablist" aria-label="أقسام البطاقة" style="display: flex; flex-wrap: wrap; gap: 0; border-bottom: 1px solid #D0D4DA; margin-bottom: 10px;">
            @foreach (['specs' => 'مواصفات الحساب', 'dealing' => 'التعامل', 'tags' => 'الشروحات', 'budget' => 'الموازنة والاهتلاكات', 'location' => 'الموقع'] as $key => $name)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                        style="min-height: 32px; padding: 0 14px; border: 1px solid {{ $tab === $key ? '#D0D4DA' : 'transparent' }}; border-bottom: 0; background: {{ $tab === $key ? '#FFFFFF' : '#F0F0F0' }}; font-weight: {{ $tab === $key ? 700 : 400 }}; cursor: pointer;">{{ $name }}</button>
            @endforeach
        </div>

        <div @style(['display: none' => $tab !== 'specs'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('account.currency_id') }}</span>
                    <select wire:model="form.currency_id">@foreach ($currencies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.title') }}</span>
                    <select wire:model="form.title">@foreach (\App\Models\Company\Account::TITLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.phone') }}</span><input type="text" wire:model="form.phone"></label>
                <label class="hz-field"><span>{{ lbl('account.mobile') }}</span><input type="text" wire:model="form.mobile"></label>
                <label class="hz-field"><span>{{ lbl('account.email') }}</span><input type="email" wire:model="form.email" style="direction: ltr;"></label>
                <label class="hz-field"><span>{{ lbl('account.address') }}</span><input type="text" wire:model="form.address"></label>
                <label class="hz-field"><span>{{ lbl('account.national_id') }}</span><input type="text" wire:model="form.national_id"></label>
                <label class="hz-field"><span>{{ lbl('account.tax_number') }}</span><input type="text" wire:model="form.tax_number"></label>
                <label class="hz-field"><span>{{ lbl('account.commercial_register') }}</span><input type="text" wire:model="form.commercial_register"></label>
                <label class="hz-field"><span>{{ lbl('account.cost_center_id') }}</span>
                    <select wire:model="form.cost_center_id"><option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->id }} {{ $c->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.linked_store_id') }}</span>
                    <select wire:model="form.linked_store_id"><option value="">—</option>@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->id }} {{ $s->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.invoice_book_id') }}</span>
                    <select wire:model="form.invoice_book_id"><option value="">—</option>@foreach ($books as $b)<option value="{{ $b->id }}">{{ $b->id }} {{ $b->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.notes') }}</span><input type="text" wire:model="form.notes"></label>
            </div>
        </div>
        <div @style(['display: none' => $tab !== 'dealing'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('account.default_price_level') }}</span>
                    <select wire:model="form.default_price_level">
                        <option value="">بلا اقتراح</option>
                        @foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach
                    </select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.special_discount') }}</span><input type="number" step="0.01" wire:model="form.special_discount"></label>
                <label class="hz-field"><span>{{ lbl('account.credit_limit') }}</span><input type="number" step="0.01" wire:model="form.credit_limit"></label>
                <label class="hz-field"><span>{{ lbl('account.credit_days') }}</span><input type="number" wire:model="form.credit_days"></label>
                <label class="hz-field"><span>{{ lbl('account.pay_ratio') }}</span><input type="number" step="0.01" wire:model="form.pay_ratio"></label>
                <label class="hz-field"><span>{{ lbl('account.expenses_percent') }}</span><input type="number" step="0.01" wire:model="form.expenses_percent"></label>
                <label class="hz-field"><span>{{ lbl('account.reconcile_balance') }}</span><input type="number" step="0.01" wire:model="form.reconcile_balance"></label>
                <label class="hz-field"><span>{{ lbl('account.reconcile_date') }}</span><input type="date" wire:model="form.reconcile_date"></label>
            </div>
        </div>
        <div @style(['display: none' => $tab !== 'tags'])>
            <div class="hz-fields" style="--cols: 2">
                @foreach (range(1, 4) as $i)
                    <label class="hz-field"><span>{{ $tagNames[$i - 1] ?? 'الشرح '.$i }}</span><input type="text" wire:model="form.tag{{ $i }}"></label>
                @endforeach
            </div>
        </div>
        <div @style(['display: none' => $tab !== 'budget'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('account.depreciation_rate') }}</span><input type="number" step="0.01" wire:model="form.depreciation_rate"></label>
                <label class="hz-field"><span>{{ lbl('account.depreciation_opening') }}</span><input type="number" step="0.01" wire:model="form.depreciation_opening"></label>
                <label class="hz-field"><span>{{ lbl('account.depreciation_account_id') }}</span>
                    <select wire:model="form.depreciation_account_id"><option value="">—</option>@foreach ($leafs as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach</select>
                </label>
            </div>
        </div>
        <div @style(['display: none' => $tab !== 'location'])>
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('account.area_id') }}</span>
                    <select wire:model="form.area_id"><option value="">—</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>{{ lbl('account.street') }}</span><input type="text" wire:model="form.street"></label>
                <label class="hz-field"><span>{{ lbl('account.route') }}</span><input type="text" wire:model="form.route"></label>
            </div>
        </div>
    </div>
</x-card-window>
