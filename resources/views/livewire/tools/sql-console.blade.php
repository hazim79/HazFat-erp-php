<section class="hz-window" aria-labelledby="sql-title">
    <div class="hz-window-title">
        <span aria-hidden="true"></span>
        <h1 id="sql-title">تنفيذ أوامر SQL - {{ app(\App\Support\CurrentCompany::class)->year->db_name }}</h1>
        <a href="{{ route('home') }}" aria-label="إغلاق">X</a>
    </div>
    <div class="hz-window-body">
        @if ($message)<div class="hz-note ok" role="status">{{ $message }}</div>@endif
        @if ($error)<div class="hz-note err" role="alert">{{ $error }}</div>@endif
        <div class="hz-group">
            <label class="hz-field" style="display: block;"><span>الأمر</span>
                <textarea wire:model="sql" rows="5" dir="ltr" style="width: 100%; font-family: Consolas, monospace; font-size: 13px;" placeholder="SELECT id, name, balance FROM accounts WHERE balance <> 0"></textarea></label>
            <div style="display: flex; gap: 16px; align-items: center; margin-top: 8px;">
                <button type="button" class="hz-btn primary" wire:click="execute" wire:loading.attr="disabled" data-key="F5">F5 تنفيذ</button>
                <label style="font-size: 13px;"><input type="checkbox" wire:model="allowWrite"> السماح بالتعديل (UPDATE / INSERT / DELETE)</label>
            </div>
        </div>
        @if ($columns)
            <div class="hz-group hz-table-wrap">
                <table class="hz-table" dir="ltr">
                    <thead><tr>@foreach ($columns as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($rows as $r)<tr>@foreach ($r as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        @endif
    </div>
    <div class="hz-actions">
        <a href="{{ route('home') }}" data-key="Escape">خروج Esc</a>
    </div>
</section>
