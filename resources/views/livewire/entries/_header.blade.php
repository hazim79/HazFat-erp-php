{{-- رأس السند المشترك: التاريخ، رقم الوثيقة، العملة وسعرها، المشروع، البيان. --}}
<div class="hz-group">
    <div class="hz-fields">
        <label class="hz-field"><span>رقم السند</span><input type="text" value="{{ $form['serial_no'] ?: 'جديد' }}" disabled></label>
        <label class="hz-field"><span>التاريخ</span><input type="date" wire:model="form.date"></label>
        <label class="hz-field"><span>رقم الوثيقة</span><input type="text" wire:model="form.doc_no"></label>
        <label class="hz-field"><span>العملة</span>
            <select wire:model.live="form.currency_id">@foreach ($currencies as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
        </label>
        <label class="hz-field"><span>سعر التعادل</span><input type="number" step="any" wire:model="form.rate"></label>
        <label class="hz-field"><span>المشروع</span>
            <select wire:model="form.cost_center_id"><option value="">—</option>@foreach ($costCenters as $c)<option value="{{ $c->id }}">{{ $c->id }} {{ $c->name }}</option>@endforeach</select>
        </label>
    </div>
    <div class="hz-fields" style="--cols: 1; margin-top: 8px;">
        <label class="hz-field"><span>البيان</span><input type="text" wire:model="form.notes" style="text-align: start;"></label>
    </div>
</div>
