<section class="hz-window" aria-labelledby="companies-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="companies-title">ادخال وتعديل بطاقة شركة</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif

            <div class="hz-group">
                <div class="hz-fields" style="--cols: 3">
                    <label class="hz-field"><span>رقم الشركة</span>
                        <input type="number" min="1" max="99" wire:model="companyId" @if ($selectedId) disabled @endif>
                    </label>
                    <label class="hz-field"><span>اسم الشركة</span><input type="text" wire:model="companyName"></label>
                    <label class="hz-field"><span>ملاحظات</span><input type="text" wire:model="notes"></label>
                    <label class="hz-field"><span>{{ $selectedId ? 'سنة جديدة' : 'السنة المالية' }}</span><input type="number" wire:model="newYear"></label>
                    @if ($selectedId)
                        <div><button type="button" class="hz-btn" wire:click="addYear" wire:loading.attr="disabled">إنشاء السنة {{ $newYear }}</button></div>
                    @endif
                </div>
                @foreach (['companyId', 'companyName', 'notes', 'newYear'] as $f)
                    @error($f)<div class="hz-error">{{ $message }}</div>@enderror
                @endforeach
            </div>

            <div class="hz-group hz-table-wrap">
                <h2>دليل الشركات</h2>
                <table class="hz-table">
                    <thead>
                        <tr><th>الرقم</th><th class="start">اسم الشركة</th><th>السنوات</th><th>قواعد البيانات</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($companies as $company)
                            <tr @class(['selected' => $company->id === $selectedId])>
                                <td>{{ $company->id }}</td>
                                <td class="start">{{ $company->name }}</td>
                                <td>{{ $company->years->pluck('fiscal_year')->join('، ') }}</td>
                                <td style="direction: ltr;">{{ $company->years->pluck('db_name')->join(', ') }}</td>
                                <td><button type="button" class="hz-btn" wire:click="select({{ $company->id }})">فتح</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="hz-group">
                <h2>الشركة التجريبية</h2>
                <p style="margin: 0 0 8px; font-size: 13px;">تُنشأ شركة مستقلة باسم "{{ \App\Support\Demo\DemoCompany::NAME }}" فيها حركة سنة كاملة: زبائن وموردون، ومواد بوحدتين وباركودات، وفواتير ومردودات ومناقلات، وقيود وإيصالات وشيكات، ووردية كاشير وطلبات مطعم. للتجربة والتدريب، ولا تمس بيانات شركاتك.</p>
                <button type="button" class="hz-btn" wire:click="createDemo" wire:loading.attr="disabled"
                    wire:confirm="إنشاء الشركة التجريبية (أو استبدالها إن وُجدت)؟">إنشاء الشركة التجريبية</button>
                <span wire:loading wire:target="createDemo" style="font-size: 13px;">جارٍ الإنشاء، قد يستغرق دقيقة...</span>
                @if ($demoYearId)
                    <button type="submit" form="demo-switch" class="hz-btn primary">الانتقال إلى الشركة التجريبية</button>
                @endif
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 حفظ</button>
            <button type="button" wire:click="newCompany">شركة جديدة</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
    @if ($demoYearId)
        <form id="demo-switch" method="POST" action="{{ route('switch_year', ['year' => $demoYearId]) }}">@csrf</form>
    @endif
</section>
