{{--
    One dashboard chart. Shapes (see docs/DESIGN_SYSTEM.md):
      bars:    title, items [[label, value]]                              one series, horizontal
      columns: title, series [[name, tone]], points [[label, values[]]], stacked?
      table:   title, columns [..], rows [[..]]
    `empty` is shown when there is nothing to draw.
--}}
@props(['chart'])
@php
    $tones = ['brand' => 'bg-brand', 'context' => 'bg-muted/40', 'success' => 'bg-success', 'danger' => 'bg-danger', 'warning' => 'bg-warning'];
    $type = $chart['type'];
    $stacked = $chart['stacked'] ?? false;
    $data = match ($type) { 'bars' => $chart['items'], 'columns' => $chart['points'], default => $chart['rows'] };
    $max = 1;
    if ($type === 'bars') {
        $max = max(1, ...array_column($chart['items'], 'value') ?: [0]);
    } elseif ($type === 'columns') {
        foreach ($chart['points'] as $p) { $max = max($max, $stacked ? array_sum($p['values']) : max($p['values'])); }
    }
    $hasData = $type === 'columns' ? collect($chart['points'])->sum(fn ($p) => array_sum($p['values'])) > 0 : count($data) > 0;
@endphp
<x-ui.card :title="$chart['title']" :padding="! ($type === 'table' && $hasData)">
    @if (! $hasData)
        <p class="text-sm text-muted">{{ $chart['empty'] ?? 'No data yet.' }}</p>
    @elseif ($type === 'bars')
        <ul class="space-y-2">
            @foreach ($chart['items'] as $item)
                <li class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-2 text-sm" title="{{ $item['label'] }}: {{ $item['value'] }}">
                    <span class="truncate text-muted">{{ $item['label'] }}</span>
                    <span class="h-3"><span class="block h-3 rounded-r bg-brand" style="width: {{ round($item['value'] / $max * 100, 2) }}%"></span></span>
                    <span class="text-right tabular-nums">{{ number_format($item['value']) }}</span>
                </li>
            @endforeach
        </ul>
    @elseif ($type === 'columns')
        @if (count($chart['series']) > 1)
            <ul class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                @foreach ($chart['series'] as $s)<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm {{ $tones[$s['tone']] }}"></span>{{ $s['name'] }}</li>@endforeach
            </ul>
        @endif
        <p class="text-xs text-muted tabular-nums">{{ number_format($max) }}</p>
        <div class="flex h-36 items-stretch gap-2 border-b border-t border-line" aria-hidden="true">
            @foreach ($chart['points'] as $p)
                <div @class(['flex min-w-0 flex-1 justify-center gap-0.5', 'flex-col-reverse items-center justify-start' => $stacked, 'items-end' => ! $stacked])
                     title="{{ $p['label'] }}: {{ collect($chart['series'])->map(fn ($s, $i) => $s['name'].' '.$p['values'][$i])->implode(', ') }}">
                    @foreach ($chart['series'] as $i => $s)
                        @if ($p['values'][$i] > 0)<span class="w-full max-w-5 rounded-t {{ $tones[$s['tone']] }}" style="height: {{ round($p['values'][$i] / $max * 100, 2) }}%"></span>@endif
                    @endforeach
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex gap-2 text-center text-xs text-muted" aria-hidden="true">
            @foreach ($chart['points'] as $p)<span class="min-w-0 flex-1 truncate">{{ $p['label'] }}</span>@endforeach
        </div>
        <details class="mt-2 text-xs">
            <summary class="cursor-pointer text-muted">View as table</summary>
            <table class="mt-2 w-full tabular-nums">
                <thead><tr><th class="py-1 text-left font-medium">Period</th>@foreach ($chart['series'] as $s)<th class="py-1 text-right font-medium">{{ $s['name'] }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($chart['points'] as $p)<tr><td class="py-0.5">{{ $p['label'] }}</td>@foreach ($p['values'] as $v)<td class="py-0.5 text-right">{{ $v }}</td>@endforeach</tr>@endforeach</tbody>
            </table>
        </details>
    @else
        <x-ui.table>
            <thead><tr>@foreach ($chart['columns'] as $i => $c)<x-ui.th class="{{ $i ? 'text-right' : '' }}">{{ $c }}</x-ui.th>@endforeach</tr></thead>
            <tbody class="divide-y divide-line">
                @foreach ($chart['rows'] as $row)
                    <tr>@foreach ($row as $i => $cell)<td class="px-3 py-2 {{ $i ? 'text-right tabular-nums' : 'font-medium' }}">{{ $cell }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</x-ui.card>
