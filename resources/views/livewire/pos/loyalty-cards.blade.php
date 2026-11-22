<x-card-window title="بطاقات الولاء" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>رقم البطاقة</span><input type="text" wire:model="form.card_no" autofocus></label>
            <label class="hz-field"><span>الاسم</span><input type="text" wire:model="form.name"></label>
            <label class="hz-field"><span>الهاتف</span><input type="text" wire:model="form.phone"></label>
        </div>
        <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
            <x-account-field label="الحساب (اختياري)" model="form.account_id" :names="$accountNames" :value="$form['account_id']" />
            <label class="hz-check"><input type="checkbox" wire:model="form.is_active"> فعّالة</label>
        </div>
        @if ($card)<p style="font-size: 15px;">رصيد النقاط: <strong>{{ \App\Support\Format::money($card->points, 0) }}</strong></p>@endif
    </div>
    @if ($history->isNotEmpty())
        <div class="hz-group hz-table-wrap">
            <h2>آخر الحركات</h2>
            <table class="hz-table">
                <thead><tr><th>التاريخ</th><th>الفاتورة</th><th>النقاط</th><th>القيمة</th></tr></thead>
                <tbody>@foreach ($history as $h)<tr><td>{{ $h->date->toDateString() }}</td><td>{{ $h->invoice_id }}</td><td>{{ \App\Support\Format::money($h->points, 0) }}</td><td>{{ \App\Support\Format::money($h->amount) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif
</x-card-window>
