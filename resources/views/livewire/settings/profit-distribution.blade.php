<section class="hz-window" aria-labelledby="pd-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="pd-title">توزيع الأرباح{{ $journalId ? ' - قيد محفوظ' : '' }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <x-accounts-datalist :names="$accountNames" />

        <div class="hz-group">
            <h2>صافي الربح</h2>
            <div class="hz-fields" style="--cols: 3">
                <label class="hz-field"><span>من تاريخ</span><input type="date" wire:model="from"></label>
                <label class="hz-field"><span>إلى تاريخ</span><input type="date" wire:model="to"></label>
                <div><button type="button" class="hz-btn" wire:click="compute" wire:loading.attr="disabled">حساب الربح الصافي</button></div>
                <label class="hz-field"><span>{{ ($net ?? 0) >= 0 ? 'الربح الصافي' : 'الخسارة الصافية' }}</span>
                    <input type="text" readonly value="{{ $net === null ? '' : \App\Support\Format::plain(abs($net)) }}" style="font-weight: 700;"></label>
                <x-account-field label="ح توزيع الربح" model="distributionAccount" :names="$accountNames" :value="$distributionAccount" />
                <label class="hz-field"><span>تاريخ السند</span><input type="date" wire:model="date"></label>
            </div>
        </div>

        <div class="hz-group hz-table-wrap">
            <h2>الشركاء</h2>
            <table class="hz-table">
                <thead><tr><th>#</th><th class="start">حساب رأس مال الشريك</th><th>جاري رأس المال</th><th class="start">حساب جاري الشريك</th><th>رأس المال العامل</th><th>النسبة %</th><th>القيمة</th></tr></thead>
                <tbody>
                @foreach ($lines as $i => $l)
                    <tr wire:key="pd-{{ $i }}">
                        <td class="row-no">{{ $i + 1 }}</td>
                        <td class="start"><span class="hz-acc"><input type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="lines.{{ $i }}.capital_account_id" aria-label="حساب رأس مال الشريك {{ $i + 1 }}" style="width: 90px;">
                            <span class="hz-acc-name">{{ $l['capital_account_id'] ? ($accountNames[$l['capital_account_id']] ?? '؟') : '' }}</span></span></td>
                        <td class="num">{{ $l['capital_account_id'] && isset($balances[$l['capital_account_id']]) ? \App\Support\Format::money(abs($balances[$l['capital_account_id']])) : '' }}</td>
                        <td class="start"><span class="hz-acc"><input type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="lines.{{ $i }}.current_account_id" aria-label="حساب جاري الشريك {{ $i + 1 }}" style="width: 90px;">
                            <span class="hz-acc-name">{{ $l['current_account_id'] ? ($accountNames[$l['current_account_id']] ?? '؟') : '' }}</span></span></td>
                        <td class="num">{{ $l['current_account_id'] && isset($balances[$l['current_account_id']]) ? \App\Support\Format::money($balances[$l['current_account_id']]) : '' }}</td>
                        <td><input type="number" step="any" wire:model.live.blur="lines.{{ $i }}.percent" style="width: 80px;" aria-label="نسبة الشريك {{ $i + 1 }}"></td>
                        <td><input type="number" step="any" wire:model.live.blur="lines.{{ $i }}.value" style="width: 120px;" aria-label="قيمة الشريك {{ $i + 1 }}"></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td></td><td class="start" colspan="4">المجموع</td><td>{{ round($totalPercent, 4) }}%</td><td class="num">{{ \App\Support\Format::money($totalValue) }}</td></tr></tfoot>
            </table>
            <div style="display: flex; gap: 8px; margin-top: 8px;">
                <button type="button" class="hz-btn" wire:click="byCapital">النسب حسب رأس المال</button>
                <button type="button" class="hz-btn" wire:click="compute">إعادة حساب القيم</button>
            </div>
        </div>

        @if ($previous->isNotEmpty())
            <div class="hz-group hz-table-wrap">
                <h2>قيود توزيع سابقة</h2>
                <table class="hz-table">
                    <thead><tr><th>الرقم</th><th>التاريخ</th><th class="start">البيان</th><th>المبلغ</th></tr></thead>
                    <tbody>@foreach ($previous as $p)
                        <tr @class(['selected' => $p->id === $journalId])><td><a href="{{ route('settings.profit_distribution', ['id' => $p->id]) }}">{{ $p->serial_no }}</a></td>
                            <td>{{ $p->date->format('Y/m/d') }}</td><td class="start">{{ $p->notes }}</td><td class="num">{{ \App\Support\Format::money($p->amount) }}</td></tr>
                    @endforeach</tbody>
                </table>
            </div>
        @endif
    </div>
    <div class="hz-actions">
        @perm('settings.profit_distribution')
            <button type="button" wire:click="save" data-key="F5">F5 حفظ وتوليد القيد</button>
            @if ($journalId)<button type="button" wire:click="delete" wire:confirm="حذف قيد التوزيع؟" data-key="F8">F8 حذف</button>@endif
        @endperm
        <a href="{{ route('settings.profit_distribution') }}">جديد</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
