{{-- صفحة طباعة مستقلة: تُطبع تلقائياً عند فتحها (إلا مع ?preview=1). --}}
@php
    $roll = ($paper ?? 'A4') === '80mm';
    $size = $roll ? '80mm auto' : (($paper ?? 'A4') === 'A5' ? 'A5' : 'A4');
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        @page { size: {{ $size }}; margin: {{ $roll ? '2mm' : '10mm' }}; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #FFFFFF; color: #000000; font-family: Tahoma, "Segoe UI", Arial, sans-serif; font-size: {{ $roll ? '11px' : '13px' }}; }
        .sheet { width: {{ $roll ? '76mm' : '100%' }}; margin: 0 auto; padding: {{ $roll ? '0' : '0 2mm' }}; }
        .sheet + .sheet { page-break-before: always; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; border-bottom: 2px solid #000; padding-bottom: 4px; {{ $roll ? 'flex-direction: column; align-items: center; text-align: center;' : '' }} }
        .company { font-size: {{ $roll ? '14px' : '18px' }}; font-weight: 700; }
        .lines { white-space: pre-line; font-size: 11px; }
        .doc-title { text-align: center; font-size: {{ $roll ? '13px' : '17px' }}; font-weight: 700; margin: 8px 0 4px; }
        .meta { display: grid; grid-template-columns: {{ $roll ? '1fr' : '1fr 1fr' }}; gap: 2px 16px; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
        th, td { border: {{ $roll ? '0' : '1px solid #000' }}; padding: {{ $roll ? '2px 1px' : '3px 5px' }}; text-align: center; }
        {{ $roll ? 'thead th { border-bottom: 1px dashed #000; } tbody tr:last-child td { border-bottom: 1px dashed #000; }' : '' }}
        th { background: #EEEEEE; }
        td.start, th.start { text-align: right; }
        .totals { margin-top: 6px; margin-inline-start: auto; width: {{ $roll ? '100%' : '45%' }}; }
        .totals td { text-align: right; } .totals td.num { text-align: left; font-weight: 700; }
        .words { margin-top: 6px; padding: 4px 6px; border: 1px solid #000; }
        .signs { display: flex; justify-content: space-around; margin-top: {{ $roll ? '10px' : '28px' }}; text-align: center; }
        .signs div { min-width: 25%; border-top: 1px dotted #000; padding-top: 3px; }
        .foot { margin-top: 10px; text-align: center; font-size: 11px; }
        .no-print { margin: 10px auto; text-align: center; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body @unless (request()->boolean('preview')) onload="window.print()" @endunless>
    <div class="no-print"><button type="button" onclick="window.print()">طباعة</button> <button type="button" onclick="window.close()">إغلاق</button></div>
    @yield('body')
</body>
</html>
