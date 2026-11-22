<div class="pos-display" wire:poll.1s aria-live="polite">
    <div style="font-size: 28px; font-weight: 700;">{{ $company }}</div>
    <table>
        @foreach ($data['lines'] as $l)
            <tr><td>{{ $l['name'] }}</td><td style="text-align: center;">{{ \App\Reports\Cell::qty($l['qty']) }}</td><td style="text-align: left;">{{ \App\Support\Format::money($l['value']) }}</td></tr>
        @endforeach
    </table>
    <div class="big">{{ $data['return'] ? 'مردود ' : '' }}{{ \App\Support\Format::money($data['net']) }}</div>
</div>
