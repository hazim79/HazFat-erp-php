<section class="hz-window" aria-labelledby="imp-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="imp-title">الاستيراد من النظام المرجعي إلى {{ $db }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif

        @if ($result)
            <div class="hz-group" role="status">
                <h2>تم الاستيراد</h2>
                <table class="hz-table"><tbody>
                    @foreach ($result['counts'] as $label => $n)<tr><td class="start">{{ $label }}</td><td>{{ $n }}</td></tr>@endforeach
                    @if ($result['stock_value'])<tr><td class="start">قيمة بضاعة أول المدة</td><td>{{ \App\Support\Format::money($result['stock_value']) }}</td></tr>@endif
                </tbody></table>
                @foreach ($result['warnings'] as $w)<p class="hz-note warn" style="margin: 8px 0 0;">{{ $w }}</p>@endforeach
                <p style="margin: 8px 0 0; font-size: 13px;">راجع ميزان المراجعة ودليل المواد، ثم نفّذ "فحص سلامة البيانات" من صيانة الملفات.</p>
            </div>
        @endif

        <div class="hz-group">
            <h2>ملف قاعدة النظام المرجعي القديم (.mdf)</h2>
            <p style="margin: 0 0 6px; font-size: 13px;">يقرأ البرنامج الملف بنفسه وينقل بياناته إلى قاعدة MySQL، فلا يحتاج الخادم إلى أي برنامج آخر.</p>
            <p style="margin: 0 0 8px; font-size: 13px;">
                أغلق النظام المرجعي في الجهاز القديم، ثم انسخ ملف قاعدته، مثل <span dir="ltr">Ref062026.mdf</span>.
                الملف حتى 64 ميغابايت يُرفع من هنا. والأكبر منه انسخه إلى مجلد <span dir="ltr">import</span> بجانب ملف التشغيل <span dir="ltr">docker-compose.yml</span> على الخادم، فيظهر في القائمة.
            </p>
            <div class="hz-fields" style="--cols: 2">
                <label class="hz-field"><span>رفع الملف</span><input type="file" wire:model="upload" accept=".mdf"></label>
                <label class="hz-field"><span>أو ملف على الخادم</span>
                    <select wire:model.live="serverFile"><option value="">—</option>
                        @foreach ($files as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach
                    </select></label>
            </div>
            <div wire:loading wire:target="upload,serverFile" style="font-size: 13px;">جارٍ قراءة الملف...</div>
            @error('upload')<div class="hz-error">{{ $message }}</div>@enderror
        </div>

        @if ($summary)
            <div class="hz-group">
                <h2>محتوى الملف</h2>
                <table class="hz-table"><tbody>
                    @foreach ($summary as $label => $value)<tr><td class="start">{{ $label }}</td><td class="start">{{ $value }}</td></tr>@endforeach
                </tbody></table>
            </div>

            <div class="hz-group">
                <h2>ما يُستورد</h2>
                <x-accounts-datalist :names="$accountNames" />
                <div style="display: grid; gap: 4px;">
                    <label><input type="checkbox" wire:model="o.chart"> دليل الحسابات والعملات والمستودعات والمشاريع وأسماء الأسعار (يحل محل الدليل الحالي)</label>
                    <label><input type="checkbox" wire:model="o.items"> أصناف المواد والمواد ووحداتها وأسعارها وباركوداتها</label>
                    <label><input type="checkbox" wire:model="o.balances"> أرصدة الحسابات كقيد أرصدة بداية المدة (حسابات الميزانية)</label>
                    <label><input type="checkbox" wire:model="o.stock"> أرصدة المستودعات كمستندات أرصدة بداية</label>
                </div>
                <div class="hz-fields" style="--cols: 2; margin-top: 8px;">
                    <label class="hz-field"><span>سعر بضاعة أول المدة</span>
                        <select wire:model="o.price_basis">@foreach ($bases as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></label>
                    <label class="hz-field"><span>ح الأرباح المدورة (للفرق)</span>
                        <input type="text" inputmode="numeric" list="hz-accounts" wire:model="o.retained_account_id" placeholder="رقم الحساب بعد الاستيراد"></label>
                </div>
                <p style="margin: 6px 0 0; font-size: 12px; color: var(--hz-label);">
                    يُستورد إلى سنة بلا قيود ولا فواتير. أرصدة حسابات التشغيل والمتاجرة والأرباح والخسائر لا تُنقل، ويذهب فرقها إلى حساب الأرباح المدورة، كما في تدوير الميزانية.
                </p>
            </div>

            @perm('tools.import')
                <div class="hz-group">
                    <h2>التنفيذ</h2>
                    <div class="hz-fields" style="--cols: 2">
                        <label class="hz-field"><span>اكتب اسم القاعدة للتأكيد</span><input type="text" wire:model="confirm" placeholder="{{ $db }}" dir="ltr"></label>
                        <div><button type="button" class="hz-btn primary" wire:click="run" wire:loading.attr="disabled" data-key="F5">F5 تنفيذ الاستيراد</button>
                            <span wire:loading wire:target="run" style="font-size: 13px;">جارٍ الاستيراد...</span></div>
                    </div>
                </div>
            @endperm
        @endif
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
