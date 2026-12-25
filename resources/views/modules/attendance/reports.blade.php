<div>
    <x-ui.page-header title="Attendance Reports" :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canExport)<x-ui.button variant="primary" wire:click="export" loading="export">Export CSV</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <select wire:model.live="type" aria-label="Report" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">@foreach ($types as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <input type="date" wire:model.live="from" aria-label="From date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <span class="text-muted">to</span>
            <input type="date" wire:model.live="to" aria-label="To date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <select wire:model.live="division" aria-label="Division" class="rounded border border-line bg-surface px-2 py-1.5 text-sm"><option value="">All divisions</option>@foreach ($divisions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <select wire:model.live="department" aria-label="Department" class="rounded border border-line bg-surface px-2 py-1.5 text-sm"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <div class="w-full sm:w-48"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Employee" /></div>
            <p class="ml-auto text-sm text-muted">{{ $total }} rows · {{ $range['from'] }} to {{ $range['to'] }}</p>
        </div>
        @if ($legend)<p class="border-b border-line px-3 py-2 text-xs text-muted">{{ $legend }}</p>@endif
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>@foreach ($headers as $h)<x-ui.th>{{ $h }}</x-ui.th>@endforeach</tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($rows as $i => $row)
                    <tr wire:key="rep-{{ $i }}">@foreach ($row as $cell)<td class="whitespace-nowrap px-3 py-1.5">{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($headers) }}"><x-ui.empty-state title="No data for this report" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        @if ($total > count($rows))<p class="border-t border-line px-3 py-2 text-xs text-muted">Showing the first {{ count($rows) }} rows. Export the CSV for all of them.</p>@endif
    </x-ui.card>
</div>
