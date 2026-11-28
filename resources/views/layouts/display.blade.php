<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'شاشة الزبون' }}</title>
    <link rel="stylesheet" href="{{ asset('css/hazfat.css') }}">
    @livewireStyles
</head>
<body style="margin: 0;">
{{ $slot }}
@livewireScripts
</body>
</html>
