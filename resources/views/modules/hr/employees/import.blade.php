<div class="space-y-4">
    <x-ui.page-header title="Import employees" :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for('hr-lifecycle', ['Employees' => route('hr.employees.index'), 'Import' => null])">
        <x-slot:actions>
            <x-ui.button icon="clipboard" wire:click="template('xlsx')">Excel template</x-ui.button>
            <x-ui.button icon="clipboard" wire:click="template('csv')">CSV template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Upload">
        <p class="mb-3 text-sm text-muted">Download the Excel or CSV template, fill it in and upload it as .xlsx or CSV. The file is checked first; nothing is saved until you press Import. Salary and bank details are not part of this import.</p>
        <input type="file" wire:model="file" accept=".xlsx,.csv" class="text-sm" aria-label="Employee file">
        <x-form.error name="file" />
        <p class="mt-2 text-sm text-muted" wire:loading wire:target="file, import">Working…</p>

        @if ($result)
            <div class="mt-4 space-y-3 text-sm">
                @if ($result['saved'])
                    <p>Imported {{ $result['saved'] }} employee(s). <a class="text-brand hover:underline" href="{{ route('hr.employees.index') }}">View employees</a></p>
                @elseif ($result['errors'])
                    <p class="text-danger">Nothing was saved. Fix these and upload the file again ({{ count($result['errors']) }} problem(s) in {{ $result['total'] }} row(s)):</p>
                    <ul class="max-h-72 list-disc overflow-y-auto pl-5">
                        @foreach (array_slice($result['errors'], 0, 100) as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @else
                    <p>{{ $result['total'] }} employee(s) are ready to import.</p>
                    <x-ui.button variant="primary" wire:click="import" loading="import">Import {{ $result['total'] }} employee(s)</x-ui.button>
                @endif
            </div>
        @endif
    </x-ui.card>

    <x-ui.card title="Columns">
        <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($columns as $name => $note)<div><dt class="inline font-medium">{{ $name }}</dt> <dd class="inline text-muted">{{ $note }}</dd></div>@endforeach
        </dl>
    </x-ui.card>
</div>
