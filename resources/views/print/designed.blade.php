{{-- الطباعة بتصميم المستخدم: كل عنصر في موقعه بالمليمتر، وأسطر الجدول تتوزع على صفحات بالتصميم نفسه. --}}
@php
    $w = (float) $template->width_mm;
    $h = (float) $template->height_mm;
    $table = collect($template->elements)->firstWhere('kind', 'table');
    $capacity = $table ? max(1, (int) floor(((float) $table['h'] - (! empty($table['header']) ? (float) $table['row_h'] : 0)) / max(3, (float) $table['row_h']))) : PHP_INT_MAX;
    $pages = $rows ? array_chunk($rows, $capacity) : [[]];
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $values['doc_title'] ?? 'طباعة' }} {{ $values['serial_no'] ?? '' }}</title>
    <style>
        @page { size: {{ $w }}mm {{ $h }}mm; margin: 0; }
        body { margin: 0; background: #FFFFFF; font-family: Tahoma, "Segoe UI", Arial, sans-serif; }
        .page { position: relative; width: {{ $w }}mm; height: {{ $h }}mm; overflow: hidden; margin: 0 auto; }
        .page + .page { page-break-before: always; }
        @include('print._element-styles')
        .no-print { margin: 10px; text-align: center; }
        @media screen { .page { box-shadow: 0 0 0 1px #CCC; margin-bottom: 10px; } }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body @unless (request()->boolean('preview')) onload="window.print()" @endunless>
    <div class="no-print"><button type="button" onclick="window.print()">طباعة</button> <button type="button" onclick="window.close()">إغلاق</button></div>
    @for ($copy = 1; $copy <= ($copies ?? 1); $copy++)
        @foreach ($pages as $p => $pageRows)
            <div class="page">
                @foreach ($template->elements as $el)
                    <x-print-element :el="$el" :values="$values" :rows="$pageRows" />
                @endforeach
            </div>
        @endforeach
    @endfor
</body>
</html>
