<div>
    <x-ui.page-header title="Employee Transfers" subtitle="Permanent moves. Start a transfer from the employee’s record (Actions → Transfer employee)."
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Employee Transfers' => null]" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="transfers" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Effective</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>From</x-ui.th><x-ui.th>To</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Reason</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $t)
                    @php
                        $from = collect([$t->fromLocation?->name, $t->fromDivision?->name, $t->fromSection?->name, $t->fromDepartment?->name, $t->fromDesignation?->name, $t->fromManager ? 'Mgr: '.$t->fromManager->display_name : null])->filter()->implode(' · ');
                        $to = collect([$t->toLocation?->name, $t->toDivision?->name, $t->toSection?->name, $t->toDepartment?->name, $t->toDesignation?->name, $t->toManager ? 'Mgr: '.$t->toManager->display_name : null])->filter()->implode(' · ');
                    @endphp
                    <tr wire:key="t-{{ $t->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2 whitespace-nowrap">{{ $t->effective_date->format('j M Y') }}</td>
                        <td class="px-3 py-2"><a href="{{ route('hr.employees.show', $t->employee_id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $t->employee?->display_name }}</a><span class="block font-mono text-xs text-muted">{{ $t->employee?->employee_code }}</span></td>
                        <td class="px-3 py-2 text-xs">{{ $from ?: '—' }}</td>
                        <td class="px-3 py-2 text-xs">{{ $to ?: '—' }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="$t->status === 'applied' ? 'success' : ($t->status === 'pending' ? 'warning' : 'neutral')">{{ ucfirst($t->status) }}</x-ui.badge></td>
                        <td class="px-3 py-2 text-xs">{{ $t->reason ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">@if ($canCancel && $t->status === 'pending')<x-ui.button size="sm" wire:click="cancel({{ $t->id }})" wire:confirm="Cancel this pending transfer?">Cancel</x-ui.button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="refresh" title="No transfers" description="No transfer has been recorded." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="transfer" :count="false" :per-page="true" />
    </x-ui.card>
</div>
