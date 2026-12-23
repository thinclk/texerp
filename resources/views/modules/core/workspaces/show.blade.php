<x-layouts::app :title="$workspace->label">
    <x-workspace.header :workspace="$workspace">
        @foreach ($shortcuts as $item)<x-workspace.shortcut :item="$item" />@endforeach
    </x-workspace.header>

    @if ($stats)
        <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($stats as $stat)<x-workspace.stat :label="$stat['label']" :value="$stat['value']" :route="$stat['route'] ?? null" />@endforeach
        </div>
    @endif

    @forelse ($sections as $title => $items)
        <x-workspace.section :title="$title" :items="$items" />
    @empty
        <x-workspace.empty />
    @endforelse
</x-layouts::app>
