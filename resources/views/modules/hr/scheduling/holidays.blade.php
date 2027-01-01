@php $types = App\Modules\HR\Models\Holiday::TYPES; $tone = ['public' => 'danger', 'company' => 'warning', 'weekly_off' => 'neutral', 'working_day' => 'success']; @endphp
<div>
    <x-ui.card :title="'Holidays ('.$total.' entries)'">
        <x-slot:actions>
            <x-ui.button size="sm" :variant="$view === 'list' ? 'primary' : 'secondary'" wire:click="$set('view', 'list')">List</x-ui.button>
            <x-ui.button size="sm" :variant="$view === 'calendar' ? 'primary' : 'secondary'" wire:click="$set('view', 'calendar')">Calendar</x-ui.button>
        </x-slot:actions>
        <div class="mb-3 flex flex-wrap items-center gap-2">
            @if ($canUpdate)
                <x-ui.button size="sm" variant="primary" icon="plus" wire:click="openAdd">Add holiday</x-ui.button>
                <x-ui.button size="sm" wire:click="openBulk">Add several</x-ui.button>
                <x-ui.button size="sm" wire:click="generate" loading="generate">Generate weekly offs</x-ui.button>
            @endif
            @if ($canCopy)<x-ui.button size="sm" wire:click="openCopy">Copy to a new year</x-ui.button>@endif
            @if ($view === 'list')<span class="ml-auto"><x-form.checkbox wire:model.live="showWeeklyOffs" label="Show weekly offs" /></span>@endif
        </div>

        @if ($view === 'list')
            <x-ui.table>
                <thead><tr><x-ui.th>Date</x-ui.th><x-ui.th>Description</x-ui.th><x-ui.th>Type</x-ui.th><x-ui.th>Calendar</x-ui.th><x-ui.th><span class="sr-only">Actions</span></x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($entries as $h)
                        <tr wire:key="h-{{ $h->id }}">
                            <td class="whitespace-nowrap px-3 py-2">{{ $h->date->format('D, j M Y') }}</td>
                            <td class="px-3 py-2">{{ $h->description }}</td>
                            <td class="px-3 py-2"><x-ui.badge :variant="$tone[$h->type]">{{ $types[$h->type] }}</x-ui.badge></td>
                            <td class="px-3 py-2 text-muted">{{ $h->calendar?->name ?? 'All' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                @if ($canUpdate)
                                    <x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="openEdit({{ $h->id }})">Edit</x-ui.button>
                                    @if (! $h->date->isBefore(today()))<x-ui.button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $h->id }})" wire:confirm="Remove this holiday?">Remove</x-ui.button>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-muted">No holidays entered.</td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        @else
            <div class="mb-2 flex items-center gap-2">
                <x-ui.icon-button icon="chevron-left" label="Previous month" class="border border-line" wire:click="step(-1)" />
                <h3 class="w-32 text-center text-sm font-semibold">{{ $monthStart->format('F Y') }}</h3>
                <x-ui.icon-button icon="chevron-right" label="Next month" class="border border-line" wire:click="step(1)" />
            </div>
            <div class="grid grid-cols-7 gap-px overflow-hidden rounded border border-line bg-line text-xs">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="bg-surface-muted px-1 py-1 text-center font-semibold text-muted">{{ $d }}</div>@endforeach
                @foreach ($days as $day)
                    <div class="min-h-16 bg-surface p-1 {{ $day->month === $monthStart->month ? '' : 'opacity-40' }}">
                        <div class="tabular-nums text-muted">{{ $day->day }}</div>
                        @foreach ($byDate[$day->toDateString()] ?? [] as $h)
                            <x-ui.badge :variant="$tone[$h->type]" class="mt-0.5 max-w-full truncate" title="{{ $h->description }} ({{ $types[$h->type] }})">{{ $h->description }}</x-ui.badge>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </x-ui.card>

    <x-ui.modal :show="$modal === 'entry'" :title="$editingId ? 'Edit holiday' : 'Add holiday'">
        <div class="space-y-3">
            <x-form.field label="Date" name="form.date" required><x-form.input name="form.date" type="date" wire:model="form.date" /></x-form.field>
            <x-form.field label="Description" name="form.description" required><x-form.input name="form.description" wire:model="form.description" /></x-form.field>
            <x-form.field label="Type" name="form.type" required><x-form.select name="form.type" wire:model="form.type">@foreach ($types as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Only for calendar (optional)" name="form.working_calendar_id"><x-form.select create="working-calendars" name="form.working_calendar_id" wire:model="form.working_calendar_id"><option value="">All calendars</option>@foreach ($calendars as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-form.select></x-form.field>
            <x-form.field label="Reason (needed for past dates)" name="form.reason"><x-form.input name="form.reason" wire:model="form.reason" /></x-form.field>
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveEntry" loading="saveEntry">Save</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$modal === 'bulk'" title="Add several holidays" max-width="max-w-lg">
        <p class="mb-2 text-muted">One per line: <span class="font-mono">YYYY-MM-DD, type, description</span>. Types: {{ App\Modules\HR\Actions\AddHolidays::types() }}. All lines are saved or none.</p>
        <textarea wire:model="form.text" rows="10" aria-label="Holiday lines" class="w-full rounded border border-line bg-surface px-2.5 py-1.5 font-mono text-xs focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand"></textarea>
        @foreach ($errors->get('form.bulk') as $message)<p class="text-xs text-danger" role="alert">{{ $message }}</p>@endforeach
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveBulk" loading="saveBulk">Add</x-ui.button></x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :show="$modal === 'copy'" title="Copy to a new year">
        <p class="mb-3 text-muted">Creates a new list and generates its weekly offs. Public and company holidays are not copied because their dates change.</p>
        <div class="space-y-3">
            @foreach (['code' => ['Code', 'text'], 'name' => ['Name', 'text'], 'starts_on' => ['Start date', 'date'], 'ends_on' => ['End date', 'date']] as $f => [$label, $type])
                <x-form.field :label="$label" :name="'form.'.$f" required><x-form.input :name="'form.'.$f" :type="$type" wire:model="form.{{ $f }}" /></x-form.field>
            @endforeach
        </div>
        <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="saveCopy" loading="saveCopy">Create</x-ui.button></x-slot:footer>
    </x-ui.modal>
</div>
