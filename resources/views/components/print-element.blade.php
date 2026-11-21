{{-- عنصر تصميم الطباعة (يُستخدم في المصمم وفي الطباعة نفسها فتتطابقان). $values قيم الحقول، $rows أسطر الجدول. --}}
@props(["el", "values" => [], "rows" => [], "scale" => null])
@php
    $kind = $el['kind'];
    // في المصمم: $scale بكسل لكل مليمتر (تكبير/تصغير مستقل عن المتصفح)؛ في الطباعة: مليمتر حقيقي
    $u = fn ($mm) => $scale ? round((float) $mm * $scale, 2).'px' : (float) $mm.'mm';
    $pt = fn ($size) => $scale ? round((float) $size * $scale / 3.7795, 2).'pt' : (float) $size.'pt';
    $style = 'right:'.$u($el['x']).';top:'.$u($el['y']).';width:'.$u($el['w']).';height:'.$u(max(0.3, (float) $el['h'])).';'
        .'font-size:'.$pt($el['size']).';text-align:'.$el['align'].';'.(! empty($el['bold']) ? 'font-weight:700;' : '')
        .(! empty($el['border']) && $kind !== 'line' && $kind !== 'table' ? 'border:1px solid #000;' : '')
        .($kind === 'line' ? 'background:#000;' : '');
    $justify = ['right' => 'flex-start', 'center' => 'center', 'left' => 'flex-end'][$el['align']] ?? 'flex-start';
@endphp
<div {{ $attributes->merge(['class' => 'pe pe-'.$kind]) }} style="{{ $style }}">
    @if ($kind === 'field' || $kind === 'text')
        <span class="pe-text" style="justify-content: {{ $justify }};">{{ $kind === 'field' ? ($values[$el['field']] ?? '') : $el['text'] }}</span>
    @elseif ($kind === 'table')
        <table class="pe-grid" style="font-size: {{ $pt($el['size']) }};">
            @if (! empty($el['header']))
                <thead><tr>@foreach ($el['columns'] ?? [] as $c)<th style="width: {{ $u($c['w']) }}; height: {{ $u($el['row_h'] ?? 7) }}; {{ ! empty($el['border']) ? 'border:1px solid #000;' : '' }}">{{ $c['title'] }}</th>@endforeach</tr></thead>
            @endif
            <tbody>
                @foreach ($rows as $row)
                    <tr>@foreach ($el['columns'] ?? [] as $c)<td style="height: {{ $u($el['row_h'] ?? 7) }}; text-align: {{ in_array($c['key'], ['item_name', 'notes'], true) ? 'right' : $el['align'] }}; {{ ! empty($el['border']) ? 'border:1px solid #000;' : '' }}">{{ $row[$c['key']] ?? '' }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @endif
    {{ $slot ?? '' }}
</div>
