<x-layouts::app title="Home">
    <x-ui.page-header :title="'Welcome, '.auth()->user()->name" :subtitle="$company">
        <x-slot:actions>
            <span class="text-xs text-muted">Financial year <strong class="text-ink">{{ $financialYear }}</strong> ({{ $financialYearRange }})</span>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($stats)
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($stats as $stat)
                <a href="{{ route($stat['route']) }}" class="rounded-card border border-line bg-surface px-4 py-3 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand">
                    <p class="text-xs text-muted">{{ $stat['label'] }}</p>
                    <p class="text-xl font-semibold">{{ number_format($stat['value']) }}</p>
                </a>
            @endforeach
        </div>
    @endif

    <x-ui.card title="Quick access">
        @if ($shortcuts)
            <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($shortcuts as $entry)
                    <li>
                        <a href="{{ route($entry['item']->route) }}" class="flex items-center gap-2 rounded border border-line px-3 py-2 text-sm hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-brand">
                            <x-ui.icon :name="$entry['item']->icon" class="size-4 text-brand" />{{ $entry['item']->label }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <x-ui.empty-state title="No modules available yet" description="Business modules appear here as they are released and as your role is granted access." />
        @endif
    </x-ui.card>
</x-layouts::app>
