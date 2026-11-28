<x-card-window :title="lbl('recipe._title')" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <x-accounts-datalist :names="$accountNames" />
    <datalist id="hz-items">@foreach ($itemNames as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</datalist>
    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>{{ lbl('recipe.id') }}</span><input type="number" wire:model="form.id" @disabled($recordId)></label>
            <label class="hz-field"><span>{{ lbl('recipe.name') }}</span><input type="text" wire:model="form.name" autofocus></label>
            <label class="hz-field"><span>{{ lbl('recipe.store_id') }}</span>
                <select wire:model="form.store_id"><option value="">—</option>@foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>{{ lbl('recipe.cost_center_id') }}</span>
                <select wire:model="form.cost_center_id"><option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>{{ lbl('recipe.shelf_life_days') }}</span><input type="number" wire:model="form.shelf_life_days"></label>
            <label class="hz-field"><span>{{ lbl('recipe.notes') }}</span><input type="text" wire:model="form.notes"></label>
        </div>
    </div>
    <div class="hz-group hz-table-wrap">
        <h2>المواد</h2>
        <table class="hz-table">
            <thead><tr><th>#</th><th class="start">المادة</th><th>الحركة</th><th>الوحدة</th><th>الكمية</th></tr></thead>
            <tbody>
                @foreach ($lines as $i => $l)
                    @php $itemId = (int) ($l['item_id'] ?: 0); @endphp
                    <tr wire:key="rl-{{ $i }}">
                        <td class="row-no">{{ $i + 1 }}</td>
                        <td class="start" style="min-width: 260px;">
                            <span class="hz-acc">
                                <input class="hz-cell" type="text" list="hz-items" wire:model.live.blur="lines.{{ $i }}.item_id" aria-label="المادة {{ $i + 1 }}">
                                <span @class(['hz-acc-name', 'unknown' => $itemId && ! isset($itemNames[$itemId])])>{{ $itemId ? ($itemNames[$itemId] ?? 'غير موجودة') : '' }}</span>
                            </span>
                        </td>
                        <td><select class="hz-cell" wire:model="lines.{{ $i }}.direction" aria-label="الحركة {{ $i + 1 }}">@foreach ($directions as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                        <td><select class="hz-cell" wire:model="lines.{{ $i }}.unit_no" aria-label="الوحدة {{ $i + 1 }}">@foreach (($units[$itemId] ?? collect()) as $u)<option value="{{ $u->unit_no }}">{{ $u->name }}</option>@endforeach</select></td>
                        <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.qty" aria-label="الكمية {{ $i + 1 }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="hz-group hz-table-wrap">
        <h2>المصاريف الإضافية</h2>
        <table class="hz-table">
            <thead><tr><th>#</th><th class="start">الحساب</th><th>المبلغ</th><th class="start">البيان</th></tr></thead>
            <tbody>
                @foreach ($costs as $i => $c)
                    <tr wire:key="rc-{{ $i }}">
                        <td class="row-no">{{ $i + 1 }}</td>
                        <td class="start" style="min-width: 240px;">
                            <span class="hz-acc">
                                <input class="hz-cell" type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="costs.{{ $i }}.account_id" aria-label="حساب المصروف {{ $i + 1 }}">
                                <span class="hz-acc-name">{{ $c['account_id'] ? ($accountNames[$c['account_id']] ?? '') : '' }}</span>
                            </span>
                        </td>
                        <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="costs.{{ $i }}.amount" aria-label="المبلغ {{ $i + 1 }}"></td>
                        <td class="start"><input class="hz-cell" type="text" wire:model.blur="costs.{{ $i }}.notes" aria-label="البيان {{ $i + 1 }}" style="text-align: start;"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card-window>
