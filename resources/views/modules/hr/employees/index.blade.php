<div>
    <x-ui.page-header title="Employees" :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for('hr-lifecycle', ['Employees' => null])">
        <x-slot:actions>
            @if ($canCreate)<x-ui.button variant="primary" icon="plus" :href="route('hr.employees.create')">New Employee</x-ui.button>@endif
            @if ($selectedCount > 0 && $canStatus)
                <x-ui.dropdown width="w-48">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions ({{ $selectedCount }})</x-ui.button></x-slot:trigger>
                    <x-ui.dropdown-item icon="check" wire:click="askBulk('active')">Set Active</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="ban" wire:click="askBulk('inactive')">Set Inactive</x-ui.dropdown-item>
                    <x-ui.dropdown-item icon="ban" wire:click="askBulk('suspended')">Suspend</x-ui.dropdown-item>
                </x-ui.dropdown>
            @endif
            <x-ui.dropdown width="w-56">
                <x-slot:trigger><x-ui.button icon="dots" aria-label="More options" title="More options"><span class="sr-only">More options</span></x-ui.button></x-slot:trigger>
                <x-ui.dropdown-item icon="refresh" wire:click="$refresh">Refresh list</x-ui.dropdown-item>
                @can('hr.employees.enter-existing')<x-ui.dropdown-item icon="plus" :href="route('hr.employees.import')">Import from Excel</x-ui.dropdown-item>@endcan
                <div class="border-t border-line px-3 py-2">
                    <p class="mb-1 text-xs font-semibold text-muted">Columns</p>
                    @foreach ($columnsAll as $key => $label)
                        @continue($key === 'epf' && ! $canEpf)
                        <label class="flex items-center gap-2 py-0.5 text-sm"><input type="checkbox" wire:model.live="columns" value="{{ $key }}" class="size-4 accent-[var(--tx-brand)]"> {{ $label }}</label>
                    @endforeach
                </div>
            </x-ui.dropdown>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="w-full sm:w-72"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search name, number or any code" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="employees" />
        </div>
        <x-ui.filter-chips :data="$builder" />

        <x-ui.table wire:loading.class="opacity-60">
            <thead>
                <tr>
                    <x-ui.th class="w-10"><input type="checkbox" wire:model.live="selectPage" aria-label="Select all on this page" class="size-4 accent-[var(--tx-brand)]"></x-ui.th>
                    @if ($selectedCount > 0)
                        <x-ui.th colspan="12" class="normal-case tracking-normal"><span class="flex items-center gap-3 text-xs font-semibold text-ink"><span><strong>{{ $selectedCount }}</strong> employees selected</span><button type="button" wire:click="clearSelection" class="text-brand hover:underline underline-offset-2">Clear</button></span></x-ui.th>
                    @else
                        @foreach ($columnsAll as $key => $label)
                            @continue(! isset($visible[$key]) || ($key === 'epf' && ! $canEpf))
                            @if (in_array($key, ['code', 'name', 'category', 'status', 'joined']))<x-ui.th :field="$key" :sort="$sort" :dir="$dir">{{ $label }}</x-ui.th>@else<x-ui.th>{{ $label }}</x-ui.th>@endif
                        @endforeach
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $e)
                    <tr wire:key="emp-{{ $e->id }}" class="hover:bg-surface-muted/60 {{ in_array((string) $e->id, $selected, true) ? 'bg-brand/5' : '' }}">
                        <td class="px-3 py-2"><input type="checkbox" wire:model.live="selected" value="{{ $e->id }}" aria-label="Select {{ $e->display_name }}" class="size-4 accent-[var(--tx-brand)]"></td>
                        @isset($visible['code'])<td class="px-3 py-2 font-mono text-xs">{{ $e->employee_code }}</td>@endisset
                        @isset($visible['name'])
                            <td class="px-3 py-2">
                                <span class="flex items-center gap-2">
                                    @if ($canPhoto && $e->photo_path)<img src="{{ route('hr.employees.photo', $e) }}" alt="" class="size-7 shrink-0 rounded-full object-cover" loading="lazy">
                                    @else<span class="grid size-7 shrink-0 place-items-center rounded-full bg-brand/15 text-[11px] font-semibold text-brand" aria-hidden="true">{{ $e->initials() }}</span>@endif
                                    <a href="{{ route('hr.employees.show', $e) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $e->display_name }}</a>
                                </span>
                            </td>
                        @endisset
                        @isset($visible['category'])<td class="px-3 py-2"><x-ui.badge :variant="$e->employment_category->badge()">{{ $e->employment_category->label() }}</x-ui.badge></td>@endisset
                        @if ($canEpf && isset($visible['epf']))<td class="px-3 py-2">@php $st = $e->epfState(); @endphp<x-ui.badge :variant="$st === 'registered' ? 'brand' : ($st === 'not_recorded' ? 'warning' : 'neutral')">{{ App\Modules\HR\Models\Employee::epfLabel($st) }}</x-ui.badge></td>@endif
                        @isset($visible['type'])<td class="px-3 py-2">{{ $e->employmentType?->name }}</td>@endisset
                        @isset($visible['division'])<td class="px-3 py-2">{{ $e->division?->name }}</td>@endisset
                        @isset($visible['department'])<td class="px-3 py-2">{{ $e->department?->name }}</td>@endisset
                        @isset($visible['section'])<td class="px-3 py-2">{{ $e->section?->name ?? '—' }}</td>@endisset
                        @isset($visible['designation'])<td class="px-3 py-2">{{ $e->designation?->name ?? '—' }}</td>@endisset
                        @isset($visible['status'])<td class="px-3 py-2"><x-ui.badge :variant="$e->status->badge()">{{ $e->status->label() }}</x-ui.badge></td>@endisset
                        @isset($visible['joined'])<td class="px-3 py-2 whitespace-nowrap">{{ $e->date_of_joining->format('j M Y') }}</td>@endisset
                        @isset($visible['confirmation'])
                            <td class="px-3 py-2 whitespace-nowrap">
                                @if ($e->isTemporary() && $e->expected_confirmation_date)
                                    <span class="{{ $e->expected_confirmation_date->isPast() ? 'text-danger' : '' }}">Due {{ $e->expected_confirmation_date->format('j M Y') }}</span>
                                @elseif ($e->confirmation_date)Confirmed {{ $e->confirmation_date->format('j M Y') }}@else<span class="text-muted">—</span>@endif
                            </td>
                        @endisset
                    </tr>
                @empty
                    <tr><td colspan="13"><x-ui.empty-state icon="users" title="No employees found" :description="($search || $builder['chips']) ? 'Try changing or clearing the filters.' : 'No employee has been recorded yet.'" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="employee" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.confirm :show="$bulk !== null" title="Change employment status" confirm="applyBulk" label="Confirm" cancel="clearBulk">
        <p>Set <strong>{{ $selectedCount }}</strong> selected employee(s) to <strong>{{ $bulk }}</strong>?</p>
        <p class="mt-2 text-muted">Each employee is changed through the normal rules; ones that cannot be changed are skipped and reported. User accounts are not touched.</p>
    </x-ui.confirm>
</div>
