<div>
    <x-ui.page-header title="System Settings" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'System Settings' => null]" />

    <x-ui.alert type="info" class="mb-4">These values come from the application configuration and are read-only for now. Editable settings arrive with the settings store.</x-ui.alert>

    <x-ui.card class="max-w-2xl">
        <dl class="divide-y divide-line text-sm">
            @foreach ($rows as $label => $value)
                <div class="flex justify-between gap-4 py-2"><dt class="text-muted">{{ $label }}</dt><dd class="text-right">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </x-ui.card>
</div>
