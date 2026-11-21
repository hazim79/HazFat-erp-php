<div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-start;">
    <nav class="hz-shortcuts" aria-label="اختصارات سطح المكتب">
        @foreach ($shortcuts as $item)
            @if ($item['enabled'])
                <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
            @else
                <span title="تُنفَّذ في المرحلة {{ $item['phase'] }}">{{ $item['label'] }}</span>
            @endif
        @endforeach
    </nav>
    <section class="hz-splash" aria-label="الشاشة الافتتاحية" style="flex: 999 1 480px; min-width: 0;">
        <div class="hz-splash-logo" aria-hidden="true">
            <div class="mark">H</div>
            <div class="name">HazFat</div>
        </div>
        <div class="hz-splash-sub">للمحاسبة و المستودعات</div>
        <div style="color: #4B8A1E; font-size: 17px;">سهولة <span style="color: #2A7AB8;">ودقة</span></div>
    </section>
</div>
