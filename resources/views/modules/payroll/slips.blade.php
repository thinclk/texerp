<div>
    <x-ui.page-header title="Salary Slips" :breadcrumbs="$breadcrumbs" />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <div class="w-44"><x-form.input name="month" type="month" wire:model.live="month" aria-label="Month" /></div>
            <x-ui.record-count :paginator="$page" noun="slips" />
        </div>
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Period</x-ui.th><x-ui.th>Net pay</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $s)
                    <tr wire:key="slip-{{ $s->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2"><a class="font-medium hover:text-brand hover:underline underline-offset-2" href="{{ route('payroll.slips.show', $s->id) }}" target="_blank">{{ $s->employee->display_name }}</a> <span class="block font-mono text-xs text-muted">{{ $s->employee->employee_code }}</span></td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $s->period_start->format('j M Y') }} – {{ $s->period_end->format('j M Y') }}</td>
                        <td class="px-3 py-2 tabular-nums">{{ number_format((float) $s->net, 2) }}</td>
                        <td class="px-3 py-2"><x-ui.badge :variant="match ($s->status) { 'finalised' => 'success', 'reversed' => 'danger', default => 'warning' }">{{ $s->paid_at ? 'Paid' : ucfirst($s->status) }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-ui.empty-state icon="clipboard" title="No salary slips" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="slips" :count="false" />
    </x-ui.card>
</div>
