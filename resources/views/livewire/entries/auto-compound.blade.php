<section class="hz-window" aria-labelledby="auto-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="auto-title">توليد قيد مركب آلي</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="generate">
        <div class="hz-window-body">
            @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
            @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            <x-accounts-datalist :names="$accountNames" />
            <div class="hz-group">
                <p style="margin: 0 0 8px; font-size: 13px;">ينقل رصيد كل الحسابات الفرعية تحت الحساب الرئيسي إلى الحساب المقابل في سند قيد مركب واحد، ثم يفتح السند للمراجعة.</p>
                <div class="hz-fields" style="--cols: 2;">
                    <label class="hz-field"><span>الحساب الرئيسي</span>
                        <select wire:model.live="groupId"><option value="">—</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->id }} {{ $g->name }}</option>@endforeach</select>
                    </label>
                    <x-account-field label="الحساب المقابل" model="targetId" :names="$accountNames" :value="$targetId" />
                    <label class="hz-field"><span>التاريخ</span><input type="date" wire:model="date"></label>
                    <label class="hz-field"><span>البيان</span><input type="text" wire:model="notes"></label>
                </div>
            </div>
            <div class="hz-group hz-table-wrap">
                <h2>الحسابات التي ستُنقل أرصدتها</h2>
                <table class="hz-table">
                    <thead><tr><th class="start">الحساب</th><th>الرصيد</th><th>في القيد</th></tr></thead>
                    <tbody>
                        @forelse ($sources as $s)
                            <tr><td class="start">{{ $s['id'] }} {{ $s['name'] }}</td><td>{{ \App\Support\Format::money($s['balance'], 2) }}</td><td>{{ $s['balance'] > 0 ? 'دائن' : 'مدين' }}</td></tr>
                        @empty
                            <tr><td colspan="3">اختر حساباً رئيسياً له حسابات فرعية ذات رصيد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5">F5 توليد القيد</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
