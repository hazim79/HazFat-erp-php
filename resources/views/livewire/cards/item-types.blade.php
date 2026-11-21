<section class="hz-window" aria-labelledby="types-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="types-title">{{ lbl('item_type._title') }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <form wire:submit="add" class="hz-group">
            <div class="hz-fields">
                <label class="hz-field"><span>{{ lbl('item_type.name') }}</span><input type="text" wire:model="name" placeholder="مثل: قطع غيار"></label>
                <label class="hz-field"><span>{{ lbl('item_type.behavior') }}</span>
                    <select wire:model="behavior">@foreach (\App\Models\Company\ItemType::BEHAVIORS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                </label>
                <div><button type="submit" class="hz-btn primary" data-key="F5">F5 إضافة النوع</button></div>
            </div>
            @foreach (['name', 'behavior'] as $f)@error($f)<div class="hz-error">{{ $message }}</div>@enderror @endforeach
        </form>
        <div class="hz-group hz-table-wrap">
            <table class="hz-table">
                <thead><tr><th>الرقم</th><th class="start">النوع</th><th class="start">السلوك</th><th>عدد المواد</th><th></th></tr></thead>
                <tbody>
                    @foreach ($types as $t)
                        <tr>
                            <td>{{ $t->id }}</td>
                            <td class="start">{{ $t->name }} @if ($t->is_system)<small>(أساسي)</small>@endif</td>
                            <td class="start">{{ \App\Models\Company\ItemType::BEHAVIORS[$t->behavior] ?? $t->behavior }}</td>
                            <td>{{ $t->items_count }}</td>
                            <td>@unless ($t->is_system)<button type="button" class="hz-btn" wire:click="remove({{ $t->id }})" wire:confirm="حذف النوع؟">حذف</button>@endunless</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <div class="hz-actions"><a href="{{ route('home') }}" data-key="Escape">خروج Esc</a></div>
</section>
