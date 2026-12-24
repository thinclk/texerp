<div>
    <x-ui.page-header title="Temporary Assignments" subtitle="Short-term work in another division or section. The permanent home assignment is not affected. Create one from the employee’s record."
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Temporary Assignments' => null]" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="assignments" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Assigned to</x-ui.th><x-ui.th>Starts</x-ui.th><x-ui.th>Ends</x-ui.th><x-ui.th>Phase</x-ui.th><x-ui.th>Reason</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $a)
                    @php $phase = $a->phase(); @endphp
                    <tr wire:key="as-{{ $a->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><a href="{{ route('hr.employees.show', $a->employee_id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $a->employee?->display_name }}</a><span class="block font-mono text-xs text-muted">{{ $a->employee?->employee_code }}</span></td>
                        <td class="px-3 py-2 text-xs">{{ collect([$a->division?->name, $a->location?->name, $a->section?->name, $a->department?->name])->filter()->implode(' · ') }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $a->starts_at->format('j M Y H:i') }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $a->ends_at?->format('j M Y H:i') ?? 'open' }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($phase) { 'current' => 'success', 'upcoming' => 'warning', default => 'neutral' }">{{ ucfirst($phase) }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-xs">{{ $a->reason ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">@if ($canCancel && in_array($phase, ['upcoming', 'current']))<x-ui.button size="sm" wire:click="cancel({{ $a->id }})" wire:confirm="{{ $phase === 'upcoming' ? 'Cancel this assignment?' : 'End this assignment now?' }}">{{ $phase === 'upcoming' ? 'Cancel' : 'End now' }}</x-ui.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="clipboard" title="No temporary assignments" description="Nothing recorded for this view." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="assignment" :count="false" :per-page="true" />
    </x-ui.card>
</div>
