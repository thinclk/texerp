<div>
    <x-ui.page-header title="Company" :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Company' => null]" />
    <x-ui.card class="max-w-2xl">
        <x-ui.empty-state icon="clipboard" title="No company has been set up yet"
            description="The company record is created by the Organisation seeder. Ask whoever runs the server to execute: php artisan db:seed --class=OrganisationSeeder — it is safe to run more than once." />
    </x-ui.card>
</div>
