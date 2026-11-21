<x-card-window :title="lbl('contact._title')" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <div class="hz-group">
        <h2>المعلومات الأساسية</h2>
        <div class="hz-fields">
            <label class="hz-field"><span>{{ lbl('contact.id') }}</span><input type="number" wire:model="form.id" @disabled($recordId)></label>
            <label class="hz-field"><span>{{ lbl('contact.name') }}</span><input type="text" wire:model="form.name" autofocus></label>
            @foreach (['company_manager', 'sales_manager', 'account_id', 'item_id', 'phone1', 'phone2', 'phone3', 'phone4', 'po_box', 'email', 'address'] as $f)
                <label class="hz-field"><span>{{ lbl('contact.'.$f) }}</span><input type="{{ in_array($f, ['account_id', 'item_id']) ? 'number' : 'text' }}" wire:model="form.{{ $f }}"></label>
            @endforeach
        </div>
    </div>
    <div class="hz-group">
        <h2>البطاقة الشخصية</h2>
        <div class="hz-fields">
            @foreach (['first_name', 'last_name', 'father_name', 'mother_name', 'birth', 'national_id', 'id_card_no', 'id_issue_date', 'notes'] as $f)
                <label class="hz-field"><span>{{ lbl('contact.'.$f) }}</span><input type="text" wire:model="form.{{ $f }}"></label>
            @endforeach
        </div>
    </div>
    <div class="hz-group">
        <h2>المعلومات الإضافية</h2>
        <div class="hz-fields" style="--cols: 4">
            @foreach (range(0, 23) as $i)
                <label class="hz-field"><span style="min-width: 80px;">{{ lbl('contact.field') }} {{ $i + 1 }}</span><input type="text" wire:model="form.fields.{{ $i }}"></label>
            @endforeach
        </div>
    </div>
</x-card-window>
