<x-card-window :title="'ادخال وتعديل '.$kindName" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    @include('livewire.entries._header')
    <div class="hz-group">
        <div class="hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>#</th><th class="start">الحساب المدين</th><th class="start">الحساب الدائن</th><th>المبلغ</th><th class="start">البيان</th><th></th></tr></thead>
                <tbody>
                    @foreach ($lines as $i => $row)
                        <tr wire:key="line-{{ $i }}">
                            <td class="row-no">{{ $i + 1 }}</td>
                            @foreach (['debit_account_id' => 'المدين', 'credit_account_id' => 'الدائن'] as $field => $label)
                                <td class="start" style="min-width: 220px;">
                                    <span class="hz-acc">
                                        <input class="hz-cell" type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="lines.{{ $i }}.{{ $field }}" aria-label="الحساب {{ $label }} {{ $i + 1 }}">
                                        <span @class(['hz-acc-name', 'unknown' => $row[$field] && ! isset($accountNames[$row[$field]])])>{{ $row[$field] ? ($accountNames[$row[$field]] ?? 'غير موجود') : '' }}</span>
                                    </span>
                                </td>
                            @endforeach
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.amount" aria-label="المبلغ {{ $i + 1 }}"></td>
                            <td class="start"><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.notes" aria-label="بيان {{ $i + 1 }}" style="text-align: start; min-width: 160px;"></td>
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
