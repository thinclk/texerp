<div>
    @unless ($embedded)
    <x-ui.page-header title="Attendance Processing" subtitle="Builds daily attendance from check-ins and the schedule. Running it again never duplicates records." :breadcrumbs="$breadcrumbs" />
    @endunless

    <x-ui.card title="What to process" class="mb-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-form.field label="From" name="form.from" required><x-form.input name="form.from" type="date" wire:model.live="form.from" /></x-form.field>
            <x-form.field label="To" name="form.to" required hint="Up to 62 days."><x-form.input name="form.to" type="date" wire:model.live="form.to" /></x-form.field>
            <x-form.field label="Division" name="form.division_id"><x-form.select name="form.division_id" wire:model.live="form.division_id"><option value="">All in my scope</option>@foreach ($divisions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Department" name="form.department_id"><x-form.select name="form.department_id" wire:model.live="form.department_id"><option value="">All in my scope</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Selected employees (optional)" name="form.employee_ids" class="sm:col-span-2" hint="Hold Ctrl to choose several.">
                <select multiple size="6" wire:model.live="form.employee_ids" id="form.employee_ids" class="w-full rounded border border-line bg-surface px-2 py-1 text-sm">@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            </x-form.field>
        </div>
        <div class="mt-3 flex gap-2">
            <x-ui.button wire:click="preview" loading="preview">Preview</x-ui.button>
            <x-ui.button variant="primary" wire:click="process" loading="process">Process</x-ui.button>
            <span wire:loading wire:target="preview,process" class="self-center text-sm text-muted">Working…</span>
        </div>
    </x-ui.card>

    @if ($result)
        <x-ui.card :title="$simulated ? 'Preview (nothing was saved)' : 'Result'" class="mb-4" :padding="false">
            <div class="flex flex-wrap gap-4 p-3 text-sm">
                <span>Employees: <strong>{{ $result['employees'] }}</strong></span>
                @foreach (['created' => 'New records', 'updated' => 'Updated', 'unchanged' => 'Unchanged', 'exceptions' => 'Exceptions found', 'skipped' => 'Skipped (future, not started or not employed)', 'locked' => 'Verified / locked', 'errors' => 'Errors'] as $key => $label)
                    <span>{{ $label }}: <strong>{{ $result['counts'][$key] }}</strong></span>
                @endforeach
            </div>
            @foreach ($result['errors'] as $error)<p class="px-3 pb-1 text-sm text-danger">{{ $error }}</p>@endforeach
            @if ($simulated && $result['rows'])
                <x-ui.table>
                    <thead><tr><x-ui.th>Employee</x-ui.th><x-ui.th>Date</x-ui.th><x-ui.th>Would be</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th>Worked</x-ui.th><x-ui.th>Exceptions</x-ui.th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($result['rows'] as $i => $row)
                            <tr wire:key="sim-{{ $i }}"><td class="px-3 py-1.5">{{ $row['employee'] }} <span class="font-mono text-xs text-muted">{{ $row['code'] }}</span></td><td class="px-3 py-1.5">{{ $row['date'] }}</td><td class="px-3 py-1.5">{{ $row['change'] }}</td><td class="px-3 py-1.5">{{ $row['classification'] }}</td><td class="px-3 py-1.5">{{ App\Modules\HR\Support\ShiftMath::hours($row['worked']) }}</td><td class="px-3 py-1.5 text-xs">{{ implode(', ', $row['exceptions']) }}</td></tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
                <p class="px-3 py-2 text-xs text-muted">The first 50 employee-days are listed.</p>
            @endif
        </x-ui.card>
    @endif

    <x-ui.card title="Processing history" :padding="false">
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
</div>
