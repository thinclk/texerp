@php $input = 'rounded border border-line bg-surface px-2 py-1.5 text-sm'; @endphp
<div>
    <x-ui.page-header :title="$definition->name" :subtitle="$definition->description ?: null" :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($canExport)<x-ui.button variant="primary" wire:click="export" loading="export">Export CSV</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            @if (in_array('dates', $definition->filters))
                <input type="date" wire:model.live="from" aria-label="From date" class="{{ $input }}">
                <span class="text-muted">to</span>
                <input type="date" wire:model.live="to" aria-label="To date" class="{{ $input }}">
            @endif
            @if ($divisions)<select wire:model.live="division" aria-label="Division" class="{{ $input }}"><option value="">All divisions</option>@foreach ($divisions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif
            @if ($departments)<select wire:model.live="department" aria-label="Department" class="{{ $input }}"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif
            @if ($employees)<select wire:model.live="employee" aria-label="Employee" class="{{ $input }} max-w-56"><option value="">All employees</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif
            @if ($definition->statuses)<select wire:model.live="status" aria-label="Status" class="{{ $input }}"><option value="">All statuses</option>@foreach ($definition->statuses as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>@endif
            @if (in_array('search', $definition->filters))<div class="w-full sm:w-48"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search" /></div>@endif
            <p class="ml-auto text-sm text-muted">{{ $rows->total() }} rows @if (in_array('dates', $definition->filters))· {{ $range['from'] }} to {{ $range['to'] }}@endif</p>
        </div>
        @if ($totals)
            <dl class="flex flex-wrap gap-x-6 gap-y-1 border-b border-line px-3 py-2 text-sm">
                @foreach ($totals as $label => $value)<div class="flex gap-1.5"><dt class="text-muted">{{ $label }}:</dt><dd class="font-semibold tabular-nums">{{ $value }}</dd></div>@endforeach
            </dl>
        @endif
        @if ($legend)<p class="border-b border-line px-3 py-2 text-xs text-muted">{{ $legend }}</p>@endif
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>@foreach ($headers as $h)<x-ui.th>{{ $h }}</x-ui.th>@endforeach</tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($rows as $i => $row)
                    <tr wire:key="rep-{{ $rows->currentPage() }}-{{ $i }}">@foreach ($row as $cell)<td class="whitespace-nowrap px-3 py-1.5">{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($headers) }}"><x-ui.empty-state title="No data for this report" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$rows" noun="rows" :count="false" />
    </x-ui.card>
</div>
