<div>
    <x-ui.page-header :title="$title" :subtitle="$employee ? $employee->employee_code : null"
        :breadcrumbs="['Home' => route('core.home'), 'Human Resources' => route('core.workspaces.show', 'hr'), 'Employees' => route('hr.employees.index'), $title => null]">
        <x-slot:badge>
            @if ($employee)@include('modules.hr._badges', ['e' => $employee, 'epf' => $canEpfView])@else<x-ui.badge variant="warning">New</x-ui.badge>@endif
            <span wire:dirty class="rounded-full bg-warning/15 px-2 py-0.5 text-xs font-medium text-warning">Not Saved</span>
        </x-slot:badge>
        <x-slot:actions>
            @if ($employee && array_filter($can))
                <x-ui.dropdown width="w-64">
                    <x-slot:trigger><x-ui.button icon="chevron-down">Actions</x-ui.button></x-slot:trigger>
                    @if ($can['confirm'] ?? false)<x-ui.dropdown-item icon="check-circle" wire:click="openModal('confirm')">Confirm employment</x-ui.dropdown-item>@endif
                    @if ($can['extend'] ?? false)<x-ui.dropdown-item icon="refresh" wire:click="openModal('extend')">Extend temporary period</x-ui.dropdown-item>@endif
                    @if ($can['epf'] ?? false)<x-ui.dropdown-item icon="shield" wire:click="openModal('epf')">Update EPF registration</x-ui.dropdown-item>@endif
                    @if ($can['transfer'] ?? false)<x-ui.dropdown-item icon="columns" wire:click="openModal('transfer')">Transfer employee</x-ui.dropdown-item>@endif
                    @if ($can['assignment'] ?? false)<x-ui.dropdown-item icon="clipboard" wire:click="openModal('assignment')">Create temporary assignment</x-ui.dropdown-item>@endif
                    @if ($can['link'] ?? false)<x-ui.dropdown-item icon="user" wire:click="openModal('link')">{{ $linkedUser ? 'Change / unlink user account' : 'Link a user account' }}</x-ui.dropdown-item>@endif
                    @if ($can['status'] ?? false)<x-ui.dropdown-item icon="pencil" wire:click="openModal('status')">Update employment status</x-ui.dropdown-item>@endif
                    @if ($can['deactivateUser'] ?? false)<x-ui.dropdown-item icon="ban" danger wire:click="deactivateUser" wire:confirm="Deactivate the linked user account? They will be signed out and unable to sign in.">Deactivate linked user account</x-ui.dropdown-item>@endif
                </x-ui.dropdown>
            @endif
            @if ($employee)
                <div class="flex items-center gap-1" role="group" aria-label="Browse records">
                    @if ($previous)<x-ui.icon-button icon="chevron-left" label="Previous employee" class="border border-line bg-surface" :href="route('hr.employees.show', $previous)" />
                    @else<x-ui.icon-button icon="chevron-left" label="Previous employee (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
                    @if ($next)<x-ui.icon-button icon="chevron-right" label="Next employee" class="border border-line bg-surface" :href="route('hr.employees.show', $next)" />
                    @else<x-ui.icon-button icon="chevron-right" label="Next employee (none)" disabled class="cursor-not-allowed border border-line bg-surface opacity-40" />@endif
                </div>
            @else
                <x-ui.button :href="route('hr.employees.index')">Cancel</x-ui.button>
            @endif
            @if ($canUpdate && in_array($tab, ['overview', 'personal', 'employment']))<x-ui.button variant="primary" icon="check" wire:click="save" loading="save">Save</x-ui.button>@endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs :tabs="$tabs" :active="$tab" />

    {{-- ===================== Overview / Basic details ===================== --}}
    @if ($tab === 'overview')
        <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                @if ($creating)
                    <x-ui.card title="How is this employee being added?">
                        <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                            @include('modules.hr._f', ['label' => 'Entry type', 'path' => 'form.mode', 'type' => 'select', 'live' => true, 'required' => true,
                                'options' => $canExisting ? ['new_hire' => 'New hire (starts as Temporary)', 'existing' => 'Existing employee (already employed)'] : ['new_hire' => 'New hire (starts as Temporary)'],
                                'hint' => ($form['mode'] ?? 'new_hire') === 'new_hire' ? 'A temporary employee ID is generated and the expected confirmation date is set automatically.' : 'Enter the employee as they are today. No joining or confirmation history entries are created.'])
                            @if (($form['mode'] ?? '') === 'existing')
                                @include('modules.hr._f', ['label' => 'Employment category', 'path' => 'form.employment_category', 'type' => 'select', 'live' => true, 'required' => true, 'options' => $options['categories']])
                                @include('modules.hr._f', ['label' => 'Employment status', 'path' => 'form.status', 'type' => 'select', 'required' => true, 'options' => $options['statuses']])
                            @endif
                            @if ($canAssignCode)
                                @include('modules.hr._f', ['label' => 'Employee code (optional)', 'path' => 'form.employee_code', 'hint' => 'Leave blank to generate the next code in the series. An existing code is accepted if it was never used before.'])
                            @endif
                        </div>
                    </x-ui.card>
                @endif
                <x-ui.card title="Basic Info">
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @include('modules.hr._f', ['label' => 'Salutation (optional)', 'path' => 'form.salutation', 'type' => 'select', 'options' => $options['salutations'], 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'First name', 'path' => 'form.first_name', 'required' => true, 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Middle name (optional)', 'path' => 'form.middle_name', 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Last name (optional)', 'path' => 'form.last_name', 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Preferred name (optional)', 'path' => 'form.preferred_name', 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Employee number (optional)', 'path' => 'form.employee_number', 'disabled' => ! $canUpdate, 'hint' => 'Separate from the employee code, EPF number and attendance device ID.'])
                        @include('modules.hr._f', ['label' => 'Company email (optional)', 'path' => 'form.company_email', 'type' => 'email', 'disabled' => ! $canUpdate])
                        @if ($creating)
                            @include('modules.hr._f', ['label' => 'Date of joining', 'path' => 'form.date_of_joining', 'type' => 'date', 'required' => true])
                        @endif
                    </div>
                    <button type="submit" class="sr-only" tabindex="-1">Save</button>
                </x-ui.card>

                @if ($creating && ($form['mode'] ?? '') === 'existing' && ($form['employment_category'] ?? '') === 'permanent')
                    <x-ui.card title="Confirmation (historical)">
                        @include('modules.hr._f', ['label' => 'Confirmation date (optional)', 'path' => 'form.confirmation_date', 'type' => 'date', 'hint' => 'When this person was actually confirmed. Recorded as entered; no history entry is created.'])
                    </x-ui.card>
                @endif
                @if ($creating && ($form['employment_category'] ?? 'temporary') === 'temporary' && $canExtend)
                    <x-ui.card title="Expected confirmation (optional)">
                        <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                            @include('modules.hr._f', ['label' => 'Expected confirmation date', 'path' => 'form.expected_confirmation_date', 'type' => 'date', 'hint' => "Blank = joining date + {$confirmationMonths} months."])
                            @include('modules.hr._f', ['label' => 'Reason for a different date', 'path' => 'form.expected_confirmation_reason'])
                        </div>
                    </x-ui.card>
                @endif
                @if ($creating && $canEpfManage)
                    <x-ui.card title="EPF registration (optional)">
                        <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                            @include('modules.hr._f', ['label' => 'EPF status', 'path' => 'form.epf_status', 'type' => 'select', 'live' => true, 'options' => ['' => 'Not recorded yet', 'registered' => 'EPF Registered', 'not_registered' => 'Confirmed Not Registered']])
                            @if (($form['epf_status'] ?? '') === 'registered')
                                @include('modules.hr._f', ['label' => 'EPF membership number', 'path' => 'form.epf_membership_number', 'required' => true, 'hint' => 'Enter the official number exactly as issued (leading zeros kept).'])
                                @include('modules.hr._f', ['label' => 'Registration effective date (optional)', 'path' => 'form.epf_effective_date', 'type' => 'date'])
                                <div class="sm:col-span-2"><button type="button" wire:click="useSuggestedEpf" class="text-sm text-brand hover:underline underline-offset-2">Fill with the next number in the series</button> <span class="text-xs text-muted">(a suggestion only; it does not prove registration)</span></div>
                            @endif
                        </div>
                    </x-ui.card>
                @endif
            </div>

            @if ($employee)
                <x-ui.record-info :record="$employee">
                    <div><dt class="text-xs text-muted">Employee code</dt><dd class="font-mono">{{ $employee->employee_code }}</dd></div>
                    <div><dt class="text-xs text-muted">Category</dt><dd><x-ui.badge :variant="$employee->employment_category->badge()">{{ $employee->employment_category->label() }}</x-ui.badge></dd></div>
                    <div><dt class="text-xs text-muted">Employment type</dt><dd>{{ $employee->employmentType?->name }}</dd></div>
                    <div><dt class="text-xs text-muted">Division · Department</dt><dd>{{ $employee->division?->name }} · {{ $employee->department?->name }}</dd></div>
                    <div><dt class="text-xs text-muted">Date of joining</dt><dd>{{ $employee->date_of_joining->format('j M Y') }}</dd></div>
                    @if ($employee->isTemporary())
                        <div><dt class="text-xs text-muted">Expected confirmation</dt><dd class="{{ $employee->expected_confirmation_date?->isPast() ? 'text-danger' : '' }}">{{ $employee->expected_confirmation_date?->format('j M Y') ?? '—' }}@if ($employee->confirmation_extensions) <span class="text-muted">· extended {{ $employee->confirmation_extensions }}×</span>@endif</dd></div>
                    @elseif ($employee->confirmation_date)
                        <div><dt class="text-xs text-muted">Confirmed on</dt><dd>{{ $employee->confirmation_date->format('j M Y') }}</dd></div>
                    @endif
                    @if ($canEpfView)<div><dt class="text-xs text-muted">EPF</dt><dd>{{ App\Modules\HR\Models\Employee::epfLabel($employee->epfState()) }}</dd></div>@endif
                    <div><dt class="text-xs text-muted">User account</dt><dd>{{ $linkedUser ? $linkedUser->name.' ('.$linkedUser->username.')' : 'Not linked' }}</dd></div>
                    @if ($directReports)<div><dt class="text-xs text-muted">Direct reports</dt><dd>{{ $directReports }}</dd></div>@endif
                </x-ui.record-info>
            @else
                <x-ui.card title="Record">
                    <dl class="space-y-3 text-sm">
                        <div><dt class="text-xs text-muted">Company</dt><dd>{{ app(App\Modules\Organisation\Services\CompanySettings::class)->name() }} <span class="text-muted">· set automatically</span></dd></div>
                        <div><dt class="text-xs text-muted">Employee code</dt><dd class="text-muted">{{ ($form['mode'] ?? '') === 'new_hire' ? 'Generated when you save (temporary series)' : 'Generated from the series, or the code you enter' }}</dd></div>
                        @if (($form['mode'] ?? 'new_hire') === 'new_hire')
                            <div><dt class="text-xs text-muted">Category</dt><dd>Temporary <span class="text-muted">· set automatically</span></dd></div>
                            <div><dt class="text-xs text-muted">Expected confirmation</dt><dd class="text-muted">Joining date + {{ $confirmationMonths }} months, calculated when you save</dd></div>
                        @endif
                        <div><dt class="text-xs text-muted">User account</dt><dd class="text-muted">None is created. Link one later if needed.</dd></div>
                        <div><dt class="text-xs text-muted">Created / Last updated</dt><dd class="text-muted">Filled in when you save</dd></div>
                    </dl>
                </x-ui.card>
            @endif
        </form>
    @endif

    {{-- ===================== Personal information ===================== --}}
    @if ($tab === 'personal')
        <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-ui.card title="Personal details">
                    @php $pd = ! ($creating ? $canPersonalEdit : $canPersonalEdit && $canUpdate); @endphp
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @include('modules.hr._f', ['label' => 'Gender (optional)', 'path' => 'form.gender', 'type' => 'select', 'options' => $options['genders'], 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Date of birth (optional)', 'path' => 'form.date_of_birth', 'type' => 'date', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'NIC number (optional)', 'path' => 'form.nic_number', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Passport number (optional)', 'path' => 'form.passport_number', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Nationality (optional)', 'path' => 'form.nationality', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Marital status (optional)', 'path' => 'form.marital_status', 'type' => 'select', 'options' => $options['marital'], 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Blood group (optional)', 'path' => 'form.blood_group', 'type' => 'select', 'options' => $options['blood'], 'disabled' => $pd])
                    </div>
                </x-ui.card>
                <x-ui.card title="Contact">
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @include('modules.hr._f', ['label' => 'Mobile (optional)', 'path' => 'form.mobile', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Alternative telephone (optional)', 'path' => 'form.alternative_phone', 'disabled' => $pd])
                        @include('modules.hr._f', ['label' => 'Personal email (optional)', 'path' => 'form.personal_email', 'type' => 'email', 'disabled' => $pd, 'wide' => true])
                        @include('modules.hr._f', ['label' => 'Current address (optional)', 'path' => 'form.current_address', 'type' => 'textarea', 'disabled' => $pd, 'wide' => true])
                        @include('modules.hr._f', ['label' => 'Permanent address (optional)', 'path' => 'form.permanent_address', 'type' => 'textarea', 'disabled' => $pd, 'wide' => true])
                    </div>
                </x-ui.card>
                <x-ui.card title="Emergency contacts">
                    <x-slot:actions>@unless ($pd)<x-ui.button size="sm" icon="plus" wire:click="addContact">Add contact</x-ui.button>@endunless</x-slot:actions>
                    @forelse ($form['emergency_contacts'] ?? [] as $i => $c)
                        <div wire:key="ec-{{ $i }}" class="mb-3 grid gap-3 border-b border-line pb-3 text-sm last:mb-0 last:border-0 last:pb-0 sm:grid-cols-5">
                            @include('modules.hr._f', ['label' => 'Name', 'path' => "form.emergency_contacts.$i.name", 'required' => true, 'disabled' => $pd])
                            @include('modules.hr._f', ['label' => 'Relationship', 'path' => "form.emergency_contacts.$i.relationship", 'disabled' => $pd])
                            @include('modules.hr._f', ['label' => 'Telephone', 'path' => "form.emergency_contacts.$i.phone", 'required' => true, 'disabled' => $pd])
                            @include('modules.hr._f', ['label' => 'Alternative', 'path' => "form.emergency_contacts.$i.alternative_phone", 'disabled' => $pd])
                            @unless ($pd)<div class="flex items-end"><x-ui.button size="sm" variant="ghost" wire:click="removeContact({{ $i }})" icon="trash">Remove</x-ui.button></div>@endunless
                        </div>
                    @empty
                        <p class="text-sm text-muted">No emergency contacts recorded.</p>
                    @endforelse
                </x-ui.card>
            </div>
            <div class="space-y-4">
                @if ($employee)
                    <x-ui.card title="Photograph">
                        <div class="flex items-center gap-3">
                            @if ($employee->photo_path)<img src="{{ route('hr.employees.photo', ['employee' => $employee, 'v' => $employee->updated_at->timestamp]) }}" alt="Photograph of {{ $employee->display_name }}" class="size-20 rounded-full object-cover">
                            @else<span class="grid size-20 place-items-center rounded-full bg-brand/15 text-xl font-semibold text-brand" aria-hidden="true">{{ $employee->initials() }}</span>@endif
                            @if ($can['photo'] ?? false)
                                <div class="space-y-1">
                                    <x-ui.button size="sm" icon="camera" wire:click="openModal('photo')">{{ $employee->photo_path ? 'Change' : 'Upload' }}</x-ui.button>
                                    @if ($employee->photo_path)<x-ui.button size="sm" variant="ghost" icon="trash" wire:click="removePhoto" wire:confirm="Remove the photograph?">Remove</x-ui.button>@endif
                                </div>
                            @endif
                        </div>
                    </x-ui.card>
                @endif
                <x-ui.card title="Privacy"><p class="text-sm text-muted">Personal information is visible only to people with that permission. Changes are logged by field name, never by value.</p></x-ui.card>
            </div>
        </form>
    @endif

    {{-- ===================== Employment ===================== --}}
    @if ($tab === 'employment')
        <form wire:submit="save" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-ui.card title="Employment">
                    <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                        @include('modules.hr._f', ['label' => 'Employment type', 'path' => 'form.employment_type_id', 'type' => 'select', 'options' => $options['types'], 'required' => true, 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Employee grade (optional)', 'path' => 'form.grade_id', 'type' => 'select', 'options' => $options['grades'], 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Contract start (optional)', 'path' => 'form.contract_start_date', 'type' => 'date', 'disabled' => ! $canUpdate])
                        @include('modules.hr._f', ['label' => 'Contract end (optional)', 'path' => 'form.contract_end_date', 'type' => 'date', 'disabled' => ! $canUpdate])
                    </div>
                </x-ui.card>

                <x-ui.card title="{{ $creating ? 'Home assignment' : 'Home assignment (change with “Transfer employee”)' }}">
                    @if ($creating)
                        <div class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                            @include('modules.hr._f', ['label' => 'Factory / location (optional)', 'path' => 'form.location_id', 'type' => 'select', 'options' => $options['locations'], 'live' => true])
                            @include('modules.hr._f', ['label' => 'Business division', 'path' => 'form.division_id', 'type' => 'select', 'options' => $options['divisions'], 'required' => true, 'live' => true])
                            @include('modules.hr._f', ['label' => 'Operational section (optional)', 'path' => 'form.section_id', 'type' => 'select', 'options' => $options['sections']])
                            @include('modules.hr._f', ['label' => 'Department', 'path' => 'form.department_id', 'type' => 'select', 'options' => $options['departments'], 'required' => true])
                            @include('modules.hr._f', ['label' => 'Designation (optional)', 'path' => 'form.designation_id', 'type' => 'select', 'options' => $options['designations']])
                            @include('modules.hr._f', ['label' => 'Reporting manager (optional)', 'path' => 'form.reporting_manager_id', 'type' => 'select', 'options' => $options['managers']])
                        </div>
                    @else
                        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-xs text-muted">Company</dt><dd>{{ app(App\Modules\Organisation\Services\CompanySettings::class)->name() }}</dd></div>
                            <div><dt class="text-xs text-muted">Factory / location</dt><dd>{{ $employee->location?->name ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted">Business division</dt><dd>{{ $employee->division?->name }}</dd></div>
                            <div><dt class="text-xs text-muted">Operational section</dt><dd>{{ $employee->section?->name ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted">Department</dt><dd>{{ $employee->department?->name }}</dd></div>
                            <div><dt class="text-xs text-muted">Designation</dt><dd>{{ $employee->designation?->name ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-muted">Reporting manager</dt><dd>@if ($employee->manager)<a class="hover:text-brand hover:underline" href="{{ route('hr.employees.show', $employee->manager) }}">{{ $employee->manager->display_name }}</a>@else — @endif</dd></div>
                        </dl>
                    @endif
                </x-ui.card>

                @if ($employee)
                    <x-ui.card title="Attendance device identifiers">
                        <x-slot:actions>@if ($canUpdate)<x-ui.button size="sm" icon="plus" wire:click="addDevice">Add identifier</x-ui.button>@endif</x-slot:actions>
                        <p class="mb-3 text-xs text-muted">Independent of the employee code and number. A future biometric / attendance integration will use these. The first one is the primary identifier.</p>
                        @forelse ($form['device_ids'] ?? [] as $i => $d)
                            <div wire:key="dev-{{ $i }}" class="mb-2 grid items-end gap-3 text-sm sm:grid-cols-3">
                                @include('modules.hr._f', ['label' => 'Device / system', 'path' => "form.device_ids.$i.device_label", 'disabled' => ! $canUpdate])
                                @include('modules.hr._f', ['label' => 'Identifier', 'path' => "form.device_ids.$i.identifier", 'required' => true, 'disabled' => ! $canUpdate])
                                @if ($canUpdate)<div><x-ui.button size="sm" variant="ghost" icon="trash" wire:click="removeDevice({{ $i }})">Remove</x-ui.button></div>@endif
                            </div>
                        @empty<p class="text-sm text-muted">None recorded.</p>@endforelse
                    </x-ui.card>
                @endif
            </div>

            @if ($employee)
                <div class="space-y-4">
                    <x-ui.card title="Lifecycle">
                        <dl class="space-y-3 text-sm">
                            <div><dt class="text-xs text-muted">Date of joining (original)</dt><dd>{{ $employee->date_of_joining->format('j M Y') }}</dd></div>
                            <div><dt class="text-xs text-muted">Category</dt><dd><x-ui.badge :variant="$employee->employment_category->badge()">{{ $employee->employment_category->label() }}</x-ui.badge></dd></div>
                            @if ($employee->isTemporary())<div><dt class="text-xs text-muted">Expected confirmation</dt><dd>{{ $employee->expected_confirmation_date?->format('j M Y') ?? '—' }} @if ($employee->confirmation_extensions)<span class="text-muted">(extended {{ $employee->confirmation_extensions }}×)</span>@endif</dd></div>@endif
                            @if ($employee->confirmation_date)<div><dt class="text-xs text-muted">Confirmed on</dt><dd>{{ $employee->confirmation_date->format('j M Y') }}</dd></div>@endif
                            <div><dt class="text-xs text-muted">Status</dt><dd><x-ui.badge :variant="$employee->status->badge()">{{ $employee->status->label() }}</x-ui.badge></dd></div>
                            @if ($employee->resignation_date)<div><dt class="text-xs text-muted">Resignation date</dt><dd>{{ $employee->resignation_date->format('j M Y') }}</dd></div>@endif
                            @if ($employee->last_working_date)<div><dt class="text-xs text-muted">Last working date</dt><dd>{{ $employee->last_working_date->format('j M Y') }}</dd></div>@endif
                            @if ($employee->leaving_reason)<div><dt class="text-xs text-muted">Reason for leaving</dt><dd>{{ $employee->leaving_reason }}</dd></div>@endif
                        </dl>
                    </x-ui.card>
                    <x-ui.card title="Employee codes" :padding="false">
                        <ul class="divide-y divide-line text-sm">
                            @foreach ($codes as $c)
                                <li class="flex items-center justify-between px-4 py-2"><span class="font-mono">{{ $c->code }}</span><span class="text-xs text-muted">{{ $c->is_current ? 'Current' : 'Until '.$c->ended_on?->format('j M Y') }}</span></li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                </div>
            @endif
        </form>
    @endif

    @if ($employee && $tab === 'compensation' && isset($tabs['compensation']))<livewire:hr.employees.compensation :employee-id="$employee->id" :key="'comp-'.$employee->id" />@endif
    @if ($employee && $tab === 'banking' && isset($tabs['banking']))<livewire:hr.employees.banking :employee-id="$employee->id" :key="'bank-'.$employee->id" />@endif
    @if ($employee && $tab === 'documents' && isset($tabs['documents']))<livewire:hr.employees.documents :employee-id="$employee->id" :key="'docs-'.$employee->id" />@endif
    @if ($employee && $tab === 'history' && isset($tabs['history']))<livewire:hr.employees.history :employee-id="$employee->id" :key="'hist-'.$employee->id" />@endif
    @if ($employee && $tab === 'activity' && $activity !== null)@include('modules.organisation._timeline', ['activity' => $activity, 'hasMoreActivity' => $hasMoreActivity])@endif

    @if ($employee)@include('modules.hr.employees.modals')@endif
</div>
