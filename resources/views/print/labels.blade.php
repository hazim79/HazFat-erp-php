<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>لصاقات الباركود</title>
    <style>
        @page { size: A4; margin: 8mm; }
        body { margin: 0; font-family: Tahoma, Arial, sans-serif; color: #000; }
        .grid { display: grid; grid-template-columns: repeat({{ (int) $s['label_columns'] }}, {{ (float) $s['label_width'] }}mm); gap: 2mm; justify-content: center; }
        .label { width: {{ (float) $s['label_width'] }}mm; height: {{ (float) $s['label_height'] }}mm; padding: 1mm; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed #BBB; page-break-inside: avoid; }
        .label .t { font-size: 8px; line-height: 1.2; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .label .code { font-size: 8px; letter-spacing: 1px; direction: ltr; }
        .label .price { font-size: 10px; font-weight: 700; }
        .no-print { margin: 10px; text-align: center; }
        @media print { .no-print { display: none; } .label { border-color: transparent; } }
    </style>
</head>
<body @unless (request()->boolean('preview')) onload="window.print()" @endunless>
    <div class="no-print"><button type="button" onclick="window.print()">طباعة {{ count($labels) }} لصاقة</button></div>
    <div class="grid">
        @foreach ($labels as $l)
            <div class="label">
                @if ($s['label_show_company'])<div class="t">{{ $s['company_name'] }}</div>@endif
                @if ($s['label_show_name'])<div class="t">{{ $l['name'] }} {{ $l['unit'] }}</div>@endif
                {!! \App\Support\Barcode::svg($l['code'], (float) $s['label_width'] - 4, max(6, (float) $s['label_height'] * 0.45)) !!}
                <div class="code">{{ $l['code'] }}</div>
                @if ($s['label_show_price'] && $l['price'] > 0)<div class="price">{{ \App\Support\Format::money($l['price']) }}</div>@endif
            </div>
        @endforeach
    </div>
</body>
</html>
