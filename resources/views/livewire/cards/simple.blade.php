{{-- بطاقة بسيطة: كل حقل [الاسم, النوع, الخيارات, يقبل الفراغ, تحديث فوري] --}}
<x-card-window :title="$title" :record-id="$recordId" :message="$message" :warning="$warning" :error="$error">
    <div class="hz-group">
        <div class="hz-fields" style="--cols: 2">
            @foreach ($fields as $f)
                @php
                    [$name, $type] = $f;
                    $options = $f[2] ?? [];
                    $nullable = $f[3] ?? true;
                    $live = $f[4] ?? false;
                    $label = lbl($prefix.'.'.$name);
                @endphp
                @if ($type === 'checkbox')
                    <label class="hz-check"><input type="checkbox" wire:model="form.{{ $name }}"> {{ $label }}</label>
                @elseif ($type === 'select')
                    <label class="hz-field"><span>{{ $label }}</span>
                        <select @if ($live) wire:model.live="form.{{ $name }}" @else wire:model="form.{{ $name }}" @endif>
                            @if ($nullable)<option value="">—</option>@endif
                            @foreach ($options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                        </select>
                    </label>
                @else
                    <label class="hz-field"><span>{{ $label }}</span>
                        <input type="{{ $type }}" @if ($type === 'number') step="{{ $f[2] ?? 'any' }}" @endif wire:model="form.{{ $name }}"
                               @if ($name === 'id' && $recordId) disabled @endif @if ($loop->first) autofocus @endif>
                    </label>
                @endif
            @endforeach
        </div>
    </div>
</x-card-window>
