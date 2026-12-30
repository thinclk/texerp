{{--
    One dashboard block. Shapes (see docs/DESIGN_SYSTEM.md):
      bars:    title, items [[label, value, display?]]                    one series, horizontal
      donut:   title, items [[label, value, tone?]]                       parts of a whole
      columns: title, series [[name, tone]], points [[label, values[]]], stacked?
      line:    title, series [[name, tone]], points [[label, values[]]]
      table:   title, columns [..], rows [[..]]
      list:    title, items [[label, value, route?, tone?, hint?]]        things to act on
    `empty` is shown when there is nothing to draw. Every chart shows its numbers as text too.
--}}
@props(['chart'])
@php
    $tones = [
        'brand' => ['bg-brand', 'stroke-brand'], 'context' => ['bg-muted/40', 'stroke-muted/40'], 'success' => ['bg-success', 'stroke-success'],
        'danger' => ['bg-danger', 'stroke-danger'], 'warning' => ['bg-warning', 'stroke-warning'],
        'series-1' => ['bg-series-1', 'stroke-series-1'], 'series-2' => ['bg-series-2', 'stroke-series-2'], 'series-3' => ['bg-series-3', 'stroke-series-3'],
        'series-4' => ['bg-series-4', 'stroke-series-4'], 'series-5' => ['bg-series-5', 'stroke-series-5'], 'series-6' => ['bg-series-6', 'stroke-series-6'],
    ];
    $type = $chart['type'];
    $stacked = $chart['stacked'] ?? false;
    $data = match ($type) { 'bars', 'donut', 'list' => $chart['items'], 'columns', 'line' => $chart['points'], default => $chart['rows'] };
    $hasData = match ($type) {
        'columns', 'line' => collect($chart['points'])->sum(fn ($p) => array_sum($p['values'])) > 0,
        'donut' => collect($chart['items'])->sum('value') > 0,
        default => count($data) > 0,
    };
    $max = 1;
    if ($type === 'bars') {
        $max = max(1, ...array_column($chart['items'], 'value') ?: [0]);
    } elseif (in_array($type, ['columns', 'line'], true)) {
        foreach ($chart['points'] as $p) { $max = max($max, $stacked ? array_sum($p['values']) : max($p['values'])); }
    }
    $flush = $hasData && in_array($type, ['table', 'list'], true);
@endphp
<x-ui.card :title="$chart['title']" :padding="! $flush">
    @if (! $hasData)
        <p class="text-sm text-muted">{{ $chart['empty'] ?? 'No data yet.' }}</p>
    @elseif ($type === 'bars')
        <ul class="space-y-2">
            @foreach ($chart['items'] as $item)
                <li class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-2 text-sm" title="{{ $item['label'] }}: {{ $item['display'] ?? $item['value'] }}">
                    <span class="truncate text-muted">{{ $item['label'] }}</span>
                    <span class="h-3"><span class="block h-3 rounded-r bg-brand" style="width: {{ round($item['value'] / $max * 100, 2) }}%"></span></span>
                    <span class="text-right tabular-nums">{{ $item['display'] ?? number_format($item['value']) }}</span>
                </li>
            @endforeach
        </ul>
    @elseif ($type === 'donut')
        @php
            $total = collect($chart['items'])->sum('value');
            $slices = collect($chart['items'])->values()->map(fn ($item, $i) => $item + ['tone' => 'series-'.($i % 6 + 1)]);
            $offset = 0;
        @endphp
        <div class="flex flex-wrap items-center gap-4">
            <svg viewBox="0 0 42 42" class="size-36 shrink-0" role="img" aria-label="{{ $chart['title'] }}">
                <g transform="rotate(-90 21 21)" fill="none" stroke-width="6">
                    @foreach ($slices as $slice)
                        @if ($slice['value'] > 0)
                            {{-- circumference 100; the 0.6 gap keeps neighbouring parts apart --}}
                            @php $share = $slice['value'] / $total * 100; @endphp
                            <circle cx="21" cy="21" r="15.9155" class="{{ $tones[$slice['tone']][1] }}" stroke-dasharray="{{ round(max(0.1, $share - ($share < 100 ? 0.6 : 0)), 3) }} 100" stroke-dashoffset="-{{ round($offset, 3) }}">
                                <title>{{ $slice['label'] }}: {{ $slice['value'] }}</title>
                            </circle>
                            @php $offset += $share; @endphp
                        @endif
                    @endforeach
                </g>
                <text x="21" y="23.5" text-anchor="middle" class="fill-ink font-semibold" font-size="7">{{ number_format($total) }}</text>
            </svg>
            <ul class="min-w-40 flex-1 space-y-1 text-sm">
                @foreach ($slices as $slice)
                    <li class="flex items-center gap-2"><span class="size-2.5 shrink-0 rounded-sm {{ $tones[$slice['tone']][0] }}"></span><span class="min-w-0 flex-1 truncate text-muted">{{ $slice['label'] }}</span><span class="tabular-nums">{{ number_format($slice['value']) }}</span></li>
                @endforeach
            </ul>
        </div>
    @elseif ($type === 'columns' || $type === 'line')
        @if (count($chart['series']) > 1)
            <ul class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
                @foreach ($chart['series'] as $s)<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm {{ $tones[$s['tone']][0] }}"></span>{{ $s['name'] }}</li>@endforeach
            </ul>
        @endif
        <p class="text-xs text-muted tabular-nums">{{ number_format($max) }}</p>
        @if ($type === 'columns')
            <div class="flex h-36 items-stretch gap-2 border-b border-t border-line" aria-hidden="true">
                @foreach ($chart['points'] as $p)
                    <div @class(['flex min-w-0 flex-1 justify-center gap-0.5', 'flex-col-reverse items-center justify-start' => $stacked, 'items-end' => ! $stacked])
                         title="{{ $p['label'] }}: {{ collect($chart['series'])->map(fn ($s, $i) => $s['name'].' '.number_format($p['values'][$i]))->implode(', ') }}">
                        @foreach ($chart['series'] as $i => $s)
                            @if ($p['values'][$i] > 0)<span class="w-full max-w-5 rounded-t {{ $tones[$s['tone']][0] }}" style="height: {{ round($p['values'][$i] / $max * 100, 2) }}%"></span>@endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        @else
            @php $n = count($chart['points']); $x = fn (int $i) => round(($i + 0.5) / $n * 100, 3); $y = fn ($v) => round(38 - $v / $max * 36, 3); @endphp
            <svg viewBox="0 0 100 40" preserveAspectRatio="none" class="block h-36 w-full border-b border-t border-line" role="img" aria-label="{{ $chart['title'] }}">
                @foreach ($chart['series'] as $i => $s)
                    <g fill="none" class="{{ $tones[$s['tone']][1] }}" stroke-linecap="round" stroke-linejoin="round">
                        <polyline stroke-width="2" vector-effect="non-scaling-stroke" points="{{ collect($chart['points'])->map(fn ($p, $k) => $x($k).','.$y($p['values'][$i]))->implode(' ') }}" />
                        @foreach ($chart['points'] as $k => $p)<path stroke-width="6" vector-effect="non-scaling-stroke" d="M{{ $x($k) }} {{ $y($p['values'][$i]) }}h0" />@endforeach
                    </g>
                @endforeach
                @foreach ($chart['points'] as $k => $p)
                    <rect x="{{ round($k / $n * 100, 3) }}" y="0" width="{{ round(100 / $n, 3) }}" height="40" fill="transparent">
                        <title>{{ $p['label'] }}: {{ collect($chart['series'])->map(fn ($s, $i) => $s['name'].' '.number_format($p['values'][$i]))->implode(', ') }}</title>
                    </rect>
                @endforeach
            </svg>
        @endif
        <div class="mt-1 flex gap-1 text-center text-xs text-muted" aria-hidden="true">
            {{-- Many points: name every third one (counting back from the latest) so the labels stay readable. --}}
            @php $count = count($chart['points']); $step = $count > 8 ? 3 : 1; @endphp
            @foreach ($chart['points'] as $k => $p)<span class="min-w-0 flex-1 whitespace-nowrap {{ $step === 1 ? 'truncate' : 'flex justify-center overflow-visible' }}">{{ ($count - 1 - $k) % $step === 0 ? $p['label'] : '' }}</span>@endforeach
        </div>
        <details class="mt-2 text-xs">
            <summary class="cursor-pointer text-muted">View as table</summary>
            <div class="overflow-x-auto">
                <table class="mt-2 w-full tabular-nums">
                    <thead><tr><th class="py-1 text-left font-medium">Period</th>@foreach ($chart['series'] as $s)<th class="py-1 text-right font-medium">{{ $s['name'] }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($chart['points'] as $p)<tr><td class="py-0.5">{{ $p['label'] }}</td>@foreach ($p['values'] as $v)<td class="py-0.5 text-right">{{ number_format($v) }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        </details>
    @elseif ($type === 'list')
        <ul class="divide-y divide-line">
            @foreach ($chart['items'] as $item)
                @php $tag = ($item['route'] ?? null) ? 'a' : 'div'; @endphp
                <li>
                    <{{ $tag }} @if ($item['route'] ?? null) href="{{ route($item['route']) }}" @endif class="flex items-center gap-3 px-4 py-2 text-sm {{ ($item['route'] ?? null) ? 'hover:bg-surface-muted' : '' }}">
                        <span class="size-2 shrink-0 rounded-full {{ $tones[$item['tone'] ?? 'context'][0] }}" aria-hidden="true"></span>
                        <span class="min-w-0 flex-1">{{ $item['label'] }}@if ($item['hint'] ?? null)<span class="block text-xs text-muted">{{ $item['hint'] }}</span>@endif</span>
                        <span class="shrink-0 font-medium tabular-nums">{{ is_int($item['value']) ? number_format($item['value']) : $item['value'] }}</span>
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    @else
        <div class="overflow-x-auto">
            <x-ui.table>
                <thead><tr>@foreach ($chart['columns'] as $i => $c)<x-ui.th class="{{ $i ? 'text-right' : '' }}">{{ $c }}</x-ui.th>@endforeach</tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($chart['rows'] as $row)
                        <tr>@foreach ($row as $i => $cell)<td class="px-3 py-2 {{ $i ? 'text-right tabular-nums' : 'font-medium' }}">{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </div>
    @endif
</x-ui.card>
