@php use App\Reports\Cell; @endphp
<section class="hz-window hz-report" aria-labelledby="report-title">
    <div class="hz-window-title">
        <span class="hz-print-only" style="font-size: 12px;">{{ now()->format('Y-m-d H:i') }}</span>
        <h1 id="report-title">{{ $report->title() }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق" class="hz-no-print">X</a>
    </div>
    <form wire:submit="show">
        <div class="hz-window-body">
            @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
            @if ($accountNames->isNotEmpty())<x-accounts-datalist :names="$accountNames" />@endif
            @if ($itemNames->isNotEmpty())<datalist id="hz-items">@foreach ($itemNames as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach</datalist>@endif

            @if ($report->filters())
                <div class="hz-group hz-filters">
                    <div class="hz-fields">
                        @foreach ($report->filters() as $name => $def)
                            @php $model = 'filters.'.$name; $value = $filters[$name] ?? ''; @endphp
                            @switch($def['type'])
                                @case('date')
                                    <label class="hz-field"><span>{{ $def['label'] }}</span><input type="date" wire:model="{{ $model }}"></label>
                                    @break
                                @case('account')
                                @case('leaf_account')
                                    <x-account-field :label="$def['label']" :model="$model" :names="$accountNames" :value="$value" />
                                    @break
                                @case('item')
                                    <label class="hz-field"><span>{{ $def['label'] }}</span>
                                        <span class="hz-acc">
                                            <input type="text" list="hz-items" wire:model.live.blur="{{ $model }}" aria-label="{{ $def['label'] }}">
                                            <span class="hz-acc-name">{{ $value ? ($itemNames[$value] ?? 'غير موجودة') : '' }}</span>
                                        </span>
                                    </label>
                                    @break
                                @case('check')
                                    <label class="hz-check"><input type="checkbox" wire:model="{{ $model }}"> {{ $def['label'] }}</label>
                                    @break
                                @case('text')
                                @case('number')
                                    <label class="hz-field"><span>{{ $def['label'] }}</span><input type="{{ $def['type'] }}" step="any" wire:model="{{ $model }}"></label>
                                    @break
                                @default
                                    @php
                                        $options = match ($def['type']) {
                                            'store' => $stores, 'category' => $categories, 'cost_center' => $costCenters,
                                            'recipe' => $recipes, default => $def['options'] ?? [],
                                        };
                                    @endphp
                                    <label class="hz-field"><span>{{ $def['label'] }}</span>
                                        <select wire:model="{{ $model }}">
                                            @unless ($def['required'] ?? false)<option value="">{{ $def['all'] ?? 'الكل' }}</option>@endunless
                                            @foreach ($options as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                                        </select>
                                    </label>
                            @endswitch
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($result)
                @if ($result['summary'])
                    <div class="hz-group hz-report-summary">
                        @foreach ($result['summary'] as [$label, $value])<span>{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach
                    </div>
                @endif
                @foreach ($result['tables'] as $t => $table)
                    <div class="hz-group hz-table-wrap">
                        @if ($table['title'])<h2>{{ $table['title'] }}</h2>@endif
                        <table class="hz-table hz-report-table">
                            <thead><tr>@foreach ($table['columns'] as $key => [$label, $type])<th @class(['start' => ! Cell::isNumeric($type)])>{{ $label }}</th>@endforeach</tr></thead>
                            <tbody>
                                @forelse ($table['rows'] as $row)
                                    <tr @class([$row['_class'] ?? null])>
                                        @foreach ($table['columns'] as $key => [$label, $type])
                                            @php $text = Cell::format($row[$key] ?? null, $type); @endphp
                                            <td @class(['start' => ! Cell::isNumeric($type), 'num' => Cell::isNumeric($type)])
                                                @if ($loop->first && ($row['_level'] ?? 0)) style="padding-inline-start: {{ 6 + 16 * $row['_level'] }}px;" @endif>
                                                @if ($loop->first && ! empty($row['_link']))<a href="{{ $row['_link'] }}">{{ $text }}</a>@else{{ $text }}@endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ count($table['columns']) }}">لا توجد بيانات مطابقة.</td></tr>
                                @endforelse
                            </tbody>
                            @if ($table['totals'])
                                <tfoot><tr class="total">@foreach ($table['columns'] as $key => [$label, $type])<td @class(['start' => ! Cell::isNumeric($type), 'num' => Cell::isNumeric($type)])>{{ Cell::format($table['totals'][$key] ?? null, $type) }}</td>@endforeach</tr></tfoot>
                            @endif
                        </table>
                    </div>
                @endforeach
            @endif
        </div>
        <div class="hz-actions hz-no-print">
            <button type="submit" data-key="F5">F5 عرض</button>
            <button type="button" data-key="F3" onclick="window.print()" @disabled(! $result)>طباعة F3</button>
            <a href="{{ $result ? $this->exportUrl() : '#' }}" @unless ($result) aria-disabled="true" @endunless>تصدير Excel</a>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
