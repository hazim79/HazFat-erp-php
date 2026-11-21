{{-- إطار البطاقة الموحّد: شريط العنوان، رسائل الحالة، البحث، شريط الأوامر الداكن. --}}
@props(['title', 'recordId' => null, 'message' => null, 'warning' => null, 'error' => null, 'canDelete' => true, 'printUrl' => null])
<section class="hz-window" aria-labelledby="card-title">
    <div class="hz-window-title">
        <span style="font-size: 12px;">{{ $recordId ? 'السجل '.$recordId : 'سجل جديد' }}</span>
        <h1 id="card-title">{{ $title }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <form wire:submit="save">
        <div class="hz-window-body">
            @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
            @if ($warning)<div class="hz-note warn" role="status">{{ $warning }}</div>@endif
            @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
            @if ($errors->any())
                <div class="hz-note err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            {{ $slot }}
        </div>
        <div class="hz-group" style="margin: 0 8px 8px; display: flex; gap: 10px; align-items: center;">
            <label class="hz-field" style="flex: 1 1 auto;"><span>بحث F4</span>
                <input type="text" id="card-search" wire:model="search" wire:keydown.enter.prevent="find" placeholder="الرقم أو جزء من الاسم">
            </label>
            <button type="button" class="hz-btn" wire:click="find">بحث</button>
        </div>
        <div class="hz-actions">
            <button type="submit" data-key="F5" wire:loading.attr="disabled">F5 حفظ ومتابعة</button>
            <button type="button" data-key="PageUp" wire:click="previous">السابق PgUp</button>
            <button type="button" data-key="PageDown" wire:click="next">التالي PgDn</button>
            @if ($canDelete)
                <button type="button" data-key="F8" wire:click="delete" wire:confirm="هل تريد حذف هذا السجل فعلاً؟" @disabled(! $recordId)>حذف F8</button>
            @endif
            <button type="button" wire:click="newRecord">جديد</button>
            @if ($printUrl !== null)
                <button type="button" data-key="F3" onclick="window.open('{{ $printUrl }}', '_blank')" @disabled($printUrl === '')>طباعة F3</button>
            @endif
            <button type="button" data-key="F4" onclick="document.getElementById('card-search').focus()" style="display: none;">بحث</button>
            <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
        </div>
    </form>
</section>
