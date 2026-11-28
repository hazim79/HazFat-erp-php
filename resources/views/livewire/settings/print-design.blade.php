<section class="hz-window" aria-labelledby="print-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="print-title">تصميم طباعة الفواتير والإيصالات</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
            @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            <div class="hz-group">
                <h2>الترويسة والتذييل</h2>
                <div class="hz-fields" style="--cols: 2;">
                    <label class="hz-field"><span>اسم الشركة</span><input type="text" wire:model="form.company_name"></label>
                    <label class="hz-field"><span>التذييل</span><input type="text" wire:model="form.footer"></label>
                    <label class="hz-field"><span>أسطر الترويسة</span><textarea rows="3" wire:model="form.header_lines" placeholder="العنوان&#10;الهاتف"></textarea></label>
                    <label class="hz-field"><span>التواقيع</span><input type="text" wire:model="form.signatures" placeholder="المستلم|المحاسب|المدير"></label>
                </div>
            </div>
            <div class="hz-group">
                <h2>الفواتير والإيصالات</h2>
                <div class="hz-fields">
                    <label class="hz-field"><span>ورق الفواتير</span><select wire:model="form.invoice_paper">@foreach ($papers as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                    <label class="hz-field"><span>ورق الإيصالات</span><select wire:model="form.voucher_paper">@foreach ($papers as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                    <label class="hz-field"><span>نسخ الإيصال</span><select wire:model="form.voucher_copies"><option value="1">نسخة واحدة</option><option value="2">طباعة نسختين من الايصالات</option></select></label>
                    <label class="hz-check"><input type="checkbox" wire:model="form.show_words"> كتابة المبلغ بالحروف</label>
                    <label class="hz-check"><input type="checkbox" wire:model="form.show_balance"> إظهار رصيد الحساب</label>
                </div>
            </div>
            <div class="hz-group">
                <h2>لصاقات الباركود</h2>
                <div class="hz-fields">
                    <label class="hz-field"><span>العرض (ملم)</span><input type="number" step="any" wire:model="form.label_width"></label>
                    <label class="hz-field"><span>الارتفاع (ملم)</span><input type="number" step="any" wire:model="form.label_height"></label>
                    <label class="hz-field"><span>عدد الأعمدة</span><input type="number" wire:model="form.label_columns"></label>
                    <label class="hz-field"><span>السعر المطبوع</span><select wire:model="form.label_price_level">@foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach</select></label>
                    <label class="hz-check"><input type="checkbox" wire:model="form.label_show_name"> اسم المادة</label>
                    <label class="hz-check"><input type="checkbox" wire:model="form.label_show_price"> السعر</label>
                    <label class="hz-check"><input type="checkbox" wire:model="form.label_show_company"> اسم الشركة</label>
                </div>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5">F5 حفظ</button>
            <a href="{{ route('settings.print_designer') }}">مصمم الطباعة</a>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
