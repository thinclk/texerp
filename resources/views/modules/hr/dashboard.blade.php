<x-layouts::app :title="$workspace->label">
    <x-workspace.header :workspace="$workspace">
        @foreach ($shortcuts as $item)<x-workspace.shortcut :item="$item" />@endforeach
    </x-workspace.header>

    @if ($stats)
        <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($stats as $stat)<x-workspace.stat :label="$stat['label']" :value="$stat['value']" :route="$stat['route'] ?? null" />@endforeach
        </div>
    @endif

    @if ($breakdown['rows'])
        <x-ui.card title="Active employees by department and employment type" :padding="false" class="mb-6">
            <x-ui.table>
                <thead><tr>
                    <x-ui.th>Department</x-ui.th>
                    @foreach ($breakdown['types'] as $name)<x-ui.th class="text-right">{{ $name }}</x-ui.th>@endforeach
                    <x-ui.th class="text-right">Total</x-ui.th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($breakdown['rows'] as $row)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $row['department'] }}</td>
                            @foreach ($breakdown['types'] as $id => $name)<td class="px-3 py-2 text-right tabular-nums {{ ($row['counts'][$id] ?? 0) ? '' : 'text-muted' }}">{{ $row['counts'][$id] ?? 0 }}</td>@endforeach
                            <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ $row['total'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @endif

    @forelse ($sections as $title => $items)
        <x-workspace.section :title="$title" :items="$items" />
    @empty
        <x-workspace.empty />
    @endforelse
</x-layouts::app>
