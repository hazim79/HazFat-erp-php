<section class="hz-window" aria-labelledby="maint-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="maint-title">صيانة الملفات - {{ app(\App\Support\CurrentCompany::class)->year->db_name }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <p class="hz-note warn" style="margin: 0 0 8px;">يُفضَّل تنفيذ الصيانة والمستخدمون الآخرون خارج البرنامج، وبعد أخذ نسخة احتياطية.</p>

        <div class="hz-group">
            <h2>إعادة البناء</h2>
            <table class="hz-table">
                <tbody>
                <tr><td class="start">إعادة بناء أرصدة الحسابات من القيود</td><td><button type="button" class="hz-btn" wire:click="runTask('balances')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start">إعادة احتساب الكلفة الوسطية وأرصدة المستودعات من كل الحركات</td><td><button type="button" class="hz-btn" wire:click="runTask('costs')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start">إعادة ترتيب شجرة الحسابات وأصناف المواد</td><td><button type="button" class="hz-btn" wire:click="runTask('trees')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start">إعادة ترحيل قيود كل الفواتير (صيانة الفواتير)</td><td><button type="button" class="hz-btn" wire:click="runTask('repost')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start">صيانة فواتير يومية: إعادة ترحيل فواتير يوم <input type="date" wire:model="date" aria-label="اليوم" style="margin-inline-start: 6px;"></td>
                    <td><button type="button" class="hz-btn" wire:click="runTask('repostDay')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start">تحديث بنية قاعدة البيانات وجداول التدقيق والصلاحيات</td><td><button type="button" class="hz-btn" wire:click="runTask('structure')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                <tr><td class="start"><strong>الصيانة الكاملة</strong> (كل ما سبق بالترتيب)</td><td><button type="button" class="hz-btn primary" wire:click="runTask('all')" wire:loading.attr="disabled">تنفيذ</button></td></tr>
                </tbody>
            </table>
            <div wire:loading style="font-size: 13px; margin-top: 6px;">جارٍ التنفيذ...</div>
        </div>

        <div class="hz-group">
            <h2>فحص سلامة البيانات</h2>
            <button type="button" class="hz-btn" wire:click="check" wire:loading.attr="disabled">فحص</button>
            @if ($problems !== null)
                @if (! $problems)
                    <div class="hz-note ok" role="status" style="margin-top: 8px;">لا توجد مشكلات: القيود متوازنة، والأرصدة مطابقة، والفواتير مرحّلة.</div>
                @else
                    <table class="hz-table" style="margin-top: 8px;">
                        <thead><tr><th class="start">المشكلة</th><th class="start">التفاصيل</th></tr></thead>
                        <tbody>@foreach ($problems as [$what, $detail])<tr><td class="start">{{ $what }}</td><td class="start">{{ $detail }}</td></tr>@endforeach</tbody>
                    </table>
                @endif
            @endif
        </div>

        @if ($log)
            <div class="hz-group" role="status">
                <h2>ما نُفّذ</h2>
                <ul style="margin: 0; padding-inline-start: 18px; font-size: 13px;">@foreach ($log as $line)<li>{{ $line }}</li>@endforeach</ul>
            </div>
        @endif
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
