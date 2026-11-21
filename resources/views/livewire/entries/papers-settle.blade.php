<section class="hz-window" aria-labelledby="settle-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="settle-title">تسديد سندات الديون</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <x-accounts-datalist :names="$accountNames" />
        <div class="hz-group">
            <h2>عرض الأوراق</h2>
            <div class="hz-fields">
                <label class="hz-field"><span>نوع السندات</span>
                    <select wire:model.live="kind">@foreach ($kinds as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </label>
                <label class="hz-field"><span>مستحقة حتى</span><input type="date" wire:model.live="dueTo"></label>
                <label class="hz-check"><input type="checkbox" wire:model.live="showClosed"> اظهار السندات المغلقة</label>
            </div>
            <div class="hz-fields" style="--cols: 1; margin-top: 8px;">
                <x-account-field label="الحساب (اختياري)" model="accountId" :names="$accountNames" :value="$accountId" />
            </div>
        </div>
        <div class="hz-group hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th></th><th>السند</th><th class="start">الحساب</th><th>رقم الورقة</th><th>المصرف</th><th>المبلغ</th><th>الاستحقاق</th><th>الحالة</th><th>تاريخ التسديد</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr wire:key="sl-{{ $row->id }}" @class(['selected' => in_array((string) $row->id, array_map('strval', $selected))])>
                            <td>@if ($row->status === 0)<input type="checkbox" value="{{ $row->id }}" wire:model.live="selected" aria-label="اختيار الورقة {{ $row->number ?: $row->id }}">@endif</td>
                            <td>{{ $row->serial_no }}</td>
                            <td class="start">{{ $row->account_id }} {{ $row->account_name }}</td>
                            <td>{{ $row->number }}</td>
                            <td>{{ $row->bank }}</td>
                            <td>{{ \App\Support\Format::money($row->amount, 2) }}</td>
                            <td>{{ $row->due_date?->toDateString() }}</td>
                            <td>{{ $statuses[$row->status] }}</td>
                            <td>{{ $row->settled_at?->toDateString() }}</td>
                            <td>@if ($row->status !== 0)<button type="button" class="hz-btn" wire:click="undo({{ $row->id }})" wire:confirm="إلغاء تسديد هذه الورقة وحذف قيدها؟">إلغاء التسديد</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="10">لا توجد أوراق مطابقة.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="hz-totals"><span>مجموع المختار: <strong>{{ \App\Support\Format::money($selectedTotal, 2) }}</strong></span></div>
        </div>
        <div class="hz-group">
            <h2>التسديد</h2>
            <div class="hz-fields">
                <label class="hz-field"><span>تاريخ التسديد</span><input type="date" wire:model="date"></label>
                <label class="hz-field"><span>عمولة التحصيل</span><input type="number" step="any" min="0" wire:model="commission"></label>
            </div>
            <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
                <x-account-field label="الصندوق / المصرف" model="cashAccountId" :names="$accountNames" :value="$cashAccountId" />
                <x-account-field label="حساب العمولة" model="commissionAccountId" :names="$accountNames" :value="$commissionAccountId" />
            </div>
        </div>
    </div>
    <div class="hz-actions">
        <button type="button" data-key="F5" wire:click="settle" wire:loading.attr="disabled">F5 تسديد المختار</button>
        <button type="button" wire:click="markReturned" wire:confirm="تسجيل الأوراق المختارة مرتجعة؟">تسجيلها مرتجعة</button>
        <a href="{{ route('entries.papers') }}">سندات الديون</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
