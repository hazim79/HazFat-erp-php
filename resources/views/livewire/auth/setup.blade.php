<section class="hz-window" aria-labelledby="setup-title" style="max-width: 640px;">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="setup-title">التشغيل الأول - إنشاء مدير النظام والشركة الأولى</h1>
        <span aria-hidden="true"></span>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            <div class="hz-group">
                <h2>مدير النظام</h2>
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>الاسم</span><input type="text" wire:model="name"></label>
                    <label class="hz-field"><span>اسم المستخدم</span><input type="text" wire:model="username" autocomplete="username"></label>
                    <label class="hz-field"><span>كلمة السر</span><input type="password" wire:model="password" autocomplete="new-password"></label>
                    <label class="hz-field"><span>تأكيد كلمة السر</span><input type="password" wire:model="password_confirmation" autocomplete="new-password"></label>
                </div>
                @foreach (['name', 'username', 'password'] as $f)
                    @error($f)<div class="hz-error">{{ $message }}</div>@enderror
                @endforeach
            </div>
            <div class="hz-group">
                <h2>الشركة الأولى</h2>
                <div class="hz-fields" style="--cols: 3">
                    <label class="hz-field"><span>رقم الشركة</span><input type="number" min="1" max="99" wire:model="companyId"></label>
                    <label class="hz-field"><span>اسم الشركة</span><input type="text" wire:model="companyName"></label>
                    <label class="hz-field"><span>السنة المالية</span><input type="number" wire:model="fiscalYear"></label>
                </div>
                @foreach (['companyId', 'companyName', 'fiscalYear'] as $f)
                    @error($f)<div class="hz-error">{{ $message }}</div>@enderror
                @endforeach
                <p class="hz-note warn" style="margin: 10px 0 0;">ستُنشأ قاعدة بيانات للشركة بدليل الحسابات الافتراضي (النظام المحاسبي الموحد) والدينار العراقي والدولار.</p>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 حفظ ومتابعة</button>
        </div>
    </form>
</section>
