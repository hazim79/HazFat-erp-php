@php
    $user = auth()->user();
    $current = app(\App\Support\CurrentCompany::class);
    $menus = \App\Support\Menu::for($user);
    $byPermission = \App\Support\Menu::byPermission($menus);
    $fundsAccount = \App\Models\Company\Setting::get('funds_account_id', 18);
    $boxes = \App\Models\Company\Account::where('is_group', false)
        ->where('tree_code', 'like', \App\Models\Company\Account::whereKey($fundsAccount)->value('tree_code').'.%')
        ->orderBy('tree_code')->limit(6)->get(['id', 'name', 'balance']);
    $toolbar = [
        ['card.account', '#F39C12', 'M4 6h16v12H4zM8 10h8M8 14h5'],
        ['invoice.design.1', '#27AE60', 'M3 4h2l2.5 11h10L20 8H7M9 19h.01M17 19h.01'],
        ['entry.cash_day', '#E67E22', 'M3 7h18v10H3zM12 12h.01M7 12h.01M17 12h.01'],
        ['report.account_statement', '#2E86C1', 'M6 3h9l4 4v14H6zM9 12h7M9 16h7M9 8h3'],
        ['report.stock', '#16A085', 'M9 11l3 3 8-8M20 12v7H4V5h11'],
        ['report.item_movement', '#5D6D7E', 'M4 19V5M4 19h16M8 15l4-4 3 3 5-6'],
        ['report.items_tree', '#C0392B', 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z'],
        ['pos.cashier', '#2471A3', 'M5 4h14v8H5zM3 16h18v4H3zM8 8h8'],
        ['restaurant.tables', '#7D3C98', 'M4 10h16M6 10v8M18 10v8M8 6h8'],
    ];
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'HazFat ERP' }} - {{ $current->name() }} {{ $current->fiscalYear() }}</title>
    <link rel="stylesheet" href="{{ asset('css/hazfat.css') }}">
    @livewireStyles
</head>
<body>
<div class="hz-app">
    <div class="hz-caption">
        <span>HazFat ERP للمحاسبة - {{ $current->name() }} {{ $current->fiscalYear() }} - {{ $user->name }}</span>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="hz-btn">تسجيل الخروج</button>
        </form>
    </div>

    <nav class="hz-menubar" aria-label="القائمة الرئيسية">
        <a href="{{ route('home') }}" class="hz-menu" style="padding: 4px 9px; color: inherit; text-decoration: none; font-size: 13px;">الرئيسية</a>
        @foreach ($menus as $title => $items)
            <div class="hz-menu">
                <button type="button" aria-haspopup="true">{{ $title }}</button>
                <ul>
                    @foreach ($items as $item)
                        <li>
                            @if ($item['enabled'])
                                <a href="{{ $item['url'] }}" @if ($item['shortcut']) data-shortcut="{{ $item['shortcut'] }}" @endif>
                                    <span style="padding:0;color:inherit;cursor:inherit">{{ $item['label'] }}</span>
                                    @if ($item['shortcut'])<kbd>{{ $item['shortcut'] }}</kbd>@endif
                                </a>
                            @else
                                <span title="تُنفَّذ في المرحلة {{ $item['phase'] }}">
                                    {{ $item['label'] }}
                                    <small>المرحلة {{ $item['phase'] }}</small>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="hz-toolbar" aria-label="شريط الأدوات">
        @foreach ($toolbar as [$perm, $color, $path])
            @isset($byPermission[$perm])
                @php($item = $byPermission[$perm])
                <a class="hz-tool" style="background: {{ $color }}" href="{{ $item['url'] ?? '#' }}"
                   aria-label="{{ $item['label'] }}" title="{{ $item['label'] }}" @unless ($item['enabled']) aria-disabled="true" @endunless>
                    <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}"/></svg>
                </a>
            @endisset
        @endforeach
    </div>

    <div class="hz-body">
        @isset($shortcuts)
            {{ $shortcuts }}
        @endisset

        <main class="hz-main">
            {{ $slot }}
        </main>

        <aside class="hz-side" aria-label="معلومات">
            <div class="hz-logo">
                <div class="hz-logo-main"><b>HazFat</b><span>{{ now()->format('h:i') }} {{ now()->format('A') === 'AM' ? 'صباحاً' : 'مساءً' }}</span></div>
                <div class="hz-logo-mark" aria-hidden="true">H</div>
            </div>
            <div class="hz-date"><span>{{ now()->locale('ar')->dayName }}</span><span>{{ now()->format('d/m/Y') }}</span></div>
            <div class="hz-info">
                @forelse ($boxes as $box)
                    <div><span>{{ $box->name }}</span><strong>{{ \App\Support\Format::money($box->balance) }}</strong></div>
                @empty
                    <div><span>لا توجد صناديق بعد</span></div>
                @endforelse
            </div>
        </aside>
    </div>
</div>
<script src="{{ asset('js/hazfat.js') }}"></script>
@livewireScripts
</body>
</html>
