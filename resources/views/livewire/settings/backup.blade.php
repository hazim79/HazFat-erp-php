<section class="hz-window" aria-labelledby="backup-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="backup-title">النسخ الاحتياطي واسترجاع البيانات - {{ $year->db_name }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif

        <div class="hz-group">
            <h2>حفظ نسخة احتياطية من المعلومات</h2>
            <p style="margin: 0 0 8px; font-size: 13px;">تُحفظ النسخة مضغوطة باسم التاريخ والوقت. إن كنت تريد نسخها أيضاً إلى موقع خارجي (قرص آخر أو مسار على الشبكة) فاكتب المسار الكامل له على الخادم.</p>
            <div class="hz-fields" style="--cols: 2">
                <label class="hz-field"><span>موقع النسخ الخارجي</span><input type="text" wire:model="externalPath" style="direction: ltr;"></label>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="hz-btn" wire:click="saveExternalPath">حفظ الموقع</button>
                    @perm('settings.backup')
                        <button type="button" class="hz-btn primary" wire:click="backup" wire:loading.attr="disabled" data-key="F5">F5 تنفيذ النسخ</button>
                    @endperm
                </div>
            </div>
            @error('externalPath')<div class="hz-error">{{ $message }}</div>@enderror
        </div>

        <div class="hz-group hz-table-wrap">
            <h2>النسخ المحفوظة</h2>
            <table class="hz-table">
                <thead><tr><th></th><th class="start">الملف</th><th>التاريخ</th><th>الحجم</th></tr></thead>
                <tbody>
                @forelse ($files as $f)
                    <tr @class(['selected' => $restoreFile === $f['name']])>
                        <td><input type="radio" name="restore" value="{{ $f['name'] }}" wire:model.live="restoreFile" aria-label="اختيار {{ $f['name'] }}"></td>
                        <td class="start" style="direction: ltr;">{{ $f['name'] }}</td>
                        <td>{{ date('Y/m/d H:i', $f['time']) }}</td>
                        <td>{{ number_format($f['size'] / 1024, 0, '.', "'") }} KB</td>
                    </tr>
                @empty
                    <tr><td colspan="4">لا توجد نسخ بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @perm('settings.restore')
            <div class="hz-group">
                <h2>استرجاع المعلومات من النسخ الاحتياطي</h2>
                <p class="hz-note warn" style="margin: 0 0 8px;">انتبه جيداً: الاسترجاع يستبدل كل بيانات هذه السنة بمحتوى النسخة، وتُحذف كل البيانات المدخلة بعدها.</p>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>اكتب اسم القاعدة للتأكيد</span><input type="text" wire:model="confirmName" placeholder="{{ $year->db_name }}" style="direction: ltr;"></label>
                    <div><button type="button" class="hz-btn" wire:click="restore" wire:loading.attr="disabled" @disabled(! $restoreFile)>استرجاع النسخة المحددة</button></div>
                </div>
            </div>
        @endperm
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
