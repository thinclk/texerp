<div class="grid gap-4 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <x-ui.card title="Employment timeline">
            <ol class="relative space-y-4 border-l border-line pl-5 text-sm">
                @forelse ($events as $e)
                    <li wire:key="ev-{{ $e->id }}" class="relative">
                        <span class="absolute -left-[1.6rem] top-1.5 size-2 rounded-full bg-brand" aria-hidden="true"></span>
                        <span class="text-xs text-muted">{{ $e->effective_date->format('j M Y') }}</span>
                        <p>{{ $e->summary }}</p>
                        @if ($e->recorder)<p class="text-xs text-muted">by {{ $e->recorder->name }}</p>@endif
                    </li>
                @empty<li class="text-muted">Nothing recorded yet.</li>@endforelse
            </ol>
        </x-ui.card>

        <x-ui.card title="Background (optional)">
            <x-slot:actions>@if ($canEdit && ! $showForm)<x-ui.button size="sm" icon="plus" wire:click="openForm()">Add entry</x-ui.button>@endif</x-slot:actions>
            @if ($showForm)
                <div class="mb-4 grid gap-x-6 gap-y-4 border-b border-line pb-4 text-sm sm:grid-cols-2">
                    @include('modules.hr._f', ['label' => 'Kind', 'path' => 'form.kind', 'type' => 'select', 'options' => $kinds, 'required' => true])
                    @include('modules.hr._f', ['label' => 'Title / role / qualification', 'path' => 'form.title', 'required' => true])
                    @include('modules.hr._f', ['label' => 'Organisation / institute (optional)', 'path' => 'form.organisation'])
                    <div class="grid grid-cols-2 gap-3">
                        @include('modules.hr._f', ['label' => 'From (optional)', 'path' => 'form.from_date', 'type' => 'date'])
                        @include('modules.hr._f', ['label' => 'To (optional)', 'path' => 'form.to_date', 'type' => 'date'])
                    </div>
                    @include('modules.hr._f', ['label' => 'Details (optional)', 'path' => 'form.details', 'type' => 'textarea', 'wide' => true])
                    <div class="flex justify-end gap-2 sm:col-span-2"><x-ui.button wire:click="closeForm">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="save" loading="save">Save</x-ui.button></div>
                </div>
            @endif
            @forelse ($background as $kind => $items)
                <h3 class="mb-1 mt-3 text-xs font-semibold uppercase tracking-wide text-muted first:mt-0">{{ $kinds[$kind] ?? $kind }}</h3>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($items as $b)
                        <li wire:key="bg-{{ $b->id }}" class="flex items-start justify-between gap-3 py-2">
                            <div><span class="font-medium">{{ $b->title }}</span>@if ($b->organisation) · {{ $b->organisation }}@endif
                                <span class="block text-xs text-muted">{{ $b->from_date?->format('M Y') }}@if ($b->from_date || $b->to_date) – @endif{{ $b->to_date?->format('M Y') }}</span>
                                @if ($b->details)<span class="block text-xs">{{ $b->details }}</span>@endif</div>
                            @if ($canEdit)<div class="flex shrink-0 gap-1"><x-ui.icon-button icon="pencil" label="Edit" wire:click="openForm({{ $b->id }})" /><x-ui.icon-button icon="trash" label="Remove" wire:click="delete({{ $b->id }})" wire:confirm="Remove this entry?" /></div>@endif
                        </li>
                    @endforeach
                </ul>
            @empty<p class="text-sm text-muted">No background records.</p>@endforelse
        </x-ui.card>
    </div>
    <div class="space-y-4">
        <x-ui.card title="Employee codes" :padding="false">
            <ul class="divide-y divide-line text-sm">
                @foreach ($codes as $c)
                    <li class="px-4 py-2"><span class="font-mono">{{ $c->code }}</span> @if ($c->is_current)<x-ui.badge variant="success">Current</x-ui.badge>@endif
                        <span class="block text-xs text-muted">{{ $c->assigned_on->format('j M Y') }}{{ $c->ended_on ? ' – '.$c->ended_on->format('j M Y') : '' }}@if ($c->reason) · {{ $c->reason }}@endif</span></li>
                @endforeach
            </ul>
        </x-ui.card>
        @if ($transfers->isNotEmpty())
            <x-ui.card title="Permanent transfers" :padding="false">
                <ul class="divide-y divide-line text-sm">
                    @foreach ($transfers as $t)
                        <li class="px-4 py-2"><span class="font-medium">{{ $t->effective_date->format('j M Y') }}</span> <x-ui.badge :variant="$t->status === 'applied' ? 'success' : ($t->status === 'pending' ? 'warning' : 'neutral')">{{ ucfirst($t->status) }}</x-ui.badge>
                            <span class="block text-xs text-muted">→ {{ collect([$t->toDivision?->name, $t->toDepartment?->name, $t->toSection?->name, $t->toDesignation?->name])->filter()->implode(' · ') }}</span></li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif
        @if ($assignments->isNotEmpty())
            <x-ui.card title="Temporary assignments" :padding="false">
                <ul class="divide-y divide-line text-sm">
                    @foreach ($assignments as $a)
                        <li class="px-4 py-2"><span class="font-medium">{{ $a->division?->name }}</span> <x-ui.badge>{{ ucfirst($a->phase()) }}</x-ui.badge>
                            <span class="block text-xs text-muted">{{ $a->starts_at->format('j M Y H:i') }} → {{ $a->ends_at?->format('j M Y H:i') ?? 'open' }}</span></li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif
    </div>
</div>
