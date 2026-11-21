<x-card-window :title="'ادخال وتعديل '.$kindName" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 1;">
            <x-account-field label="الصندوق" model="form.cash_account_id" :names="$accountNames" :value="$form['cash_account_id']" :balance="$cashBalance" autofocus />
        </div>
    </div>
    @include('livewire.entries._header')
    <div class="hz-group">
        <div class="hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>#</th><th class="start">الحساب</th><th>مقبوض</th><th>مدفوع</th><th class="start">البيان</th><th></th></tr></thead>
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
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.receipt" aria-label="مقبوض {{ $i + 1 }}"></td>
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.payment" aria-label="مدفوع {{ $i + 1 }}"></td>
                            <td class="start"><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.notes" aria-label="بيان {{ $i + 1 }}" style="text-align: start; min-width: 160px;"></td>
                            <td><button type="button" class="hz-row-del" wire:click="removeRow({{ $i }})" aria-label="حذف السطر {{ $i + 1 }}">×</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="hz-totals">
            <button type="button" class="hz-btn" wire:click="addRow" style="margin-inline-end: auto;">إضافة سطر</button>
            <span>مجموع المقبوض: <strong>{{ \App\Support\Format::money($totalReceipts, 2) }}</strong></span>
            <span>مجموع المدفوع: <strong>{{ \App\Support\Format::money($totalPayments, 2) }}</strong></span>
            <span>صافي حركة الصندوق: <strong>{{ \App\Support\Format::money($totalReceipts - $totalPayments, 2) }}</strong></span>
        </div>
    </div>
</x-card-window>
