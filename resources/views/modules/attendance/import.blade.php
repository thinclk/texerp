<div>
    <x-ui.page-header title="Import check-ins" subtitle="Upload a CSV file of punches. Nothing is stored until you confirm the preview." :breadcrumbs="$breadcrumbs">
        <x-slot:actions>@if ($headers || $result)<x-ui.button wire:click="startOver">Start over</x-ui.button>@endif </x-slot:actions>
    </x-ui.page-header>

    @if ($result)
        <x-ui.alert type="success" class="mb-4">
            <strong>{{ $result->filename }}</strong>: {{ $result->total_rows }} rows, {{ $result->imported_rows }} stored, {{ $result->duplicate_rows }} duplicates skipped,
            {{ $result->unmatched_rows }} unmatched, {{ $result->invalid_rows }} invalid. Process the affected dates to update daily attendance.
        </x-ui.alert>
    @endif

    <x-ui.card title="1. Choose a file" class="mb-4">
        <input type="file" wire:model="file" accept=".csv,.txt" aria-label="CSV file" class="text-sm">
        <p class="mt-1 text-xs text-muted">CSV (comma, semicolon or tab) with a header row, up to 10 MB.</p>
        <x-form.error name="file" />
        <p wire:loading wire:target="file" class="text-sm text-muted">Reading…</p>
    </x-ui.card>

    @if ($headers)
        <x-ui.card title="2. Map the columns" class="mb-4">
            <div class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($fields as $key => $label)
                    <x-form.field :label="$label.($key === 'identifier' ? '' : ' (optional)')" name="options.columns.{{ $key }}" :required="$key === 'identifier'">
                        <x-form.select name="options.columns.{{ $key }}" wire:model.live="options.columns.{{ $key }}">
                            <option value="">Not in file</option>
                            @foreach ($headers as $i => $h)<option value="{{ $i }}">{{ $h !== '' ? $h : 'Column '.($i + 1) }}</option>@endforeach
                        </x-form.select>
                    </x-form.field>
                @endforeach
            </div>
            <div class="mt-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <x-form.field label="Device (if no device column)" name="options.device_id" hint="Identifiers mapped on a device only match when that device is chosen."><x-form.select name="options.device_id" wire:model.live="options.device_id"><option value="">No device</option>@foreach ($devices as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
                <x-form.field label="Time zone of the file" name="options.timezone" required><x-form.input name="options.timezone" wire:model.live.blur="options.timezone" /></x-form.field>
                <x-form.field label="Date format" name="options.date_format" required><x-form.select name="options.date_format" wire:model.live="options.date_format">@foreach ($dateFormats as $f => $ex)<option value="{{ $f }}">{{ $ex }}</option>@endforeach</x-form.select></x-form.field>
                <x-form.field label="Time format" name="options.time_format" required><x-form.select name="options.time_format" wire:model.live="options.time_format">@foreach ($timeFormats as $f => $ex)<option value="{{ $f }}">{{ $ex }}</option>@endforeach</x-form.select></x-form.field>
                @foreach (['in' => 'Words meaning IN', 'out' => 'Words meaning OUT', 'break_out' => 'Words meaning Break OUT', 'break_in' => 'Words meaning Break IN'] as $key => $label)
                    <x-form.field :label="$label" name="options.words.{{ $key }}" hint="Comma-separated; add your device's codes."><x-form.input name="options.words.{{ $key }}" wire:model.live.blur="options.words.{{ $key }}" /></x-form.field>
                @endforeach
            </div>
            <div class="mt-4"><x-ui.button variant="primary" wire:click="runPreview" loading="runPreview">Preview</x-ui.button></div>
        </x-ui.card>
    @endif

    @if ($preview)
        <x-ui.card title="3. Check and import" class="mb-4" :padding="false">
            <div class="flex flex-wrap items-center gap-4 border-b border-line p-3 text-sm">
                @foreach (['total' => 'Rows', 'new' => 'New', 'duplicate' => 'Duplicates', 'unmatched' => 'Unmatched', 'invalid' => 'Invalid'] as $key => $label)
                    <span>{{ $label }}: <strong>{{ $preview['totals'][$key] }}</strong></span>
                @endforeach
                <x-ui.button variant="primary" class="ml-auto" wire:click="import" loading="import" :disabled="$preview['totals']['new'] === 0">Import {{ $preview['totals']['new'] }} new rows</x-ui.button>
            </div>
            <x-ui.table>
                <thead><tr><x-ui.th>Row</x-ui.th><x-ui.th>Device ID</x-ui.th><x-ui.th>Employee</x-ui.th><x-ui.th>Time</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Result</x-ui.th><x-ui.th>Reason</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($preview['sample'] as $row)
                        <tr wire:key="row-{{ $row['row'] }}"><td class="px-3 py-1.5">{{ $row['row'] }}</td><td class="px-3 py-1.5 font-mono text-xs">{{ $row['identifier'] }}</td><td class="px-3 py-1.5">{{ $names[$row['employee_id']] ?? '—' }}</td><td class="px-3 py-1.5">{{ $row['at'] }}</td><td class="px-3 py-1.5">{{ App\Modules\Attendance\Models\Punch::TYPES[$row['type']] }}</td>
                            <td class="px-3 py-1.5"><x-ui.badge :variant="match ($row['result']) { 'matched' => 'success', 'unmatched' => 'warning', 'invalid' => 'danger', default => 'neutral' }">{{ ucfirst($row['result']) }}</x-ui.badge></td><td class="px-3 py-1.5 text-xs">{{ $row['reason'] }}</td></tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <p class="px-3 py-2 text-xs text-muted">The first 20 rows, followed by up to 20 further rows with problems. Times are shown in the system time zone.</p>
        </x-ui.card>
    @endif

    <x-ui.card title="Import history" :padding="false">
        <x-ui.table>
            <thead><tr><x-ui.th>When</x-ui.th><x-ui.th>File</x-ui.th><x-ui.th>Device</x-ui.th><x-ui.th>By</x-ui.th><x-ui.th>Rows</x-ui.th><x-ui.th>Stored</x-ui.th><x-ui.th>Duplicates</x-ui.th><x-ui.th>Unmatched</x-ui.th><x-ui.th>Invalid</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($history as $i)
                    <tr wire:key="imp-{{ $i->id }}"><td class="whitespace-nowrap px-3 py-2">{{ $i->created_at->format('j M Y H:i') }}</td><td class="px-3 py-2">{{ $i->filename }}</td><td class="px-3 py-2">{{ $i->device?->name ?? '—' }}</td><td class="px-3 py-2">{{ $i->creator?->name }}</td><td class="px-3 py-2">{{ $i->total_rows }}</td><td class="px-3 py-2">{{ $i->imported_rows }}</td><td class="px-3 py-2">{{ $i->duplicate_rows }}</td><td class="px-3 py-2">{{ $i->unmatched_rows }}</td><td class="px-3 py-2">{{ $i->invalid_rows }}</td><td class="px-3 py-2">{{ ucfirst($i->status) }}</td></tr>
                @empty
                    <tr><td colspan="10"><x-ui.empty-state title="No imports yet" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$history" noun="imports" />
    </x-ui.card>
</div>
