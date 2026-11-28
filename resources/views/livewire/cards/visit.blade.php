<x-card-window title="ادخال وتعديل زيارات المندوبين" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <x-accounts-datalist :names="$accountNames" />
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 2;">
            <x-account-field label="الزبون" model="form.account_id" :names="$accountNames" :value="$form['account_id']" autofocus />
            <x-account-field label="المندوب" model="form.salesman_account_id" :names="$accountNames" :value="$form['salesman_account_id']" />
        </div>
        <div class="hz-fields" style="margin-top: 8px;">
            <label class="hz-field"><span>التاريخ</span><input type="date" wire:model="form.date"></label>
            <label class="hz-field"><span>وقت الوصول</span><input type="time" wire:model="form.time_in"></label>
            <label class="hz-field"><span>وقت المغادرة</span><input type="time" wire:model="form.time_out"></label>
            <label class="hz-field"><span>المنطقة</span>
                <select wire:model="form.area_id"><option value="">—</option>@foreach ($areas as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>الغرض</span>
                <select wire:model="form.purpose">@foreach (\App\Models\Company\SalesmanVisit::PURPOSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>النتيجة</span>
                <select wire:model="form.result">@foreach (\App\Models\Company\SalesmanVisit::RESULTS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </label>
            <label class="hz-field"><span>المبلغ المحصّل</span><input type="number" step="any" min="0" wire:model="form.collected"></label>
            <label class="hz-field"><span>رقم الفاتورة (المعرّف)</span><input type="number" wire:model="form.invoice_id"></label>
            <label class="hz-field"><span>الزيارة القادمة</span><input type="date" wire:model="form.next_visit"></label>
        </div>
        <div class="hz-fields" style="--cols: 1; margin-top: 8px;">
            <label class="hz-field"><span>ملاحظات</span><input type="text" wire:model="form.notes" style="text-align: start;"></label>
        </div>
    </div>
</x-card-window>
