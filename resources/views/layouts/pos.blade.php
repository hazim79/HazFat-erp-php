@php $current = app(\App\Support\CurrentCompany::class); @endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'نقطة البيع' }} - {{ $current->name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/hazfat.css') }}">
    @livewireStyles
</head>
<body class="pos-body">
<header class="pos-top">
    <strong>HazFat — {{ $current->name() }}</strong>
    <span>{{ auth()->user()->name }}</span>
    <nav aria-label="روابط نقطة البيع">
        <a href="{{ route('pos.shifts') }}">الورديات</a>
        <a href="{{ route('home') }}">البرنامج الرئيسي</a>
    </nav>
</header>
<main class="pos-main">{{ $slot }}</main>
<script src="{{ asset('js/hazfat.js') }}"></script>
@livewireScripts
</body>
</html>
