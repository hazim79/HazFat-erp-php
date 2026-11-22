@php $m = fn ($v) => \App\Support\Format::money($v); @endphp
<section class="hz-window" aria-labelledby="shift-title" style="max-width: 900px; margin: 0 auto;">
    <div class="hz-window-title"><span aria-hidden="true"></span><h1 id="shift-title">الورديات</h1><a href="{{ route('home') }}" aria-label="إغلاق">X</a></div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if (! $shift)
            <div class="hz-group">
                <h2>فتح وردية</h2>
                <div class="hz-fields" style="--cols: 2;">
                    <label class="hz-field"><span>نقطة البيع</span><select wire:model="terminalId">@foreach ($terminals as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <label class="hz-field"><span>النقد الافتتاحي</span><input type="number" min="0" step="any" wire:model="openingCash"></label>
                </div>
            </div>
        @else
            <div class="hz-group">
                <h2>ورديتك المفتوحة رقم {{ $shift->id }} — {{ $terminalNames[$shift->terminal_id] ?? '' }} — منذ {{ $shift->opened_at->format('Y-m-d H:i') }}</h2>
                <table class="hz-table" style="max-width: 560px;">
                    <tbody>
                        <tr><td class="start">النقد الافتتاحي</td><td>{{ $m($shift->opening_cash) }}</td></tr>
                        <tr><td class="start">المبيعات ({{ $summary['sales_count'] }} فاتورة)</td><td>{{ $m($summary['sales']) }}</td></tr>
                        <tr><td class="start">المردودات ({{ $summary['returns_count'] }})</td><td>{{ $m($summary['returns']) }}</td></tr>
                        <tr><td class="start">الحسومات</td><td>{{ $m($summary['discount']) }}</td></tr>
                        @foreach ($summary['methods'] as $method)<tr><td class="start">{{ $method['name'] }}</td><td>{{ $m($method['total']) }}</td></tr>@endforeach
                        @if ($summary['credit'])<tr><td class="start">آجل على الزبائن</td><td>{{ $m($summary['credit']) }}</td></tr>@endif
                        <tr class="selected"><td class="start"><strong>النقد المتوقع في الدرج</strong></td><td><strong>{{ $m($summary['expected_cash']) }}</strong></td></tr>
                    </tbody>
                </table>
                <div class="hz-fields" style="--cols: 2; margin-top: 10px;">
                    <label class="hz-field"><span>النقد المعدود</span><input type="number" min="0" step="any" wire:model="countedCash"></label>
                    <label class="hz-field"><span>ملاحظات</span><input type="text" wire:model="notes"></label>
                </div>
            </div>
        @endif
        <div class="hz-group hz-table-wrap">
            <h2>آخر الورديات</h2>
            <table class="hz-table">
                <thead><tr><th>الرقم</th><th class="start">نقطة البيع</th><th class="start">الكاشير</th><th>الفتح</th><th>الإغلاق</th><th>المتوقع</th><th>المعدود</th><th>الفرق</th><th></th></tr></thead>
                <tbody>
                    @foreach ($recent as $s)
                        <tr>
                            <td>{{ $s->id }}</td><td class="start">{{ $terminalNames[$s->terminal_id] ?? '' }}</td><td class="start">{{ $users[$s->user_id] ?? '' }}</td>
                            <td>{{ $s->opened_at->format('m-d H:i') }}</td><td>{{ $s->closed_at?->format('m-d H:i') ?? 'مفتوحة' }}</td>
                            <td>{{ $s->closed_at ? $m($s->expected_cash) : '' }}</td><td>{{ $s->closed_at ? $m($s->counted_cash) : '' }}</td>
                            <td>{{ $s->closed_at ? $m($s->difference) : '' }}</td>
                            <td><a href="{{ route('print.shift', ['id' => $s->id]) }}" target="_blank">تقرير</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="hz-actions">
        @if (! $shift)
            <button type="button" data-key="F5" wire:click="open">F5 فتح الوردية</button>
        @else
            <a href="{{ route('pos.cashier') }}">شاشة الكاشير</a>
            <button type="button" data-key="F5" wire:click="close" wire:confirm="إغلاق الوردية بالنقد المعدود؟">F5 إغلاق الوردية</button>
            <a href="{{ route('print.shift', ['id' => $shift->id]) }}" target="_blank">تقرير الوردية الحالية (X)</a>
        @endif
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
@script
<script>$wire.on('pos-print', ({ url }) => window.open(url, 'pos-receipt', 'width=420,height=700'));</script>
@endscript
