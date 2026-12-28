<div class="space-y-4">
    <div class="flex items-center justify-between">
        <p class="text-sm text-muted">Effective-dated pay structures. Earlier periods are kept exactly as they were; a revision closes the previous open period the day before it starts.</p>
        @if ($canUpdate && ! $showForm)<x-ui.button variant="primary" icon="plus" wire:click="openForm">New revision</x-ui.button>@endif
    </div>

    @if ($showForm)
        <x-ui.card title="New compensation period">
            <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                @include('modules.hr._f', ['label' => 'Salary calculation type', 'path' => 'form.salary_calculation_type_id', 'type' => 'select', 'options' => $types, 'required' => true])
                @include('modules.hr._f', ['label' => 'Basic salary / base rate', 'path' => 'form.base_rate', 'required' => true, 'hint' => 'Monthly salary, or the daily / hourly / piece rate for that calculation type.'])
                @include('modules.hr._f', ['label' => 'Currency', 'path' => 'form.currency_code'])
                @include('modules.hr._f', ['label' => 'Effective from', 'path' => 'form.effective_from', 'type' => 'date', 'required' => true])
                @include('modules.hr._f', ['label' => 'Effective to (optional)', 'path' => 'form.effective_to', 'type' => 'date', 'hint' => 'Blank = open ended.'])
                @include('modules.hr._f', ['label' => 'Revision reason', 'path' => 'form.revision_reason', 'hint' => 'Required when revising an existing structure.'])
            </div>
            <div class="mt-4">
                <div class="mb-2 flex items-center justify-between"><h3 class="text-sm font-semibold">Allowances and deductions</h3><x-ui.button size="sm" icon="plus" wire:click="addLine">Add component</x-ui.button></div>
                @forelse ($form['components'] ?? [] as $i => $line)
                    <div wire:key="line-{{ $i }}" class="mb-2 grid items-end gap-3 text-sm sm:grid-cols-3">
                        @include('modules.hr._f', ['label' => 'Component', 'path' => "form.components.$i.salary_component_id", 'type' => 'select', 'options' => $components, 'required' => true])
                        @include('modules.hr._f', ['label' => 'Amount', 'path' => "form.components.$i.amount", 'required' => true])
                        <div><x-ui.button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})">Remove</x-ui.button></div>
                    </div>
                @empty<p class="text-sm text-muted">No allowances or deductions on this structure.</p>@endforelse
            </div>
            <div class="mt-4">@include('modules.hr._f', ['label' => 'Notes (optional)', 'path' => 'form.notes', 'type' => 'textarea'])</div>
            <div class="mt-4 flex justify-end gap-2"><x-ui.button wire:click="closeForm">Cancel</x-ui.button><x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save revision</x-ui.button></div>
        </x-ui.card>
    @endif

    @forelse ($assignments as $a)
        <x-ui.card wire:key="a-{{ $a->id }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p class="font-medium">{{ $a->effective_from->format('j M Y') }} – {{ $a->effective_to?->format('j M Y') ?? 'open' }}
                        @if ($a->isCurrent())<x-ui.badge variant="success" class="ml-1">Current</x-ui.badge>@elseif ($a->effective_from->isFuture())<x-ui.badge variant="warning" class="ml-1">Upcoming</x-ui.badge>@else<x-ui.badge class="ml-1">Past</x-ui.badge>@endif</p>
                    <p class="text-xs text-muted">{{ $a->calculationType?->name }} · {{ $a->currency_code }}@if ($a->revision_reason) · {{ $a->revision_reason }}@endif</p>
                </div>
                <p class="text-lg font-semibold tabular-nums">{{ $a->currency_code }} {{ number_format((float) $a->base_rate, 2) }} <span class="text-xs font-normal text-muted">basic / base rate</span></p>
            </div>
            @if ($a->components->isNotEmpty())
                <dl class="mt-3 grid gap-2 border-t border-line pt-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($a->components as $c)<div class="flex justify-between gap-3"><dt class="text-muted">{{ $c->component?->name }} <span class="text-xs">({{ $c->component?->classification }})</span></dt><dd class="tabular-nums">{{ number_format((float) $c->amount, 2) }}</dd></div>@endforeach
                </dl>
            @endif
            @if ($a->notes)<p class="mt-2 text-xs text-muted">{{ $a->notes }}</p>@endif
        </x-ui.card>
    @empty
        <x-ui.card><x-ui.empty-state icon="clipboard" title="No compensation recorded" description="Add the first effective-dated structure with “New revision”." /></x-ui.card>
    @endforelse
</div>
