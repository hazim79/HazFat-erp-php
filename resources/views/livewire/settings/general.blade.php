<section class="hz-window" aria-labelledby="general-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="general-title">تصميم ثوابت عامة</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
            @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

            <div class="hz-group">
                <h2>تصميم تسمية أسعار المواد</h2>
                <div class="hz-fields" style="--cols: 5">
                    @foreach (range(0, 4) as $i)
                        <label class="hz-field"><span style="min-width: 70px;">السعر {{ $i + 1 }}</span><input type="text" wire:model="s.price_names.{{ $i }}"></label>
                    @endforeach
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 8px;">
                <div class="hz-group">
                    <h2>تسمية شروحات المواد</h2>
                    <div class="hz-fields" style="--cols: 2">
                        @foreach (range(0, 3) as $i)
                            <label class="hz-field"><span style="min-width: 60px;">الشرح {{ $i + 1 }}</span><input type="text" wire:model="s.item_tag_names.{{ $i }}"></label>
                        @endforeach
                    </div>
                </div>
                <div class="hz-group">
                    <h2>تسمية شروحات الحسابات</h2>
                    <div class="hz-fields" style="--cols: 2">
                        @foreach (range(0, 3) as $i)
                            <label class="hz-field"><span style="min-width: 60px;">الشرح {{ $i + 1 }}</span><input type="text" wire:model="s.account_tag_names.{{ $i }}"></label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="hz-group">
                <h2>القيم الافتراضية</h2>
                <div class="hz-fields" style="--cols: 2">
                    @foreach (['default_cash_account_id' => 'حساب الصندوق', 'funds_account_id' => 'حساب الأموال', 'items_account_id' => 'حساب المواد', 'papers_account_id' => 'ح أوراق القبض والدفع'] as $key => $label)
                        <label class="hz-field"><span>{{ $label }}</span>
                            <select wire:model="s.{{ $key }}">
                                <option value="">—</option>
                                @foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="hz-group">
                <h2>الفترة المحاسبية والربح والضريبة</h2>
                <div class="hz-fields" style="--cols: 3">
                    <label class="hz-field"><span>بدء الفترة المحاسبية</span><input type="date" wire:model="s.period_start"></label>
                    <label class="hz-field"><span>انتهاء الفترة المحاسبية</span><input type="date" wire:model="s.period_end"></label>
                    <label class="hz-field"><span>نوع التاريخ</span>
                        <select wire:model="s.date_type"><option value="gregorian">ميلادي</option><option value="hijri">هجري</option></select>
                    </label>
                    <label class="hz-field"><span>اقل نسبة ربح للمواد %</span><input type="number" step="0.01" wire:model="s.min_profit_percent"></label>
                    <label class="hz-field"><span>اعلى نسبة ربح للمواد %</span><input type="number" step="0.01" wire:model="s.max_profit_percent"></label>
                    <span></span>
                    <label class="hz-field"><span>مكان الضريبة</span>
                        <select wire:model="s.tax_mode">
                            <option value="none">بلا ضريبة</option>
                            <option value="item">على المادة</option>
                            <option value="invoice">على الفاتورة</option>
                            <option value="both">على المادة والفاتورة</option>
                        </select>
                    </label>
                    <label class="hz-field"><span>نسبة الضريبة %</span><input type="number" step="0.01" wire:model="s.tax_rate"></label>
                    <span></span>
                    <label class="hz-check"><input type="checkbox" wire:model="s.show_cost_center"> اظهار اسم المشروع</label>
                    <label class="hz-check"><input type="checkbox" wire:model="s.show_currency"> اظهار اسم العملة</label>
                    <label class="hz-check"><input type="checkbox" wire:model="s.message_after_save"> اظهار رسالة بعد الحفظ</label>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 8px;">
                <div class="hz-group">
                    <h2>بطاقات الدفع</h2>
                    <div class="hz-fields" style="--cols: 2">
                        @foreach (range(0, 4) as $i)
                            <label class="hz-field"><span style="min-width: 70px;">اسم البطاقة</span><input type="text" wire:model="s.payment_cards.{{ $i }}.name" placeholder="مثل: فيزا كارد"></label>
                            <label class="hz-field"><span style="min-width: 70px;">الحساب النقدي</span>
                                <select wire:model="s.payment_cards.{{ $i }}.account_id">
                                    <option value="">—</option>
                                    @foreach ($accounts as $a)@unless ($a->is_group)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endunless @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="hz-group">
                    <h2>ترويسة الكشوفات</h2>
                    <div class="hz-fields" style="--cols: 1">
                        @foreach (range(0, 4) as $i)
                            <label class="hz-field"><span style="min-width: 50px;">سطر {{ $i + 1 }}</span><input type="text" wire:model="s.report_header.{{ $i }}"></label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="hz-group">
                <h2>تصميم اختصارات سطح المكتب</h2>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 4px 14px;">
                    @foreach ($menuItems as $key => $item)
                        <label class="hz-check"><input type="checkbox" value="{{ $key }}" wire:model="s.desktop_shortcuts"> {{ $item['label'] }}</label>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 حفظ</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
