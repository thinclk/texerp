@php $month = $view === 'month'; @endphp
<div>
    <x-ui.page-header title="Shift Roster" subtitle="What is planned. It does not show who attended."
        :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for('hr-time', ['Shift Roster' => null])">
        <x-slot:actions>
            @if ($canSchedule && $selected)
                <x-ui.button variant="primary" icon="plus" wire:click="openSchedule">Schedule {{ count($selected) }} selected</x-ui.button>
                <x-ui.button wire:click="openCopy">Copy schedule</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <div class="flex items-center gap-1" role="group" aria-label="Period">
                <x-ui.icon-button icon="chevron-left" label="Previous period" class="border border-line" wire:click="step(-1)" />
                <x-ui.button size="sm" wire:click="goToday">Today</x-ui.button>
                <x-ui.icon-button icon="chevron-right" label="Next period" class="border border-line" wire:click="step(1)" />
            </div>
            <h2 class="text-sm font-semibold">{{ $month ? $from->format('F Y') : $from->format('j M').' – '.$to->format('j M Y') }}</h2>
            <x-ui.button size="sm" :variant="$month ? 'secondary' : 'primary'" wire:click="$set('view', 'week')">Week</x-ui.button>
            <x-ui.button size="sm" :variant="$month ? 'primary' : 'secondary'" wire:click="$set('view', 'month')">Month</x-ui.button>
            <div class="w-full sm:w-56"><x-ui.search wire:model.live.debounce.300ms="search" placeholder="Search employees" /></div>
            <x-ui.filter-button :data="$builder" />
            @if ($search !== '' || $builder['chips'])<x-ui.button variant="ghost" size="sm" wire:click="clearFilters" icon="x">Clear</x-ui.button>@endif
            <x-ui.record-count :paginator="$page" noun="employees" />
        </div>
        <x-ui.filter-chips :data="$builder" />

        <div class="relative overflow-x-auto" wire:loading.class="opacity-60">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="sticky left-0 z-10 border-b border-line bg-surface-muted px-2 py-2 text-left text-xs font-semibold uppercase text-muted">Employee</th>
                        @foreach ($days as $d)
                            <th scope="col" class="border-b border-line bg-surface-muted px-0.5 py-1 text-center text-xs font-semibold {{ $d->isToday() ? 'text-brand' : 'text-muted' }}">
                                <span class="block">{{ $month ? substr($d->format('D'), 0, 1) : $d->format('D') }}</span><span class="block tabular-nums">{{ $d->day }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($page as $e)
                        <tr wire:key="r-{{ $e->id }}">
                            <th scope="row" class="sticky left-0 z-10 w-40 min-w-40 bg-surface px-2 py-1 text-left font-normal sm:w-56 sm:min-w-56">
                                <label class="flex items-center gap-2">
                                    @if ($canSchedule)<input type="checkbox" value="{{ $e->id }}" wire:model.live="selected" class="size-4 accent-[var(--tx-brand)]" aria-label="Select {{ $e->display_name }}">@endif
                                    <span class="min-w-0"><a href="{{ route('hr.employees.show', $e->id) }}" class="block truncate font-medium hover:text-brand hover:underline">{{ $e->display_name }}</a><span class="block font-mono text-xs text-muted">{{ $e->employee_code }}</span></span>
                                </label>
                            </th>
                            @foreach ($days as $d)
                                @php $s = $schedules[$e->id][$d->toDateString()]; @endphp
                                <td class="px-0.5 py-1 {{ $month ? 'min-w-9' : 'min-w-20' }}">
                                    <button type="button" wire:click="openCell({{ $e->id }}, '{{ $s->date }}')" class="block w-full focus-visible:outline-2 focus-visible:outline-brand"
                                            title="{{ $d->format('D j M') }}: {{ $s->statusLabel() }}{{ $s->shiftName ? ' · '.$s->shiftName : '' }}{{ $s->holidayName ? ' · '.$s->holidayName : '' }}"
                                            aria-label="{{ $e->display_name }}, {{ $d->format('j M') }}: {{ $s->statusLabel() }} {{ $s->shiftName }}{{ $s->isOverride() ? ', manual override' : '' }}">
                                        @include('modules.hr.scheduling._cell', ['s' => $s, 'compact' => $month])
                                    </button>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($days) + 1 }}"><x-ui.empty-state icon="clipboard" title="No employees" description="Nobody matches this view." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line px-3 py-2 text-xs text-muted">
            <span>Shift code = day shift</span><span>☾ = night (overnight) shift</span><span>Off = weekly off</span><span>PH = public holiday</span><span>CH = company holiday</span><span>? = no shift assigned</span><span>Green outline = holiday work</span><span>* = manual override</span>
        </div>
        <x-ui.pagination :paginator="$page" noun="employee" :count="false" :per-page="true" />
    </x-ui.card>

    <x-ui.modal :show="$modal === 'cell' && $cell" :title="$cell ? $cell['employee']->display_name.' — '.\Carbon\CarbonImmutable::parse($cellDate)->format('D, j M Y') : ''">
        @if ($cell)
            @php $s = $cell['schedule']; $editable = $canOverride && $cellDate >= today()->toDateString(); @endphp
            <dl class="mb-4 grid grid-cols-2 gap-2">
                <div><dt class="text-xs text-muted">Status</dt><dd>{{ $s->statusLabel() }}@if ($s->holidayName) <span class="text-muted">· {{ $s->holidayName }}</span>@endif</dd></div>
                <div><dt class="text-xs text-muted">Shift</dt><dd>{{ $s->shiftName ?? '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Hours</dt><dd>{{ $s->startsAt ? $s->startsAt->format('j M H:i').' – '.$s->endsAt->format('j M H:i') : '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Source</dt><dd>{{ ['override' => 'Manual override', 'assignment' => 'Default shift', 'calendar_default' => 'Calendar default', 'none' => '—'][$s->source] }}</dd></div>
                <div class="col-span-2"><dt class="text-xs text-muted">Calendar</dt><dd>{{ $s->calendarName ?? '—' }}</dd></div>
            </dl>
            @if ($editable)
                <div class="space-y-3 border-t border-line pt-3">
                    @if ($s->holidayType)<p class="text-warning">This is a {{ strtolower($s->statusLabel() === 'Holiday work' ? 'non-working day' : $s->statusLabel()) }}. Choosing a shift schedules holiday work; the day stays classified as it is.</p>@endif
                    <x-form.field label="Schedule" name="form.kind"><x-form.select name="form.kind" wire:model.live="form.kind"><option value="shift">Work a shift</option><option value="rest">Rest day</option></x-form.select></x-form.field>
                    @if (($form['kind'] ?? '') === 'shift')<x-form.field label="Shift" name="form.shift_type_id" required><x-form.select create="shift-types" name="form.shift_type_id" wire:model="form.shift_type_id"><option value="">Select…</option>@foreach ($shifts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>@endif
                    <x-form.field label="Reason" name="form.reason" required><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
                    <x-form.field label="Notes (optional)" name="form.notes"><x-form.input name="form.notes" wire:model="form.notes" /></x-form.field>
                    <x-form.error name="form.dates" />
                </div>
            @endif
            @if ($history->isNotEmpty())
                <h3 class="mt-4 text-xs font-semibold uppercase text-muted">Revisions</h3>
                <ul class="divide-y divide-line">
                    @foreach ($history as $h)
                        <li class="flex items-start justify-between gap-2 py-1.5 text-xs">
                            <span>{{ $h->kind === 'rest' ? 'Rest day' : $h->shiftType?->name }} · {{ $h->reason }}<span class="block text-muted">{{ $h->author?->name }} · {{ $h->created_at->format('j M H:i') }} · {{ $h->status }}</span></span>
                            @if ($canCancel && $h->status === 'active' && ! $h->date->isBefore(today()))<x-ui.button size="sm" wire:click="cancelEntry({{ $h->id }})" wire:confirm="Cancel this override?">Cancel override</x-ui.button>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
        <x-slot:footer><x-ui.button wire:click="closeModal">Close</x-ui.button>@if ($cell && $canOverride && $cellDate >= today()->toDateString())<x-ui.button variant="primary" wire:click="saveCell" loading="saveCell">Save</x-ui.button>@endif </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$modal === 'schedule'" title="Schedule selected employees" max-width="max-w-lg">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.field label="Schedule" name="form.kind"><x-form.select name="form.kind" wire:model.live="form.kind"><option value="shift">Work a shift</option><option value="rest">Rest day</option></x-form.select></x-form.field>
            @if (($form['kind'] ?? '') === 'shift')<x-form.field label="Shift" name="form.shift_type_id" required><x-form.select create="shift-types" name="form.shift_type_id" wire:model="form.shift_type_id"><option value="">Select…</option>@foreach ($shifts as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>@else<div></div>@endif
            <x-form.field label="From" name="form.from" required><x-form.input name="form.from" type="date" wire:model="form.from" /></x-form.field>
            <x-form.field label="To" name="form.to" required><x-form.input name="form.to" type="date" wire:model="form.to" /></x-form.field>
            <fieldset class="sm:col-span-2"><legend class="mb-1 text-xs font-medium">On these weekdays</legend>
                <div class="flex flex-wrap gap-3">@foreach (App\Modules\HR\Models\WorkingCalendar::WEEKDAYS as $n => $name)<label class="flex items-center gap-1"><input type="checkbox" value="{{ $n }}" wire:model="form.weekdays" class="size-4 accent-[var(--tx-brand)]">{{ substr($name, 0, 3) }}</label>@endforeach</div>
            </fieldset>
            <x-form.field label="Reason" name="form.reason" required class="sm:col-span-2"><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
        </div>
        <p class="mt-2 text-xs text-muted">Days that are a weekly off or holiday are scheduled as holiday work.</p>
        <x-form.error name="form.dates" /><x-form.error name="form.employee_ids" />
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveSchedule" loading="saveSchedule">Schedule</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$modal === 'copy'" title="Copy schedule to a later period">
        <p class="mb-3 text-muted">Copies the manual entries of the selected employees. Default shifts carry over by themselves.</p>
        <div class="space-y-3">
            @foreach (['source_from' => 'Copy from', 'source_to' => 'Copy until', 'target_from' => 'New period starts'] as $f => $label)
                <x-form.field :label="$label" :name="'form.'.$f" required><x-form.input :name="'form.'.$f" type="date" wire:model="form.{{ $f }}" /></x-form.field>
            @endforeach
            <x-form.error name="form.dates" /><x-form.error name="form.shift_type_id" />
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveCopy" loading="saveCopy">Copy</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
