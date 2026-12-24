<div>
    <x-ui.page-header title="Employment Confirmations" subtitle="Confirmation never happens automatically: a passed date only shows the employee as overdue."
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Employment Confirmations' => null]" />

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="inline-flex overflow-hidden rounded border border-line text-sm" role="group" aria-label="Confirmation list">
                @foreach ($views as $key => $label)
                    <button type="button" wire:click="$set('view', '{{ $key }}')" class="px-3 py-1.5 {{ $loop->first ? '' : 'border-l border-line' }} {{ $view === $key ? 'bg-brand/10 font-medium text-brand' : 'text-muted hover:bg-surface-muted' }}" aria-pressed="{{ $view === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            <div class="w-full sm:w-64"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="employees" />
        </div>
        <x-ui.filter-chips :data="$builder" />
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr>
                <x-ui.th>Code</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Division · Department</x-ui.th><x-ui.th>Joined</x-ui.th>
                <x-ui.th>{{ $view === 'completed' ? 'Confirmed on' : 'Expected confirmation' }}</x-ui.th><x-ui.th>Extensions</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th>
            </tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $e)
                    @php $due = $e->expected_confirmation_date; $days = $due ? today()->diffInDays($due, false) : null; @endphp
                    <tr wire:key="c-{{ $e->id }}" class="hover:bg-surface-muted/60">
                        <td class="px-3 py-2 font-mono text-xs">{{ $e->employee_code }}</td>
                        <td class="px-3 py-2"><a href="{{ route('hr.employees.show', $e) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $e->display_name }}</a></td>
                        <td class="px-3 py-2">{{ $e->division?->name }} · {{ $e->department?->name }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">{{ $e->date_of_joining->format('j M Y') }}</td>
                        <td class="px-3 py-2 whitespace-nowrap">
                            @if ($view === 'completed'){{ $e->confirmation_date?->format('j M Y') }}
                            @elseif ($due){{ $due->format('j M Y') }}
                                @if ($days < 0)<x-ui.badge variant="danger">{{ abs($days) }} day(s) overdue</x-ui.badge>
                                @elseif ($days <= $reminderDays)<x-ui.badge variant="warning">In {{ $days }} day(s)</x-ui.badge>@endif
                            @else<span class="text-muted">not set</span>@endif
                        </td>
                        <td class="px-3 py-2">{{ $e->confirmation_extensions ?: '—' }}</td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            @if ($view !== 'completed')
                                @if ($canConfirm && $access->can(auth()->user(), 'hr.confirmations.confirm', $e))<x-ui.button size="sm" variant="primary" wire:click="open('confirm', {{ $e->id }})">Confirm</x-ui.button>@endif
                                @if ($canExtend && $access->can(auth()->user(), 'hr.confirmations.extend', $e))<x-ui.button size="sm" wire:click="open('extend', {{ $e->id }})">Extend</x-ui.button>@endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="check-circle" title="Nothing here" description="No employees match this list." /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="employee" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$modal === 'confirm'" title="Confirm employment" max-width="max-w-lg">
        <p class="mb-3 text-sm text-muted">{{ $target?->display_name }} becomes <strong>Permanent</strong>; the temporary code {{ $target?->employee_code }} stays searchable.</p>
        <div class="grid gap-4 text-sm">
            @include('modules.hr._f', ['label' => 'Confirmation effective date', 'path' => 'modalForm.effective_date', 'type' => 'date', 'required' => true])
            @if ($canAssignCode)@include('modules.hr._f', ['label' => 'Permanent employee code (optional)', 'path' => 'modalForm.employee_code', 'hint' => 'Blank = next in series ('.($modalForm['suggested'] ?? '').').'])
            @else<p>Next permanent code: <span class="font-mono">{{ $modalForm['suggested'] ?? '' }}</span></p>@endif
            @include('modules.hr._f', ['label' => 'Note (optional)', 'path' => 'modalForm.notes', 'type' => 'textarea'])
        </div>
        <x-slot:footer><x-ui.button wire:click="close">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submit" loading="submit">Confirm employment</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$modal === 'extend'" title="Extend temporary period">
        <p class="mb-3 text-sm text-muted">{{ $target?->display_name }} · currently {{ $target?->expected_confirmation_date?->format('j M Y') ?? 'not set' }}</p>
        <div class="grid gap-4 text-sm">
            @include('modules.hr._f', ['label' => 'New expected confirmation date', 'path' => 'modalForm.new_date', 'type' => 'date', 'required' => true])
            @include('modules.hr._f', ['label' => 'Reason', 'path' => 'modalForm.reason', 'type' => 'textarea', 'required' => true])
        </div>
        <x-slot:footer><x-ui.button wire:click="close">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submit" loading="submit">Save</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
