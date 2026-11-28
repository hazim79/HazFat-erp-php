<section class="hz-window" aria-labelledby="rotate-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="rotate-title">تدوير الميزانية - {{ $year->company->name }} {{ $year->fiscal_year }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif

        @if ($result)
            <div class="hz-group" role="status">
                <h2>تم تدوير الميزانية</h2>
                <table class="hz-table">
                    <tbody>
                    @foreach ($result['rows'] as [$label, $value])
                        <tr><td class="start">{{ $label }}</td><td class="start">{{ $value }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <form method="POST" action="{{ route('switch_year', ['year' => $result['year_id']]) }}" style="margin-top: 8px;">
                    @csrf
                    <button type="submit" class="hz-btn primary">الانتقال إلى السنة {{ $year->fiscal_year + 1 }}</button>
                </form>
            </div>
        @endif

        <div class="hz-group">
            <h2>السنة الجديدة</h2>
            @if ($target)
                <p class="hz-note warn" style="margin: 0;">
                    السنة {{ $target->fiscal_year }} موجودة ({{ $target->db_name }}). التدوير الآن لا ينسخ البطاقات ثانية، بل يحذف قيد أرصدة البداية
                    ومستندات أول المدة التي ولّدها التدوير السابق ويولّدها من جديد بأرصدة هذه السنة. الحركات المدخلة في السنة الجديدة لا تتأثر.
                </p>
                @if ($stale)
                    <p class="hz-note err" style="margin: 6px 0 0;">عُدّلت حركات في هذه السنة بعد آخر تدوير ({{ $stale }})، فأرصدة البداية في السنة {{ $target->fiscal_year }} تحتاج إعادة التدوير.</p>
                @endif
            @else
                <p style="margin: 0; font-size: 13px;">
                    تُنشأ قاعدة السنة {{ $year->fiscal_year + 1 }}، وتُنقل إليها كل البطاقات والإعدادات والصلاحيات، ثم يُولَّد قيد أرصدة بداية المدة لحسابات الميزانية،
                    ومستند أرصدة بداية لكل مستودع بكميات آخر المدة. تبقى قاعدة هذه السنة كما هي للرجوع إليها.
                </p>
            @endif
        </div>

        <div class="hz-group">
            <h2>خيارات التدوير</h2>
            <x-accounts-datalist :names="$accountNames" />
            <div class="hz-fields" style="--cols: 2">
                <label class="hz-field"><span>تاريخ نهاية الدورة السابقة</span><input type="date" wire:model="o.end_date"></label>
                <label class="hz-field"><span>أسعار المواد</span>
                    <select wire:model="o.price_basis">
                        @foreach ($bases as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <x-account-field label="رقم حساب المواد الجاهزة للبيع" model="o.items_account_id" :names="$accountNames" :value="$o['items_account_id']" />
                <x-account-field label="رقم حساب الأرباح المدورة" model="o.retained_account_id" :names="$accountNames" :value="$o['retained_account_id']" />
            </div>
            <div class="hz-checks" style="display: grid; gap: 4px; margin-top: 8px;">
                <label><input type="checkbox" wire:model="o.exclude_empty_accounts"> استبعاد الحسابات ذات الرصيد الفارغ (التي لا يستعملها أي إعداد)</label>
                <label><input type="checkbox" wire:model="o.exclude_empty_items"> استبعاد المواد ذات الرصيد الفارغ</label>
                <label><input type="checkbox" wire:model="o.carry_papers"> نقل أوراق القبض والدفع غير المسددة</label>
                <label><input type="checkbox" wire:model="o.close_previous"> إغلاق هذه السنة بعد التدوير (لا يعدّل فيها إلا مدير النظام)</label>
            </div>
            <p style="margin: 8px 0 0; font-size: 12px; color: var(--hz-label);">
                رصيد حساب المواد يحل محله قيمة بضاعة آخر المدة بالسعر المختار، وحسابات التشغيل والمتاجرة والأرباح والخسائر لا تُنقل، ويذهب فرقها (ربح السنة أو خسارتها) إلى حساب الأرباح المدورة.
            </p>
        </div>

        @perm('settings.rotate')
            <div class="hz-group">
                <h2>التنفيذ</h2>
                <p class="hz-note warn" style="margin: 0 0 8px;">خذ نسخة احتياطية قبل التدوير.</p>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>اكتب السنة الجديدة للتأكيد</span><input type="text" inputmode="numeric" wire:model="confirm" placeholder="{{ $year->fiscal_year + 1 }}"></label>
                    <div><button type="button" class="hz-btn primary" wire:click="run" wire:loading.attr="disabled" data-key="F5">F5 تنفيذ التدوير</button>
                        <span wire:loading wire:target="run" style="font-size: 13px;">جارٍ التدوير...</span></div>
                </div>
            </div>
        @endperm
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
