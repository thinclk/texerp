<div>
    <x-ui.page-header :title="$company->name" :subtitle="$company->code"
        :breadcrumbs="['Home' => route('core.home'), 'Administration' => route('core.workspaces.show', 'administration'), 'Company' => null]">
        <x-slot:badge>
            <x-ui.badge :variant="$company->is_active ? 'success' : 'neutral'">{{ $company->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
            <span wire:dirty class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">Not Saved</span>
        </x-slot:badge>
        <x-slot:actions>
            @if ($canUpdate)<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="['details' => 'Basic Info', 'contact' => 'Contact', 'finance' => 'Currency & Financial Year']" :active="$tab" />

    @if ($company->isAccountingLocked())
        <x-ui.alert type="warning" class="mb-4">Accounting has started for this company, so the base currency, time zone and financial-year start can no longer be changed.</x-ui.alert>
    @endif

    <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($tab === 'details')
            <x-ui.card title="Basic Info">
                <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <x-form.field label="Legal name" name="form.name" required class="sm:col-span-2"><x-form.input name="form.name" wire:model="form.name" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Abbreviation / company code" name="form.code" required hint="Used in document numbers and cost-centre names."><x-form.input name="form.code" wire:model="form.code" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Registration number (optional)" name="form.registration_number"><x-form.input name="form.registration_number" wire:model="form.registration_number" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Tax registration references (optional)" name="form.tax_references" class="sm:col-span-2" hint="One per line, e.g. VAT or TIN numbers, as issued.">
                        <textarea id="form.tax_references" rows="2" wire:model="form.tax_references" @disabled(! $canUpdate) class="w-full rounded border border-line bg-surface px-2.5 py-1.5 text-sm focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand disabled:opacity-60"></textarea>
                    </x-form.field>
                </div>
            </x-ui.card>
            @elseif ($tab === 'contact')
            <x-ui.card title="Contact">
                <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <x-form.field label="Registered address (optional)" name="form.address" class="sm:col-span-2">
                        <textarea id="form.address" rows="2" wire:model="form.address" @disabled(! $canUpdate) class="w-full rounded border border-line bg-surface px-2.5 py-1.5 text-sm focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand disabled:opacity-60"></textarea>
                    </x-form.field>
                    <x-form.field label="Telephone (optional)" name="form.phone"><x-form.input name="form.phone" wire:model="form.phone" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Email (optional)" name="form.email"><x-form.input name="form.email" wire:model="form.email" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Website (optional)" name="form.website" hint="Include https://"><x-form.input name="form.website" wire:model="form.website" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Country (optional)" name="form.country"><x-form.input name="form.country" wire:model="form.country" :disabled="! $canUpdate" /></x-form.field>
                </div>
            </x-ui.card>
            @else
            <x-ui.card title="Currency, time zone and financial year">
                <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <x-form.field label="Base currency" name="form.currency_code" required hint="Three-letter ISO code, e.g. LKR."><x-form.input name="form.currency_code" wire:model="form.currency_code" :disabled="! $canUpdate" /></x-form.field>
                    <x-form.field label="Time zone" name="form.timezone" required>
                        <x-form.select name="form.timezone" wire:model="form.timezone" :disabled="! $canUpdate">
                            @foreach ($timezones as $tz)<option value="{{ $tz }}">{{ $tz }}</option>@endforeach
                        </x-form.select>
                    </x-form.field>
                    <x-form.field label="Financial year starts in" name="form.fy_start_month" required>
                        <x-form.select name="form.fy_start_month" wire:model="form.fy_start_month" :disabled="! $canUpdate">
                            @foreach ($months as $n => $label)<option value="{{ $n }}">{{ $label }}</option>@endforeach
                        </x-form.select>
                    </x-form.field>
                    <x-form.field label="Day of month" name="form.fy_start_day" required hint="The year ends the day before the next start (31 March for a 1 April start)."><x-form.input name="form.fy_start_day" wire:model="form.fy_start_day" :disabled="! $canUpdate" /></x-form.field>
                </div>
                <p class="mt-3 text-xs text-muted">Changing these never alters existing financial-year records. Once accounting has posted, currency, time zone and the year start are locked.</p>
            </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.record-info :record="$company">
                <div class="flex flex-col items-center gap-2 pb-1">
                    @if ($company->logo_path)
                        <img src="{{ route('org.company.logo', ['v' => substr(md5($company->logo_path), 0, 8)]) }}" alt="{{ $company->name }} logo" class="max-h-20 max-w-full object-contain">
                    @else
                        <span class="grid size-16 place-items-center rounded bg-brand/15 text-xl font-semibold text-brand" aria-hidden="true">{{ $company->code }}</span>
                    @endif
                    @if ($canUpdate)
                        <div class="flex items-center gap-2 text-xs">
                            <label class="cursor-pointer text-brand hover:underline underline-offset-2">
                                {{ $company->logo_path ? 'Replace logo' : 'Upload logo' }}
                                <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                            </label>
                            @if ($company->logo_path)<button type="button" wire:click="removeLogo" class="text-muted hover:text-danger">Remove</button>@endif
                        </div>
                        <x-form.error name="logo" />
                    @endif
                </div>
                <div><dt class="text-xs text-muted">Status</dt><dd>{{ $company->is_active ? 'Active' : 'Inactive' }}</dd></div>
            </x-ui.record-info>
        </div>
        <button type="submit" class="sr-only" tabindex="-1">Save</button>
    </form>

    @include('modules.organisation._timeline', ['activity' => $activity, 'hasMoreActivity' => $hasMoreActivity])
</div>
