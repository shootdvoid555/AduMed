@php
    $align = fn ($c) => ($c['align'] ?? '') === 'right' ? 'r' : (($c['align'] ?? '') === 'center' ? 'c' : '');
@endphp
@if(! empty($title))
    <h3 style="font-size: 10pt; font-weight: bold; margin: 16px 0 6px;">{{ $title }}</h3>
@endif
<table class="data">
    <thead><tr>
        @foreach($columns as $c)
            <th class="{{ $align($c) }}">{{ $c['label'] }}</th>
        @endforeach
    </tr></thead>
    <tbody>
        @forelse($rows as $i => $row)
            <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                @foreach($columns as $c)
                    <td class="{{ $align($c) }}">{{ $row[$c['key']] ?? '' }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) }}" class="c">No data available for the selected filters.</td></tr>
        @endforelse
    </tbody>
</table>
@if(! empty($note))
    <div class="note">{{ $note }}</div>
@endif
