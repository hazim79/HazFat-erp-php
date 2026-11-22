<section class="hz-window" aria-labelledby="help-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="help-title">دليل المستخدم</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body hz-help">
        <nav class="hz-help-toc" aria-label="فهرس الدليل">
            <ul>
                @foreach ($toc as $t)
                    <li @class(['sub' => $t['level'] === 'h3'])><a href="#{{ $t['id'] }}">{{ $t['title'] }}</a></li>
                @endforeach
            </ul>
        </nav>
        <article class="hz-help-body">{!! $html !!}</article>
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
