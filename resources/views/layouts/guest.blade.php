<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'HazFat ERP' }}</title>
    <link rel="stylesheet" href="{{ asset('css/hazfat.css') }}">
    @livewireStyles
</head>
<body>
<div class="hz-login">
    {{ $slot }}
</div>
<script src="{{ asset('js/hazfat.js') }}"></script>
@livewireScripts
</body>
</html>
