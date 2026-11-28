<div class="head">
    <div>
        <div class="company">{{ $s['company_name'] }}</div>
        @if ($s['header_lines'])<div class="lines">{{ $s['header_lines'] }}</div>@endif
    </div>
    <div class="lines" style="text-align: left;">{{ now()->format('Y-m-d H:i') }}</div>
</div>
