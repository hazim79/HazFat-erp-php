<section class="hz-window" aria-labelledby="tr-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="tr-title">نقل حركة من والى فرع شركة آخر - {{ app(\App\Support\CurrentCompany::class)->year->db_name }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        <div class="hz-tabs" role="tablist">
            <button type="button" role="tab" @class(['active' => $tab === 'out']) aria-selected="{{ $tab === 'out' ? 'true' : 'false' }}" wire:click="$set('tab', 'out')">تصدير الحركة إلى ملف</button>
            <button type="button" role="tab" @class(['active' => $tab === 'in']) aria-selected="{{ $tab === 'in' ? 'true' : 'false' }}" wire:click="$set('tab', 'in')">استيراد حركة فرع آخر</button>
        </div>
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif

        @if ($tab === 'out')
            <div class="hz-group" wire:key="tr-out">
                <h2>تصدير الحركة</h2>
                <p style="margin: 0 0 8px; font-size: 13px;">تُصدَّر الفواتير والقيود اليدوية في الفترة إلى ملف مضغوط، ومعها بطاقات الحسابات والمواد التي تستعملها. قيود الفواتير لا تُصدَّر لأن الفرع الآخر يرحّلها من الفواتير نفسها، وتسديد الورقة يُصدَّر في فترة تسديده ولو صُدِّرت الورقة قبلها، والحركات التي استُوردت من فرع آخر لا تُعاد.</p>
                <div class="hz-fields" style="--cols: 3">
                    <label class="hz-field"><span>من تاريخ</span><input type="date" wire:model="out.from"></label>
                    <label class="hz-field"><span>إلى تاريخ</span><input type="date" wire:model="out.to"></label>
                    <label class="hz-field"><span>المستودع</span>
                        <select wire:model="out.store_id"><option value="">كل المستودعات</option>
                            @foreach ($stores as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select></label>
                </div>
                <div style="display: grid; gap: 4px; margin-top: 8px;">
                    <label><input type="checkbox" wire:model="out.invoices"> الفواتير والمستندات المخزنية</label>
                    <label><input type="checkbox" wire:model="out.journals"> القيود والسندات اليدوية وأوراق القبض والدفع وتسديداتها</label>
                    <label><input type="checkbox" wire:model="out.opening"> مع أرصدة بداية المدة (قيد البداية ومستندات أرصدة البداية)</label>
                    <label><input type="checkbox" wire:model="out.only_new"> الحركات التي لم تُصدَّر من قبل فقط</label>
                </div>
                <div style="margin-top: 8px;"><button type="button" class="hz-btn primary" wire:click="export" wire:loading.attr="disabled" data-key="F5">F5 تصدير</button></div>
            </div>
        @else
            <div class="hz-group" wire:key="tr-in">
                <h2>استيراد ملف فرع آخر</h2>
                <p style="margin: 0 0 8px; font-size: 13px;">تُحفظ الفواتير والقيود هنا بأرقام هذه القاعدة، ويُرحَّل كل منها وتُحسب كلفته كأنه أُدخل هنا. المستند الذي استُورد سابقاً لا يتكرر.</p>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>ملف النقل (.zip)</span><input type="file" wire:model="upload" accept=".zip"></label>
                    <label style="align-self: end;"><input type="checkbox" wire:model="createCards"> إنشاء الحسابات والمواد والمستودعات الناقصة من بيانات الملف</label>
                </div>
                <div wire:loading wire:target="upload" style="font-size: 13px;">جارٍ قراءة الملف...</div>
                @error('upload')<div class="hz-error">{{ $message }}</div>@enderror
            </div>

            @if ($preview)
                <div class="hz-group" wire:key="tr-preview">
                    <h2>محتوى الملف</h2>
                    <table class="hz-table"><tbody>
                        <tr><td class="start">الفرع المصدر</td><td class="start">{{ $preview['source']['name'] ?? '' }} ({{ $preview['source']['db'] }})</td></tr>
                        <tr><td class="start">الفترة</td><td class="start">{{ $preview['source']['from'] ?? '' }} — {{ $preview['source']['to'] ?? '' }}</td></tr>
                        <tr><td class="start">الفواتير / القيود / سندات الديون / التسديدات</td><td class="start">{{ $preview['invoices'] }} / {{ $preview['journals'] }} / {{ $preview['papers'] }} / {{ $preview['settles'] }}</td></tr>
                        <tr><td class="start">استُورد منها سابقاً (لن يتكرر)</td><td class="start">{{ $preview['already'] }}</td></tr>
                        @if ($preview['outside_year'])<tr><td class="start">خارج السنة المالية لهذه القاعدة (لن تُستورد)</td><td class="start">{{ $preview['outside_year'] }}</td></tr>@endif
                    </tbody></table>
                    @if ($preview['same_db'])<p class="hz-note err" style="margin: 8px 0 0;">هذا الملف صُدِّر من هذه القاعدة نفسها.</p>@endif
                    @if ($preview['missing'])
                        <p class="hz-note warn" style="margin: 8px 0 0;">بطاقات غير موجودة هنا ({{ count($preview['missing']) }}): {{ implode('، ', array_slice($preview['missing'], 0, 20)) }}{{ count($preview['missing']) > 20 ? '...' : '' }}.
                            {{ $createCards ? 'ستُنشأ من بيانات الملف.' : 'المستندات التي تستعملها لن تُستورد.' }}</p>
                    @endif
                    @if ($preview['different'])
                        <p class="hz-note warn" style="margin: 8px 0 0;">أرقام بأسماء مختلفة عن الفرع، تأكد أن الدليل واحد قبل الاستيراد: {{ implode('؛ ', array_slice($preview['different'], 0, 10)) }}{{ count($preview['different']) > 10 ? '...' : '' }}</p>
                    @endif
                    @unless ($preview['same_db'])
                        <div style="margin-top: 8px;"><button type="button" class="hz-btn primary" wire:click="import" wire:loading.attr="disabled" data-key="F5">F5 استيراد</button>
                            <span wire:loading wire:target="import" style="font-size: 13px;">جارٍ الاستيراد...</span></div>
                    @endunless
                </div>
            @endif

            @if ($result)
                <div class="hz-group" role="status" wire:key="tr-result">
                    <h2>نتيجة الاستيراد</h2>
                    <p style="margin: 0; font-size: 13px;">استُوردت {{ $result['invoices'] }} فاتورة و{{ $result['journals'] }} قيداً و{{ $result['papers'] }} سند دين و{{ $result['settles'] }} تسديداً،
                        وتُخطّي {{ $result['skipped'] }} مستنداً مستورداً سابقاً{{ $result['created_cards'] ? '، وأُنشئت '.$result['created_cards'].' بطاقة' : '' }}.</p>
                    @if ($result['errors'])
                        <p class="hz-note err" style="margin: 8px 0 4px;">مستندات لم تُستورد ({{ count($result['errors']) }})، صحّح السبب ثم استورد الملف نفسه ثانية فيُستورد الباقي فقط:</p>
                        <ul style="margin: 0; padding-inline-start: 18px; font-size: 13px;">@foreach ($result['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                    @endif
                </div>
            @endif
        @endif

        <div class="hz-group hz-table-wrap">
            <h2>سجل النقل</h2>
            <table class="hz-table">
                <thead><tr><th>التاريخ</th><th>العملية</th><th class="start">الملف</th><th class="start">الفرع</th><th>الفترة</th><th>العدد</th></tr></thead>
                <tbody>
                @forelse ($log as $l)
                    @php $c = json_decode((string) $l->counts, true) ?: []; @endphp
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('Y/m/d H:i') }}</td>
                        <td>{{ $l->direction === 'out' ? 'تصدير' : 'استيراد' }}</td>
                        <td class="start" dir="ltr">
                            @if ($l->direction === 'out')<a href="{{ route('tools.transfer.download', ['file' => $l->file_name]) }}">{{ $l->file_name }}</a>@else{{ $l->file_name }}@endif
                        </td>
                        <td class="start">{{ $l->source_name }}</td>
                        <td>{{ $l->from_date }} — {{ $l->to_date }}</td>
                        <td>{{ ($c['invoices'] ?? 0) }} فاتورة، {{ ($c['journals'] ?? 0) }} قيد، {{ ($c['papers'] ?? 0) + ($c['settles'] ?? 0) }} سند دين وتسديد{{ ! empty($c['errors']) ? '، '.$c['errors'].' خطأ' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">لا يوجد نقل بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
