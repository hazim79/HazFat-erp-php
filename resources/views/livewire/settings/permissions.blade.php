<section class="hz-window" aria-labelledby="perm-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="perm-title">تصميم الصلاحيات الأمنية</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif

            <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-start;">
                <div class="hz-group hz-table-wrap" style="flex: 1 1 240px;">
                    <h2>المستخدمون</h2>
                    <table class="hz-table">
                        <thead><tr><th>الرقم</th><th class="start">اسم المستخدم</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($users as $u)
                            <tr @class(['selected' => $u->id === $userId])>
                                <td>{{ $u->id }}</td>
                                <td class="start">{{ $u->name }} @if ($u->is_system_admin)<small>(مدير)</small>@endif @unless ($u->is_active)<small>(موقوف)</small>@endunless</td>
                                <td><button type="button" class="hz-btn" wire:click="load({{ $u->id }})">فتح</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="flex: 999 1 560px; min-width: 0; display: flex; flex-direction: column; gap: 8px;">
                    <div class="hz-group">
                        <div class="hz-fields" style="--cols: 2">
                            <label class="hz-field"><span>رقم المستخدم</span><input type="text" value="{{ $userId ?? 'جديد' }}" disabled></label>
                            <label class="hz-field"><span>اسم المستخدم</span><input type="text" wire:model="name"></label>
                            <label class="hz-field"><span>اسم الدخول</span><input type="text" wire:model="username" autocomplete="off"></label>
                            <label class="hz-field"><span>كلمة السر</span><input type="password" wire:model="password" autocomplete="new-password" placeholder="{{ $userId ? 'اتركها فارغة دون تغيير' : '' }}"></label>
                            <label class="hz-field"><span>تأكيد كلمة السر</span><input type="password" wire:model="password_confirmation" autocomplete="new-password"></label>
                            <div style="display: flex; gap: 18px;">
                                <label class="hz-check"><input type="checkbox" wire:model="isSystemAdmin"> مدير النظام</label>
                                <label class="hz-check"><input type="checkbox" wire:model="isActive"> فعّال</label>
                            </div>
                        </div>
                        @foreach (['name', 'username', 'password', 'isSystemAdmin'] as $f)
                            @error($f)<div class="hz-error">{{ $message }}</div>@enderror
                        @endforeach
                        <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 14px; font-size: 13px;">
                            <span style="color: var(--hz-label);">الشركات المسموحة:</span>
                            @foreach ($companies as $c)
                                <label class="hz-check"><input type="checkbox" value="{{ $c->id }}" wire:model="companyIds"> {{ $c->id }} - {{ $c->name }}</label>
                            @endforeach
                        </div>
                    </div>

                    <div class="hz-group">
                        <h2>القيود والقيم الافتراضية في هذه الشركة</h2>
                        <div class="hz-fields" style="--cols: 3">
                            <label class="hz-field"><span>درجة السرية</span>
                                <select wire:model="settings.security_level">
                                    @for ($i = 0; $i <= 16; $i++)
                                        <option value="{{ $i }}">{{ $i === 0 ? 'خفيفة جداً' : ($i === 16 ? 'شديدة جداً' : $i) }}</option>
                                    @endfor
                                </select>
                            </label>
                            <label class="hz-check"><input type="checkbox" wire:model="settings.restrict_to_period"> التقيد بالفترة المحاسبية</label>
                            <span></span>
                            <label class="hz-field"><span>الفترة من</span><input type="date" wire:model="settings.period_from"></label>
                            <label class="hz-field"><span>إلى</span><input type="date" wire:model="settings.period_to"></label>
                            <span></span>
                            <label class="hz-check"><input type="checkbox" wire:model="settings.allow_backdate"> صلاحية التعديل للخلف</label>
                            <label class="hz-check"><input type="checkbox" wire:model="settings.enforce_credit_limit"> التقيد بحد الإئتمان الأعظمي</label>
                            <span></span>
                            <label class="hz-field"><span>حساب الصندوق</span>
                                <select wire:model="settings.default_cash_account_id">
                                    <option value="">—</option>
                                    @foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->id }} {{ $a->name }}</option>@endforeach
                                </select>
                            </label>
                            <label class="hz-field"><span>رقم المستودع</span>
                                <select wire:model="settings.default_store_id">
                                    <option value="">—</option>
                                    @foreach ($stores as $s)<option value="{{ $s->id }}">{{ $s->id }} {{ $s->name }}</option>@endforeach
                                </select>
                            </label>
                            <label class="hz-field"><span>دفتر الفواتير</span>
                                <select wire:model="settings.default_book_id">
                                    <option value="">—</option>
                                    @foreach ($books as $b)<option value="{{ $b->id }}">{{ $b->id }} {{ $b->name }}</option>@endforeach
                                </select>
                            </label>
                            <label class="hz-field"><span>اسعار المواد</span>
                                <select wire:model="settings.default_price_level">
                                    <option value="">بلا اقتراح</option>
                                    @foreach ($priceNames as $i => $p)<option value="{{ $i + 1 }}">{{ $p }}</option>@endforeach
                                </select>
                            </label>
                        </div>
                        @foreach (['settings.period_from', 'settings.period_to'] as $f)
                            @error($f)<div class="hz-error">{{ $message }}</div>@enderror
                        @endforeach
                    </div>

                    @if ($isSystemAdmin)
                        <div class="hz-note warn">مدير النظام يملك كل الصلاحيات في كل الشركات.</div>
                    @else
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px;">
                            @foreach ($groups as $group => $perms)
                                <fieldset class="hz-group" style="margin: 0;">
                                    <legend style="color: var(--hz-label); font-weight: 600; padding: 0 6px;">صلاحيات {{ $group }}</legend>
                                    <button type="button" class="hz-btn" style="margin-bottom: 6px;" wire:click="toggleGroup(@js($group))">تحديد / إلغاء الكل</button>
                                    @foreach ($perms as $p)
                                        <label class="hz-check" style="display: flex;"><input type="checkbox" value="{{ $p->key }}" wire:model="granted"> {{ $p->name_ar }}</label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 حفظ</button>
            <button type="button" wire:click="newUser">مستخدم جديد</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
