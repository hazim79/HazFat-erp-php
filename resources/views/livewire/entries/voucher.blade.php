<x-card-window :title="'ادخال وتعديل '.$kindName" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error" :print-url="$printUrl">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 1;">
            <x-account-field :label="$isReceipt ? 'الصندوق (المقبوض فيه)' : 'الصندوق (المدفوع منه)'" model="form.cash_account_id" :names="$accountNames" :value="$form['cash_account_id']" :balance="$cashBalance" />
            <x-account-field :label="$isReceipt ? 'استلمنا من حساب' : 'دفعنا إلى حساب'" model="form.account_id" :names="$accountNames" :value="$form['account_id']" :balance="$accountBalance" autofocus />
        </div>
        <div class="hz-fields" style="margin-top: 8px;">
            <label class="hz-field"><span>المبلغ</span><input type="number" step="any" wire:model.live.blur="form.amount"></label>
            <label class="hz-field"><span>{{ $isReceipt ? 'اسم الدافع' : 'اسم المستلم' }}</span><input type="text" wire:model="form.person_name"></label>
            <label class="hz-field"><span>رقم الشيك</span><input type="text" wire:model="form.cheque_no"></label>
        </div>
        @if ($words)<div class="hz-words" aria-label="المبلغ بالحروف">{{ $words }}</div>@endif
    </div>
    @include('livewire.entries._header')
</x-card-window>
