<div>
    <x-ui.page-header title="Numbering Series" subtitle="Employee codes and EPF membership numbers. Numbers are issued under a lock, never reused, and keep their leading zeros."
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Numbering Series' => null]" />
    <div class="grid gap-4 lg:grid-cols-3">
        @foreach ($rows as $key => $row)
            <x-ui.card :title="$row['key']->label()" wire:key="s-{{ $key }}">
                <div class="grid gap-4 text-sm">
                    @include('modules.hr._f', ['label' => 'Prefix', 'path' => "series.$key.prefix", 'disabled' => ! $canEdit, 'hint' => $key === 'epf_number' ? 'Usually blank: EPF numbers are plain 001, 002, 031…' : null])
                    @include('modules.hr._f', ['label' => 'Digits', 'path' => "series.$key.digits", 'disabled' => ! $canEdit])
                    @include('modules.hr._f', ['label' => 'Next number', 'path' => "series.$key.next_number", 'disabled' => ! $canEdit, 'hint' => 'Numbers already used are skipped automatically. Entering an existing code of this series by hand moves the counter past it.'])
                    <p class="text-xs text-muted">Next to be issued: <span class="font-mono text-ink">{{ $row['next'] }}</span>@if ($key === 'epf_number') <br>A suggestion only; an issued number is never proof of official EPF registration.@endif</p>
                </div>
                @if ($canEdit)<div class="mt-4 flex justify-end"><x-ui.button variant="primary" icon="check" wire:click="save('{{ $key }}')" loading="save">Save</x-ui.button></div>@endif
            </x-ui.card>
        @endforeach
    </div>
    <p class="mt-4 text-sm text-muted">Set the real starting numbers here before entering existing employees; the examples are only defaults.</p>
</div>
