<div>
    <x-ui.page-header :title="$title" :subtitle="$record ? $record->getAttribute('code') : null"
        :breadcrumbs="['Home' => route('core.home'), $m::workspace()[0] => route('core.workspaces.show', $m::workspace()[1]), $m::title() => $m::route('index'), $title => null]">
        <x-slot:badge>
            <x-ui.badge :variant="$status[1]">{{ $status[0] }}</x-ui.badge>
            <span wire:dirty class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">Not Saved</span>
        </x-slot:badge>
        <x-slot:actions>
            @if ($canToggle || $canClose)
                <x-ui.dropdown width="w-56">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions</x-ui.button></x-slot:trigger>
                    @if ($canToggle)
                        @if ($record->is_active)
                            <x-ui.dropdown-item icon="ban" wire:click="setActive(false)">Deactivate</x-ui.dropdown-item>
                        @else
                            <x-ui.dropdown-item icon="check" wire:click="setActive(true)">Activate</x-ui.dropdown-item>
                        @endif
                    @endif
                    @if ($canClose)
                        @unless ($record->is_current || $record->is_closed)<x-ui.dropdown-item icon="check" wire:click="yearAction('current')">Make current year</x-ui.dropdown-item>@endunless
                        @if ($record->is_closed)
                            <x-ui.dropdown-item icon="refresh" wire:click="yearAction('reopen')">Reopen</x-ui.dropdown-item>
                        @elseunless ($record->is_current)
                            <x-ui.dropdown-item icon="lock" wire:click="yearAction('close')">Close year</x-ui.dropdown-item>
                        @endif
                    @endif
                </x-ui.dropdown>
            @endif
            @if ($record)
                <div class="flex items-center gap-1" role="group" aria-label="Browse records">
                    @if ($previous)<x-ui.icon-button icon="chevron-left" label="Previous record" class="border border-line bg-surface" :href="$m::route('show', $previous->id)" />
                    @else<x-ui.icon-button icon="chevron-left" label="Previous record (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
                    @if ($next)<x-ui.icon-button icon="chevron-right" label="Next record" class="border border-line bg-surface" :href="$m::route('show', $next->id)" />
                    @else<x-ui.icon-button icon="chevron-right" label="Next record (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
                </div>
            @else
                <x-ui.button :href="$m::route('index')">Cancel</x-ui.button>
            @endif
            @if ($canUpdate)<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="array_filter(['details' => ucfirst($m::noun()).' Details', 'children' => ($m::hierarchical() && $record) ? 'Sub-records' : null])" :active="$tab" />

    @if ($tab === 'details')
        <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
            <x-ui.card title="Basic Info" class="lg:col-span-2">
                <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    @foreach ($m::fields() as $field)
                        @include('modules.organisation._field', ['field' => $field, 'options' => $options, 'disabled' => ! $canUpdate, 'model' => 'form'])
                    @endforeach
                </div>
                <button type="submit" class="sr-only" tabindex="-1">Save</button>
            </x-ui.card>

            @if ($record)
                <x-ui.record-info :record="$record">
                    @if ($record->getAttribute('company_id'))<div><dt class="text-xs text-muted">Company</dt><dd>{{ $record->company?->name }}</dd></div>@endif
                </x-ui.record-info>
            @else
                <x-ui.card title="Record">
                    <dl class="space-y-3 text-sm">
                        <div><dt class="text-xs text-muted">Company</dt><dd>{{ app(App\Modules\Organisation\Services\CompanySettings::class)->name() }} <span class="text-muted">· set automatically</span></dd></div>
                        @if ($m::hasActiveFlag())<div><dt class="text-xs text-muted">Status</dt><dd>Active <span class="text-muted">· set automatically</span></dd></div>@endif
                        <div><dt class="text-xs text-muted">Created</dt><dd class="text-muted">Filled in when you save</dd></div>
                        <div><dt class="text-xs text-muted">Last updated</dt><dd class="text-muted">Filled in when you save</dd></div>
                    </dl>
                </x-ui.card>
            @endif
        </form>
    @else
        <x-ui.card :padding="false">
            <x-ui.table>
                <thead><tr><x-ui.th>Code</x-ui.th><x-ui.th>Name</x-ui.th><x-ui.th>Status</x-ui.th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($children as $child)
                        <tr wire:key="child-{{ $child->id }}">
                            <td class="px-3 py-2 text-muted">{{ $child->code }}</td>
                            <td class="px-3 py-2"><a href="{{ $m::route('show', $child->id) }}" class="font-medium hover:text-brand hover:underline underline-offset-2">{{ $child->name }}</a></td>
                            <td class="px-3 py-2"><x-ui.badge :variant="$m::status($child)[1]">{{ $m::status($child)[0] }}</x-ui.badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-ui.empty-state title="No sub-records" description="Nothing sits below this record." /></td></tr>
                    @endforelse
                </tbody>
            </x-ui.table>
        </x-ui.card>
    @endif

    @if ($record && $m::panel() && $tab === 'details')
        <div class="mt-4">@livewire($m::panel(), ['recordId' => $record->id], key($m::panel().'-'.$record->id.'-'.$record->updated_at?->timestamp))</div>
    @endif

    @include('modules.organisation._timeline', ['activity' => $activity, 'hasMoreActivity' => $hasMoreActivity])
</div>
