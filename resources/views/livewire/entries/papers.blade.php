<x-card-window title="ادخال وتعديل سندات الديون" :record-id="$form['serial_no'] ?: null" :message="$message" :warning="$warning" :error="$error">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>نوع السند</span>
                <select wire:model.live="form.kind" @disabled($recordId)>@foreach ($kinds as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>رقم السند</span><input type="text" value="{{ $form['serial_no'] ?: 'جديد' }}" disabled></label>
            <label class="hz-field"><span>التاريخ</span><input type="date" wire:model="form.date"></label>
        </div>
        <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
            <x-account-field :label="in_array((int) $form['kind'], [0, 2]) ? 'الحساب (الساحب)' : 'الحساب (المستفيد)'" model="form.account_id" :names="$accountNames" :value="$form['account_id']" autofocus />
            <x-account-field label="حساب السندات" model="form.papers_account_id" :names="$accountNames" :value="$form['papers_account_id']" />
        </div>
        <div class="hz-fields" style="margin-top: 8px;">
            <label class="hz-field"><span>العملة</span>
                <select wire:model.live="form.currency_id">@foreach ($currencies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>سعر التعادل</span><input type="number" step="any" wire:model="form.rate"></label>
            <label class="hz-field"><span>المشروع</span>
                <select wire:model="form.cost_center_id"><option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>الكفيل</span><input type="text" wire:model="form.guarantor"></label>
        </div>
        <div class="hz-fields" style="--cols: 1; margin-top: 8px;">
            <label class="hz-field"><span>البيان</span><input type="text" wire:model="form.notes" style="text-align: start;"></label>
        </div>
    </div>
    <div class="hz-group">
        <div class="hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>#</th><th>رقم الورقة</th><th>المصرف</th><th>المبلغ</th><th>تاريخ الاستحقاق</th><th class="start">البيان</th><th>الحالة</th></tr></thead>
                <tbody>
                    @foreach ($lines as $i => $row)
                        <tr wire:key="pl-{{ $i }}">
                            <td class="row-no">{{ $i + 1 }}</td>
                            <td><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.number" aria-label="رقم الورقة {{ $i + 1 }}"></td>
                            <td><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.bank" aria-label="المصرف {{ $i + 1 }}"></td>
                            <td><input class="hz-cell" type="number" step="any" min="0" wire:model.live.blur="lines.{{ $i }}.amount" aria-label="المبلغ {{ $i + 1 }}"></td>
                            <td><input class="hz-cell" type="date" wire:model.live.blur="lines.{{ $i }}.due_date" aria-label="الاستحقاق {{ $i + 1 }}"></td>
                            <td class="start"><input class="hz-cell" type="text" wire:model.live.blur="lines.{{ $i }}.notes" aria-label="بيان {{ $i + 1 }}" style="text-align: start;"></td>
                            <td>{{ ($row['amount'] ?? '') !== '' ? $statuses[$row['status'] ?? 0] : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="hz-totals"><span>مجموع السند: <strong>{{ \App\Support\Format::money($total, 2) }}</strong></span></div>
    </div>
</x-card-window>
