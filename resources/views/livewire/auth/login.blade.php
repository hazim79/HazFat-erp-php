<section class="hz-window" aria-labelledby="login-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="login-title">الدخول للبرنامج - HazFat ERP</h1>
        <span aria-hidden="true"></span>
    </div>
    <form wire:submit="login">
        <div class="hz-window-body">
            <div class="hz-group">
                <div class="hz-fields" style="--cols: 1">
                    <label class="hz-field"><span>اسم المستخدم</span>
                        <input type="text" wire:model.blur="username" autocomplete="username" autofocus>
                    </label>
                    @error('username')<div class="hz-error">{{ $message }}</div>@enderror
                    <label class="hz-field"><span>كلمة السر</span>
                        <input type="password" wire:model="password" autocomplete="current-password">
                    </label>
                    @error('password')<div class="hz-error">{{ $message }}</div>@enderror
                    <label class="hz-field"><span>الشركة والسنة</span>
                        <select wire:model="companyYearId">
                            <option value="">اختر الشركة</option>
                            @foreach ($years as $year)
                                <option value="{{ $year->id }}">{{ $year->company_id }} - {{ $year->company->name }} {{ $year->fiscal_year }}</option>
                            @endforeach
                        </select>
                    </label>
                    @error('companyYearId')<div class="hz-error">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5">الدخول للبرنامج F5</button>
        </div>
    </form>
</section>
