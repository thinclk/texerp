<div>
    <x-ui.page-header title="Attendance Processing" subtitle="Process check-ins, resolve problems, then verify. Verified days feed payroll." :breadcrumbs="$breadcrumbs" />
    <x-ui.tabs :tabs="$tabs" :active="$active" />

    @if ($active === 'overview')
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($figures as $label => $value)<x-workspace.stat :label="$label" :value="$value" />@endforeach
        </div>
    @elseif ($active === 'process')
        <livewire:attendance.processing.run :embedded="true" wire:key="tab-process" />
    @elseif ($active === 'exceptions')
        <livewire:attendance.exceptions.index :embedded="true" wire:key="tab-exceptions" />
    @elseif ($active === 'corrections')
        <livewire:attendance.corrections.index :embedded="true" wire:key="tab-corrections" />
    @elseif ($active === 'verification')
        <livewire:attendance.verification wire:key="tab-verification" />
    @else
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>When</x-ui.th><x-ui.th>Period</x-ui.th><x-ui.th>By</x-ui.th><x-ui.th>Employees</x-ui.th><x-ui.th>New</x-ui.th><x-ui.th>Updated</x-ui.th><x-ui.th>Unchanged</x-ui.th><x-ui.th>Locked</x-ui.th><x-ui.th>Errors</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($history as $h)
                        <tr wire:key="run-{{ $h->id }}"><td class="whitespace-nowrap px-3 py-2">{{ $h->created_at->format('j M Y H:i') }}</td><td class="whitespace-nowrap px-3 py-2">{{ $h->from_date->format('j M Y') }} – {{ $h->to_date->format('j M Y') }}</td><td class="px-3 py-2">{{ $h->creator?->name }}</td>@foreach (['employees', 'created', 'updated', 'unchanged', 'locked', 'errors'] as $key)<td class="px-3 py-2">{{ $h->counts[$key] ?? 0 }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="9"><x-ui.empty-state title="Nothing processed yet" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
            <x-ui.pagination :paginator="$history" noun="runs" />
        </x-ui.card>
    @endif
</div>
