<div>
    <x-ui.page-header title="Attendance Dashboard" :subtitle="\Carbon\Carbon::parse($day)->format('l, j F Y')" :breadcrumbs="$breadcrumbs" />

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <x-form.field label="Date" name="date"><x-form.input name="date" type="date" wire:model.live="date" /></x-form.field>
        <x-form.field label="Division" name="division"><x-form.select name="division" wire:model.live="division"><option value="">All divisions</option>@foreach ($divisions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
        <x-form.field label="Department" name="department"><x-form.select name="department" wire:model.live="department"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
    </div>

    <p class="mb-3 text-sm text-muted">{{ $f['processed'] }} record(s) processed for this date. Metrics overlap: for example, a late employee is normally also counted as present. A check-in does not mean the person is on site now.</p>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" wire:loading.class="opacity-60">
        @foreach ([
            'expected' => ['Expected to work', 'Scheduled on this date'],
            'with_checkins' => ['With check-ins', 'At least one punch dated this day'],
            'present' => ['Present', 'Processed as present'],
            'absent' => ['Absent', 'Only after source data is confirmed complete'],
            'pending' => ['Pending', 'In progress, incomplete or awaiting data'],
            'late' => ['Late entries', 'Beyond the grace period'],
            'early' => ['Early exits', 'Beyond the grace period'],
            'missing' => ['Missing punches', 'Missing IN, OUT or all'],
            'holiday' => ['Holiday attendance', 'Punches on a holiday or weekly off'],
            'unverified' => ['Unverified records', 'Processed, not yet verified'],
            'open_exceptions' => ['Open exceptions', 'Open or under review'],
            'unmatched' => ['Unmatched check-ins', 'All dates; needs mapping or exclusion'],
        ] as $key => [$label, $hint])
            @continue($f[$key] === null)
            <x-ui.card>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $f[$key] }}</p>
                <p class="text-xs text-muted">{{ $hint }}</p>
            </x-ui.card>
        @endforeach
    </div>

    @if ($f['last_import'])<p class="mt-4 text-sm text-muted">Last completed CSV import: {{ \Carbon\Carbon::parse($f['last_import'])->format('j M Y H:i') }}</p>@endif
</div>
