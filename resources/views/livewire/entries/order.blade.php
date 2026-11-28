<x-card-window :title="'ادخال وتعديل '.$kindName" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 2;">
            <x-account-field label="الصندوق" model="form.cash_account_id" :names="$accountNames" :value="$form['cash_account_id']" :balance="$cashBalance" autofocus />
            <label class="hz-field"><span>{{ $isReceipt ? 'اسم الدافع' : 'اسم المستلم' }}</span><input type="text" wire:model="form.person_name"></label>
        </div>
    </div>
    @include('livewire.entries._header')
    <div class="hz-group">
        <div class="hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>#</th><th class="start">{{ $isReceipt ? 'من حساب' : 'إلى حساب' }}</th><th>المبلغ</th><th class="start">البيان</th><th>المشروع</th><th></th></tr></thead>
                <tbody>
                    @foreach ($lines as $i => $row)
                        <tr wire:key="line-{{ $i }}">
                            <td class="row-no">{{ $i + 1 }}</td>
                            <td class="start" style="min-width: 260px;">
                                <span class="hz-acc">
                                    <input class="hz-cell" type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="lines.{{ $i }}.account_id" aria-label="حساب السطر {{ $i + 1 }}">
                                    <span @class(['hz-acc-name', 'unknown' => $row['account_id'] && ! isset($accountNames[$row['account_id']])])>{{ $row['account_id'] ? ($accountNames[$row['account_id']] ?? 'غير موجود') : '' }}</span>
                                </span>
                            </td>
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.amount" aria-label="المبلغ {{ $i + 1 }}"></td>
                            <td class="start"><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.notes" aria-label="بيان {{ $i + 1 }}" style="text-align: start; min-width: 160px;"></td>
                            <td>
                                <select class="hz-cell" wire:model="lines.{{ $i }}.cost_center_id" aria-label="مشروع {{ $i + 1 }}">
                                    <option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                                </select>
                            </td>
                            <td><button type="button" class="hz-row-del" wire:click="removeRow({{ $i }})" aria-label="حذف السطر {{ $i + 1 }}">×</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="hz-totals">
            <button type="button" class="hz-btn" wire:click="addRow" style="margin-inline-end: auto;">إضافة سطر</button>
            <span>المجموع: <strong>{{ \App\Support\Format::money($total, 2) }}</strong></span>
        </div>
    </div>
</x-card-window>
