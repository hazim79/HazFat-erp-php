<x-card-window :title="lbl('similar._title')" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <div class="hz-group">
        <div class="hz-fields">
            <label class="hz-field"><span>{{ lbl('similar.id') }}</span><input type="number" wire:model="form.id" @disabled($recordId)></label>
            <label class="hz-field"><span>{{ lbl('similar.name') }}</span><input type="text" wire:model="form.name" autofocus></label>
            <label class="hz-field"><span>{{ lbl('similar.notes') }}</span><input type="text" wire:model="form.notes"></label>
        </div>
    </div>
    <div class="hz-group">
        <h2>{{ lbl('similar.items') }}</h2>
        <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 8px;">
            <label class="hz-field" style="flex: 1 1 auto;"><span>إضافة مادة</span>
                <select wire:model="addItem"><option value="">—</option>@foreach ($items as $it)<option value="{{ $it->id }}">{{ $it->id }} {{ $it->name }}</option>@endforeach</select>
            </label>
            <button type="button" class="hz-btn" wire:click="addSelected">إضافة</button>
        </div>
        <table class="hz-table">
            <thead><tr><th>الرقم</th><th class="start">المادة</th><th></th></tr></thead>
            <tbody>
                @forelse ($chosen as $it)
                    <tr><td>{{ $it->id }}</td><td class="start">{{ $it->name }}</td><td><button type="button" class="hz-btn" wire:click="removeItem({{ $it->id }})">إزالة</button></td></tr>
                @empty
                    <tr><td colspan="3">أضف مادتين على الأقل.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-card-window>
