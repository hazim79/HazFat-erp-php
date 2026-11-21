<section class="hz-window" aria-labelledby="labels-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="labels-title">تصميم وطباعة الباركود</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <datalist id="hz-items">@foreach ($itemNames as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</datalist>
        <div class="hz-group">
            <div class="hz-fields" style="--cols: 2;">
                <div class="hz-field"><span>من فاتورة شراء رقم</span>
                    <span class="hz-acc" style="gap: 8px;">
                        <input type="number" wire:model="invoiceSerial" aria-label="رقم فاتورة الشراء" style="flex: 0 0 120px;">
                        <button type="button" class="hz-btn" wire:click="loadInvoice">جلب المواد</button>
                    </span>
                </div>
                <div class="hz-field"><span>قياس اللصاقة والسعر</span><a href="{{ route('settings.print') }}">من تصميم طباعة الفواتير</a></div>
            </div>
        </div>
        <div class="hz-group hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>#</th><th class="start">المادة</th><th>الوحدة</th><th>عدد اللصاقات</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $i => $r)
                        @php $id = (int) ($r['item'] ?: 0); @endphp
                        <tr wire:key="lb-{{ $i }}">
                            <td class="row-no">{{ $i + 1 }}</td>
                            <td class="start" style="min-width: 260px;">
                                <span class="hz-acc">
                                    <input class="hz-cell" type="text" list="hz-items" wire:model.live.blur="rows.{{ $i }}.item" aria-label="المادة {{ $i + 1 }}">
                                    <span class="hz-acc-name">{{ $id ? ($itemNames[$id] ?? 'غير موجودة') : '' }}</span>
                                </span>
                            </td>
                            <td><select class="hz-cell" wire:model.live="rows.{{ $i }}.unit_no" aria-label="الوحدة {{ $i + 1 }}">@foreach (($units[$id] ?? collect()) as $u)<option value="{{ $u->unit_no }}">{{ $u->name }}</option>@endforeach</select></td>
                            <td><input class="hz-cell" type="number" min="1" wire:model.live.blur="rows.{{ $i }}.copies" aria-label="عدد اللصاقات {{ $i + 1 }}"></td>
                            <td><button type="button" class="hz-row-del" wire:click="removeRow({{ $i }})" aria-label="حذف السطر {{ $i + 1 }}">×</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="hz-totals">
                <button type="button" class="hz-btn" wire:click="addRow" style="margin-inline-end: auto;">إضافة مادة</button>
                <span>عدد اللصاقات: <strong>{{ $total }}</strong></span>
            </div>
        </div>
    </div>
    <div class="hz-actions">
        <a href="{{ $this->printUrl() }}" target="_blank" data-key="F3" @unless ($total) aria-disabled="true" @endunless>طباعة F3</a>
        <a href="{{ $this->printUrl() }}&preview=1" target="_blank">معاينة</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
