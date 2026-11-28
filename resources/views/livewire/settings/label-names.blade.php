<section class="hz-window" aria-labelledby="labels-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="labels-title">تصميم مصطلحات البرنامج</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
            <div class="hz-group">
                <label class="hz-field"><span>بحث</span><input type="text" wire:model.live.debounce.300ms="filter" placeholder="جزء من المصطلح"></label>
            </div>
            @foreach ($groups as $title => $rows)
                <div class="hz-group hz-table-wrap">
                    <h2>{{ $title }}</h2>
                    <table class="hz-table">
                        <thead><tr><th class="start">المصطلح الأصلي</th><th class="start">التسمية الجديدة</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="lbl-{{ $row['key'] }}">
                                    <td class="start">{{ $row['default'] }}</td>
                                    <td class="start"><input type="text" wire:model="custom.{{ $row['key'] }}" aria-label="التسمية الجديدة لـ {{ $row['default'] }}" style="width: 100%; border: 0; border-bottom: 1px solid #8A8F98;"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5">F5 حفظ</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
