@php $sel = $selected !== null ? ($elements[$selected] ?? null) : null; @endphp
<section class="hz-window" aria-labelledby="pd-title" style="max-width: none;">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="pd-title">مصمم الطباعة</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

        <div class="hz-group">
            <div class="hz-fields" style="--cols: 4;">
                <label class="hz-field"><span>التصميم</span>
                    <select wire:change="open($event.target.value)" aria-label="فتح تصميم">
                        <option value="">— جديد —</option>
                        @foreach ($templates as $t)<option value="{{ $t->id }}" @selected($templateId === $t->id)>{{ \App\Models\Company\PrintTemplate::DOC_TYPES[$t->doc_type] }}: {{ $t->name }}{{ $t->is_active ? ' ✓' : '' }}</option>@endforeach
                    </select>
                </label>
                <label class="hz-field"><span>اسم التصميم</span><input type="text" wire:model="form.name"></label>
                <label class="hz-field"><span>المستند</span>
                    <select wire:model="form.doc_type" wire:change="newTemplate($event.target.value)" @disabled($templateId)>
                        @foreach (\App\Models\Company\PrintTemplate::DOC_TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </label>
                @if ($form['doc_type'] === 'invoice')
                    <label class="hz-field"><span>لتصميم فواتير</span>
                        <select wire:model="form.invoice_type_id"><option value="">كل التصاميم</option>@foreach ($designs as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                    </label>
                @endif
                <label class="hz-field"><span>عرض الورقة (ملم)</span><input type="number" step="any" wire:model.live.blur="form.width_mm"></label>
                <label class="hz-field"><span>ارتفاع الورقة (ملم)</span><input type="number" step="any" wire:model.live.blur="form.height_mm"></label>
                <div class="hz-field"><span>قياسات جاهزة</span>
                    <span style="display: flex; gap: 6px;">
                        <button type="button" class="hz-btn" wire:click="$set('form.width_mm', 210); $set('form.height_mm', 297)">A4</button>
                        <button type="button" class="hz-btn" wire:click="$set('form.width_mm', 210); $set('form.height_mm', 148)">A5 أفقي</button>
                        <button type="button" class="hz-btn" wire:click="$set('form.width_mm', 148); $set('form.height_mm', 210)">A5</button>
                        <button type="button" class="hz-btn" wire:click="$set('form.width_mm', 80); $set('form.height_mm', 200)">80 ملم</button>
                    </span>
                </div>
                <label class="hz-check"><input type="checkbox" wire:model="form.is_active"> التصميم الفعّال عند الطباعة</label>
            </div>
        </div>

        <div class="pd-layout">
            <div class="pd-stage">
                <div class="pd-tools" role="toolbar" aria-label="إضافة عنصر">
                    @foreach ($kinds as $k => $label)<button type="button" class="hz-btn" wire:click="addElement('{{ $k }}')">+ {{ $label }}</button>@endforeach
                    <label class="hz-field" style="width: auto;"><span style="min-width: 0;">التكبير</span>
                        <select wire:model.live="zoom" aria-label="تكبير الورقة"><option value="2.2">60%</option><option value="3">80%</option><option value="3.78">100%</option><option value="4.5">120%</option></select>
                    </label>
                    <span class="pd-hint">اسحب العنصر لتحريكه، واسحب الزاوية السفلى لتكبيره، والأسهم تحرك المختار نصف ملم (مع Shift خمسة).</span>
                </div>
                <div class="pd-scroll">
                    <div class="pd-canvas" tabindex="0" aria-label="الورقة" data-w="{{ (float) $form['width_mm'] }}" data-sel="{{ $selected ?? '' }}"
                         style="width: {{ (float) $form['width_mm'] * $zoom }}px; height: {{ (float) $form['height_mm'] * $zoom }}px;" wire:click.self="select(null)">
                        @foreach ($elements as $i => $el)
                            <x-print-element :el="$el" :scale="$zoom" :values="$samples" :rows="[array_map(fn ($c) => '«'.$c.'»', $columns), []]"
                                wire:key="pe-{{ $i }}-{{ md5(json_encode($el)) }}" role="button" tabindex="-1"
                                aria-label="{{ $kinds[$el['kind']] }} {{ $el['kind'] === 'field' ? ($fields[$el['field']] ?? '') : $el['text'] }}"
                                data-i="{{ $i }}" data-x="{{ $el['x'] }}" data-y="{{ $el['y'] }}" data-w="{{ $el['w'] }}" data-h="{{ $el['h'] }}"
                                @class(['pd-el', 'pd-selected' => $selected === $i])>
                                <span class="pd-handle" aria-hidden="true"></span>
                            </x-print-element>
                        @endforeach
                    </div>
                </div>
            </div>

            <aside class="pd-props hz-group" aria-label="خصائص العنصر">
                @if ($sel)
                    <h2>{{ $kinds[$sel['kind']] }}</h2>
                    <div class="hz-fields" style="--cols: 1;">
                        @if ($sel['kind'] === 'field')
                            <label class="hz-field"><span>الحقل</span>
                                <select wire:model.live="elements.{{ $selected }}.field">@foreach ($fields as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                            </label>
                        @elseif ($sel['kind'] === 'text')
                            <label class="hz-field"><span>النص</span><input type="text" wire:model.live.blur="elements.{{ $selected }}.text"></label>
                        @endif
                    </div>
                    <div class="hz-fields pd-num" style="--cols: 2; margin-top: 8px;">
                        <label class="hz-field"><span>من اليمين</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.x"></label>
                        <label class="hz-field"><span>من الأعلى</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.y"></label>
                        <label class="hz-field"><span>العرض</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.w"></label>
                        <label class="hz-field"><span>الارتفاع</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.h"></label>
                        @unless (in_array($sel['kind'], ['line', 'box'], true))
                            <label class="hz-field"><span>حجم الخط</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.size"></label>
                            <label class="hz-field"><span>المحاذاة</span>
                                <select wire:model.live="elements.{{ $selected }}.align"><option value="right">يمين</option><option value="center">وسط</option><option value="left">يسار</option></select>
                            </label>
                            <label class="hz-check"><input type="checkbox" wire:model.live="elements.{{ $selected }}.bold"> عريض</label>
                        @endunless
                        @unless ($sel['kind'] === 'line')
                            <label class="hz-check"><input type="checkbox" wire:model.live="elements.{{ $selected }}.border"> إطار</label>
                        @endunless
                        @if ($sel['kind'] === 'table')
                            <label class="hz-field"><span>ارتفاع السطر</span><input type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.row_h"></label>
                            <label class="hz-check"><input type="checkbox" wire:model.live="elements.{{ $selected }}.header"> عناوين الأعمدة</label>
                        @endif
                    </div>
                    @if ($sel['kind'] === 'table')
                        <table class="hz-table" style="margin-top: 8px;">
                            <thead><tr><th>العمود</th><th>العنوان</th><th>العرض</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($sel['columns'] ?? [] as $c => $col)
                                    <tr wire:key="col-{{ $selected }}-{{ $c }}">
                                        <td><select class="hz-cell" wire:model.live="elements.{{ $selected }}.columns.{{ $c }}.key" aria-label="العمود {{ $c + 1 }}">@foreach ($columns as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                                        <td><input class="hz-cell" type="text" wire:model.live.blur="elements.{{ $selected }}.columns.{{ $c }}.title" aria-label="عنوان العمود {{ $c + 1 }}"></td>
                                        <td><input class="hz-cell" type="number" step="0.5" wire:model.live.blur="elements.{{ $selected }}.columns.{{ $c }}.w" aria-label="عرض العمود {{ $c + 1 }}" style="min-width: 50px;"></td>
                                        <td><button type="button" class="hz-row-del" wire:click="removeColumn({{ $c }})" aria-label="حذف العمود {{ $c + 1 }}">×</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="hz-totals"><button type="button" class="hz-btn" wire:click="addColumn">إضافة عمود</button>
                            <span>مجموع العرض: <strong>{{ array_sum(array_column($sel['columns'] ?? [], 'w')) }}</strong> من {{ $sel['w'] }} ملم</span></div>
                    @endif
                    <div style="display: flex; gap: 6px; margin-top: 10px;">
                        <button type="button" class="hz-btn" wire:click="duplicateSelected">نسخ العنصر</button>
                        <button type="button" class="hz-btn" wire:click="removeSelected">حذف العنصر</button>
                    </div>
                @else
                    <p style="font-size: 13px;">اختر عنصراً من الورقة لتعديل خصائصه، أو أضف عنصراً جديداً.</p>
                    <p style="font-size: 13px;">عدد العناصر: {{ count($elements) }}</p>
                @endif
            </aside>
        </div>
    </div>
    <div class="hz-actions">
        <button type="button" data-key="F5" wire:click="save">F5 حفظ التصميم</button>
        @if ($templateId)<a href="{{ route('print.preview_template', ['id' => $templateId]) }}" target="_blank">معاينة بآخر مستند</a>@endif
        <button type="button" wire:click="resetElements" wire:confirm="إعادة التصميم إلى تصميم البداية؟">تصميم البداية</button>
        <button type="button" wire:click="deleteTemplate" wire:confirm="حذف هذا التصميم؟" @disabled(! $templateId)>حذف التصميم</button>
        <a href="{{ route('settings.print') }}">إعدادات الطباعة</a>
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>

@script
<script>
    // السحب والتكبير بالفأرة: الموقع من اليمين والأعلى بالمليمتر
    const canvas = () => $wire.$el.querySelector('.pd-canvas');
    $wire.$el.addEventListener('pointerdown', (e) => {
        const el = e.target.closest('.pd-el');
        if (!el || e.button !== 0) return;
        const c = canvas();
        const scale = c.getBoundingClientRect().width / parseFloat(c.dataset.w);
        const resize = e.target.classList.contains('pd-handle');
        const start = { x: e.clientX, y: e.clientY, r: +el.dataset.x, t: +el.dataset.y, w: +el.dataset.w, h: +el.dataset.h };
        const cur = { ...start };
        el.setPointerCapture(e.pointerId);
        e.preventDefault();
        const move = (ev) => {
            const dx = (ev.clientX - start.x) / scale, dy = (ev.clientY - start.y) / scale;
            if (resize) {
                cur.w = Math.max(1, start.w - dx); cur.h = Math.max(0.5, start.h + dy);
                el.style.width = cur.w * scale + 'px'; el.style.height = cur.h * scale + 'px';
            } else {
                cur.r = start.r - dx; cur.t = start.t + dy;
                el.style.right = cur.r * scale + 'px'; el.style.top = cur.t * scale + 'px';
            }
        };
        const up = (ev) => {
            el.removeEventListener('pointermove', move);
            el.removeEventListener('pointerup', up);
            const moved = Math.abs(ev.clientX - start.x) + Math.abs(ev.clientY - start.y) > 2;
            moved ? $wire.moveElement(+el.dataset.i, cur.r, cur.t, cur.w, cur.h) : $wire.select(+el.dataset.i);
            canvas().focus();
        };
        el.addEventListener('pointermove', move);
        el.addEventListener('pointerup', up);
    });
    // الأسهم تحرك العنصر المختار
    $wire.$el.addEventListener('keydown', (e) => {
        const c = canvas();
        if (e.target !== c || c.dataset.sel === '' || !e.key.startsWith('Arrow')) return;
        const el = c.querySelector('.pd-el[data-i="' + c.dataset.sel + '"]');
        if (!el) return;
        e.preventDefault();
        const step = e.shiftKey ? 5 : 0.5;
        const d = { ArrowRight: [-step, 0], ArrowLeft: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
        $wire.moveElement(+el.dataset.i, +el.dataset.x + d[0], +el.dataset.y + d[1], +el.dataset.w, +el.dataset.h);
    });
</script>
@endscript
