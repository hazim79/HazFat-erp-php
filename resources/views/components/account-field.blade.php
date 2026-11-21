{{-- حقل حساب: يُكتب الرقم (أو يُختار من القائمة) ويظهر اسمه بجانبه، كما في النظام المرجعي. --}}
@props(['label', 'model', 'names', 'value' => null, 'balance' => null])
<label class="hz-field"><span>{{ $label }}</span>
    <span class="hz-acc">
        <input type="text" inputmode="numeric" list="hz-accounts" wire:model.live.blur="{{ $model }}" aria-label="{{ $label }}" {{ $attributes }}>
        <span @class(['hz-acc-name', 'unknown' => $value && ! isset($names[$value])])>
            {{ $value ? ($names[$value] ?? 'حساب غير موجود أو رئيسي') : '' }}
            @if ($balance !== null && $value && isset($names[$value]))
                <small style="color: var(--hz-label);">(الرصيد {{ \App\Support\Format::money($balance) }})</small>
            @endif
        </span>
    </span>
</label>
