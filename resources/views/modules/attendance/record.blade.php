@php $hm = fn (?int $m) => App\Modules\HR\Support\ShiftMath::hours($m); $at = fn ($d) => $d?->format('D j M H:i') ?? '—'; @endphp
<div>
    <x-ui.page-header :title="$record->employee->display_name.' · '.$record->date->format('j M Y')" :subtitle="$record->employee->employee_code"
        :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for('hr-time', ['Daily Attendance' => route('attendance.records.index'), $record->date->format('j M Y') => null])">
        <x-slot:badge>
            @include('modules.attendance._badges', ['r' => $record])
            <x-ui.badge :variant="$record->isVerified() ? 'success' : ($record->review_status === 'needs_review' ? 'warning' : 'neutral')">{{ $record::REVIEW[$record->review_status] }}</x-ui.badge>
        </x-slot:badge>
        <x-slot:actions>
            @if (($canProcess && ! $record->isVerified()) || ($canCorrect && ! $record->isVerified()) || ($canUnlock && $record->isVerified()))
                <x-ui.dropdown width="w-56">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions</x-ui.button></x-slot:trigger>
                    @if ($canProcess && ! $record->isVerified())<x-ui.dropdown-item icon="refresh" wire:click="reprocess">Reprocess</x-ui.dropdown-item>@endif
                    @if ($canCorrect && ! $record->isVerified())<x-ui.dropdown-item icon="pencil" :href="route('attendance.corrections.index', ['record' => $record->id])">Request correction</x-ui.dropdown-item>@endif
                    @if ($canUnlock && $record->isVerified())<x-ui.dropdown-item icon="lock" wire:click="$set('reopening', true)">Reopen</x-ui.dropdown-item>@endif
                </x-ui.dropdown>
            @endif
            <div class="flex items-center gap-1" role="group" aria-label="Browse records">
                @if ($previous)<x-ui.icon-button icon="chevron-left" label="Newer day" class="border border-line bg-surface" :href="route('attendance.records.show', $previous->id)" />
                @else<x-ui.icon-button icon="chevron-left" label="Newer day (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
                @if ($next)<x-ui.icon-button icon="chevron-right" label="Older day" class="border border-line bg-surface" :href="route('attendance.records.show', $next->id)" />
                @else<x-ui.icon-button icon="chevron-right" label="Older day (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
            </div>
            @if ($canVerify && ! $record->isVerified())<x-ui.button variant="primary" icon="check" wire:click="verify" loading="verify">Verify</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="array_filter(['details' => 'Attendance', 'punches' => 'Check-ins', 'exceptions' => 'Exceptions ('.$exceptions->whereIn('status', ['open', 'under_review'])->count().')', 'corrections' => 'Corrections', 'history' => $canHistory ? 'Revisions' : null])" :active="$tab" />

    @if ($tab === 'details')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Attendance" class="lg:col-span-2">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        'Shift' => $record->shift_name ?? 'None', 'Schedule status' => str($record->schedule_status)->headline(),
                        'Scheduled start' => $at($record->starts_at), 'Scheduled end' => $at($record->ends_at),
                        'First IN' => $at($record->first_in), 'Last OUT' => $at($record->last_out),
                        'Raw elapsed' => $hm($record->elapsed_minutes), 'Measured worked' => $hm($record->worked_minutes),
                        'Recorded breaks' => $hm($record->break_minutes), 'Adjusted attendance' => $hm($record->adjusted_minutes), 'Payable regular time' => $hm($record->payable_minutes), 'Payroll' => $record->payrollBlocker() ? 'Not ready: '.$record->payrollBlocker() : 'Ready',
                        'Scheduled paid breaks' => $hm($record->paid_break_minutes), 'Scheduled unpaid breaks' => $hm($record->unpaid_break_minutes),
                        'Arrival after start' => $record->late_minutes === null ? '—' : $record->late_minutes.' min (grace '.($record->snapshot['rules']['late_entry_grace_minutes'] ?? 0).')'.($record->is_late ? ' · late' : ''),
                        'Departure before end' => $record->early_minutes === null ? '—' : $record->early_minutes.' min (grace '.($record->snapshot['rules']['early_exit_grace_minutes'] ?? 0).')'.($record->is_early ? ' · early' : ''),
                        'Holiday' => $record->holiday_name ?? '—', 'Processing' => $record::PROCESSING[$record->processing_status],
                    ] as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <h3 class="mt-5 text-sm font-semibold">Candidate overtime (not approved, not payable)</h3>
                <dl class="mt-2 grid gap-3 text-sm sm:grid-cols-4">
                    @foreach (['Before start' => $record->ot_before_minutes, 'After end' => $record->ot_after_minutes, 'On holiday' => $record->ot_holiday_minutes, 'Other' => $record->ot_other_minutes] as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd>{{ $value }} min</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.record-info :record="$record">
                <div><dt class="text-xs text-muted">Home division / department</dt><dd>{{ $record->division?->name }} / {{ $record->department?->name }}</dd></div>
                <div><dt class="text-xs text-muted">Worked for</dt><dd>{{ $record->workDivision ? $record->workDivision->name.' / '.($record->workDepartment?->name ?? '—') : 'Undetermined' }}</dd></div>
                <div><dt class="text-xs text-muted">Calendar</dt><dd>{{ $record->snapshot['calendar'] ?? '—' }}</dd></div>
                <div><dt class="text-xs text-muted">Revision</dt><dd>{{ $record->revision }}</dd></div>
                <div><dt class="text-xs text-muted">Processed</dt><dd>{{ $record->processed_at->format('j M Y H:i') }}</dd></div>
                @if ($record->isVerified())<div><dt class="text-xs text-muted">Verified</dt><dd>{{ $record->verifier?->name }} · {{ $record->verified_at->format('j M Y H:i') }}@if ($record->override_reason)<br><span class="text-warning">Override: {{ $record->override_reason }}</span>@endif</dd></div>@endif
            </x-ui.record-info>
        </div>
    @elseif ($tab === 'punches')
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Time</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Source</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Used</x-ui.th><x-ui.th>Note</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($punches as $p)
                        <tr wire:key="p-{{ $p->id }}">
                            <td class="whitespace-nowrap px-3 py-2">{{ $at($p->occurred_at) }}</td>
                            <td class="px-3 py-2">{{ $p::TYPES[$p->punch_type] }}</td>
                            <td class="px-3 py-2">{{ $p::SOURCES[$p->source_type] }}{{ $p->device ? ' · '.$p->device->name : '' }}{{ $p->source_type === 'manual' ? ' · '.($p->creator?->name ?? '') : '' }}</td>
                            <td class="px-3 py-2">{{ $p::STATUSES[$p->status] }}</td>
                            <td class="px-3 py-2">{{ isset($used[$p->id]) ? 'Yes' : 'No' }}</td>
                            <td class="px-3 py-2 text-xs">{{ $p->exclusion_reason ?? $p->reason ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-ui.empty-state title="No check-ins to show" description="There are none for this day, or you may not view raw check-ins." /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @elseif ($tab === 'exceptions')
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Type</x-ui.th><x-ui.th>Severity</x-ui.th><x-ui.th>Detail</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Note</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($exceptions as $x)
                        <tr wire:key="x-{{ $x->id }}"><td class="px-3 py-2">{{ $x::TYPES[$x->type] }}</td><td class="px-3 py-2"><x-ui.badge :variant="$x->severity === 'critical' ? 'danger' : 'warning'">{{ ucfirst($x->severity) }}</x-ui.badge></td><td class="px-3 py-2">{{ $x->message }}</td><td class="px-3 py-2">{{ $x::STATUSES[$x->status] }}{{ $x->reviewer ? ' · '.$x->reviewer->name : '' }}</td><td class="px-3 py-2 text-xs">{{ $x->note }}</td></tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state icon="check-circle" title="No exceptions" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @elseif ($tab === 'corrections')
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Type</x-ui.th><x-ui.th>Proposed</x-ui.th><x-ui.th>Reason</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Requested / reviewed</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($corrections as $c)
                        <tr wire:key="c-{{ $c->id }}"><td class="px-3 py-2">{{ $c::TYPES[$c->type] }}</td><td class="px-3 py-2">{{ $c->type === 'times' ? 'IN '.$at($c->proposed_in).' · OUT '.$at($c->proposed_out) : App\Modules\Attendance\Models\Record::CLASSIFICATIONS[$c->proposed_classification] }}</td><td class="px-3 py-2">{{ $c->reason }}</td><td class="px-3 py-2">{{ $c::STATUSES[$c->status] }}</td><td class="px-3 py-2 text-xs">{{ $c->requester?->name }} / {{ $c->reviewer?->name ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty-state title="No corrections" /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>When</x-ui.th><x-ui.th>Event</x-ui.th><x-ui.th>Rev.</x-ui.th><x-ui.th>IN</x-ui.th><x-ui.th>OUT</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>By</x-ui.th><x-ui.th>Note</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($revisions as $v)
                        <tr wire:key="v-{{ $v->id }}"><td class="whitespace-nowrap px-3 py-2">{{ $v->created_at->format('j M Y H:i') }}</td><td class="px-3 py-2">{{ ucfirst($v->event) }}</td><td class="px-3 py-2">{{ $v->revision }}</td><td class="px-3 py-2">{{ substr($v->data['first_in'] ?? '—', 0, 16) }}</td><td class="px-3 py-2">{{ substr($v->data['last_out'] ?? '—', 0, 16) }}</td><td class="px-3 py-2">{{ App\Modules\Attendance\Models\Record::CLASSIFICATIONS[$v->data['classification']] ?? '—' }}</td><td class="px-3 py-2">{{ $v->creator?->name ?? 'System' }}</td><td class="px-3 py-2 text-xs">{{ $v->note }}</td></tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @endif

    @include('modules.organisation._timeline', ['activity' => $activity, 'hasMoreActivity' => $hasMoreActivity])

    <x-ui.modal :show="$reopening" title="Reopen verified attendance">
        <x-form.field label="Reason" name="reason" required><x-form.input name="reason" wire:model="reason" /></x-form.field>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="reopen">Reopen</x-ui.button></x-slot:footer>
    </x-ui.modal>
    <x-ui.modal :show="$overriding" title="Verify with override">
        <p class="mb-3">This record is pending or has critical exceptions. Verifying it anyway records your reason.</p>
        <x-form.field label="Reason" name="reason" required><x-form.input name="reason" wire:model="reason" /></x-form.field>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="verify">Verify</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
