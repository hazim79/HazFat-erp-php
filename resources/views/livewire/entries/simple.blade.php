<x-card-window :title="'ادخال وتعديل '.$kindName" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    @include('livewire.entries._header')
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 1;">
            <x-account-field label="الحساب المدين" model="form.debit_account_id" :names="$accountNames" :value="$form['debit_account_id']" :balance="$debitBalance" autofocus />
            <x-account-field label="الحساب الدائن" model="form.credit_account_id" :names="$accountNames" :value="$form['credit_account_id']" :balance="$creditBalance" />
        </div>
        <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
            <label class="hz-field"><span>المبلغ</span><input type="number" step="any" wire:model="form.amount"></label>
        </div>
    </div>
</x-card-window>
