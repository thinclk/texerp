<div>
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <input type="date" wire:model.live="from" aria-label="From date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <span class="text-muted">to</span>
            <input type="date" wire:model.live="to" aria-label="To date" class="rounded border border-line bg-surface px-2 py-1.5 text-sm">
            <x-ui.button size="sm" wire:click="selectReady">Select all ready</x-ui.button>
            @if ($canOverride)<input type="text" wire:model="reason" placeholder="Override reason (optional)" aria-label="Override reason" class="w-56 rounded border border-line bg-surface px-2 py-1.5 text-sm">@endif
            <x-ui.button variant="primary" size="sm" wire:click="verify" loading="verify" :disabled="! $selected">Verify selected ({{ count($selected) }})</x-ui.button>
            <p class="ml-auto text-sm text-muted">{{ $page->total() }} awaiting verification</p>
        </div>
        <x-ui.table wire:loading.class="opacity-60">
            <thead><tr><x-ui.th><span class="sr-only">Select</span></x-ui.th><x-ui.th>Date</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Worked</x-ui.th><x-ui.th>Payable regular</x-ui.th><x-ui.th>Open exceptions</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($page as $r)
                    <tr wire:key="ver-{{ $r->id }}">
                        <td class="px-3 py-2"><input type="checkbox" wire:model.live="selected" value="{{ $r->id }}" aria-label="Select {{ $r->employee->display_name }} {{ $r->date->format('j M') }}"></td>
                        <td class="whitespace-nowrap px-3 py-2"><a href="{{ route('attendance.records.show', $r->id) }}" class="font-medium hover:underline underline-offset-2">{{ $r->date->format('j M Y') }}</a></td>
                        <td class="px-3 py-2">{{ $r->employee->display_name }} <span class="font-mono text-xs text-muted">{{ $r->employee->employee_code }}</span></td>
                        <td class="px-3 py-2">{{ $r->classificationLabel() }}</td>
                        <td class="px-3 py-2">{{ App\Modules\HR\Support\ShiftMath::hours($r->adjusted_minutes) }}</td>
                        <td class="px-3 py-2">{{ App\Modules\HR\Support\ShiftMath::hours($r->payable_minutes) }}</td>
                        <td class="px-3 py-2 text-xs">{{ implode(', ', array_map(fn ($c) => App\Modules\Attendance\Models\AttendanceException::TYPES[$c] ?? $c, $r->exception_codes)) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-ui.empty-state icon="check-circle" title="Nothing to verify" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$page" noun="records" :count="false" />
    </x-ui.card>
</div>
