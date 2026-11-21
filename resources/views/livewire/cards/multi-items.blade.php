<section class="hz-window" aria-labelledby="multi-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="multi-title">توليد بطاقات مواد بشكل جماعي</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
            @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
            @if ($errors->any())<div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            <div class="hz-group">
                <div class="hz-fields" style="--cols: 2">
                    <label class="hz-field"><span>{{ lbl('item.category_id') }}</span>
                        <select wire:model="categoryId"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ str_repeat('— ', substr_count($c->tree_code, '.')) }}{{ $c->name }}</option>@endforeach</select>
                    </label>
                    <label class="hz-field"><span>{{ lbl('item.item_type_id') }}</span>
                        <select wire:model="itemTypeId">@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                    </label>
                </div>
            </div>
            <div class="hz-group hz-table-wrap">
                <table class="hz-table">
                    <thead>
                        <tr>
                            <th>م</th><th class="start">{{ lbl('item.name') }}</th><th>الوحدة</th><th>{{ lbl('item.barcode') }}</th>
                            <th>الوحدة الثانية</th><th>{{ lbl('item.factor') }}</th>
                            @foreach ($priceNames as $p)<th>{{ $p }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $i => $r)
                            <tr wire:key="row-{{ $i }}">
                                <td>{{ $i + 1 }}</td>
                                <td class="start"><input type="text" wire:model="rows.{{ $i }}.name" aria-label="اسم المادة {{ $i + 1 }}" style="width: 180px; border: 0; border-bottom: 1px solid #8A8F98;"></td>
                                <td><input type="text" wire:model="rows.{{ $i }}.unit" aria-label="الوحدة" style="width: 70px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                <td><input type="text" wire:model="rows.{{ $i }}.barcode" aria-label="الباركود" style="width: 130px; border: 0; border-bottom: 1px solid #8A8F98; direction: ltr;"></td>
                                <td><input type="text" wire:model="rows.{{ $i }}.unit2" aria-label="الوحدة الثانية" style="width: 70px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                <td><input type="number" step="any" wire:model="rows.{{ $i }}.factor2" aria-label="عامل التحويل" style="width: 60px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                @foreach (range(1, 5) as $level)
                                    <td><input type="number" step="any" wire:model="rows.{{ $i }}.p{{ $level }}" aria-label="{{ $priceNames[$level - 1] ?? 'السعر' }}" style="width: 85px; border: 0; border-bottom: 1px solid #8A8F98; text-align: center;"></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button type="button" class="hz-btn" style="margin-top: 8px;" wire:click="addRows">إضافة 5 أسطر</button>
            </div>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 توليد المواد</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
