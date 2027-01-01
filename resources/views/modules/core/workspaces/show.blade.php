<x-layouts::app :title="$workspace->label">
    <x-workspace.header :workspace="$workspace">
        @foreach ($shortcuts as $item)<x-workspace.shortcut :item="$item" />@endforeach
    </x-workspace.header>

    @if ($stats)
        {{-- Six cards read better as two rows of three. --}}
        <div @class(['mb-6 grid gap-3 sm:grid-cols-2', 'lg:grid-cols-3' => count($stats) % 3 === 0, 'lg:grid-cols-4' => count($stats) % 3 !== 0])>
            @foreach ($stats as $stat)<x-workspace.stat :label="$stat['label']" :value="$stat['value']" :route="$stat['route'] ?? null" :hint="$stat['hint'] ?? null" />@endforeach
        </div>
    @endif

    @if ($charts)
        <div class="mb-6 grid items-start gap-3 lg:grid-cols-2">
            @foreach ($charts as $chart)<div class="min-w-0"><x-workspace.chart :chart="$chart" /></div>@endforeach
        </div>
    @endif

    @if ($children)
        <section aria-labelledby="ws-areas" class="mb-6">
            <h2 id="ws-areas" class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">Areas</h2>
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($children as $child)
                    <a href="{{ $child->url() }}" class="group flex items-start gap-3 rounded border border-line bg-surface px-3 py-2.5 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand">
                        <x-ui.icon :name="$child->icon" class="mt-0.5 size-5 shrink-0 text-brand" />
                        <span class="min-w-0">
                            <span class="block text-sm font-medium underline-offset-2 group-hover:underline">{{ $child->label }}</span>
                            @if ($child->description)<span class="block text-xs text-muted">{{ $child->description }}</span>@endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @foreach ($sections as $title => $items)
        <x-workspace.section :title="$title" :items="$items" />
    @endforeach
    @if (! $sections && ! $children)<x-workspace.empty />@endif
</x-layouts::app>
