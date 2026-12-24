{{-- Lifecycle dialogs. Every submit goes to an Action that authorises again; showing a dialog is only convenience. --}}
<x-ui.modal :show="$modal === 'confirm'" title="Confirm employment" max-width="max-w-lg">
    <p class="mb-3 text-sm text-muted">{{ $employee->display_name }} becomes a <strong>Permanent</strong> employee. The same record is kept: joining date, history, pay, documents and user link. The current temporary code <span class="font-mono">{{ $employee->employee_code }}</span> stays searchable.</p>
    <div class="grid gap-4 text-sm">
        @include('modules.hr._f', ['label' => 'Confirmation effective date', 'path' => 'modalForm.effective_date', 'type' => 'date', 'required' => true])
        @if ($canAssignCode)
            @include('modules.hr._f', ['label' => 'Permanent employee code (optional)', 'path' => 'modalForm.employee_code', 'hint' => 'Blank = generate the next one (currently '.($modalForm['suggested'] ?? '').'). Enter an existing code only if it was never used.'])
        @else
            <p class="text-sm">Next permanent code: <span class="font-mono">{{ $modalForm['suggested'] ?? '' }}</span></p>
        @endif
        @include('modules.hr._f', ['label' => 'Note (optional)', 'path' => 'modalForm.notes', 'type' => 'textarea'])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitConfirm" loading="submitConfirm">Confirm employment</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'extend'" title="Extend temporary period">
    <p class="mb-3 text-sm text-muted">Current expected confirmation: <strong>{{ $employee->expected_confirmation_date?->format('j M Y') ?? 'not set' }}</strong>. Nothing changes automatically when a date passes.</p>
    <div class="grid gap-4 text-sm">
        @include('modules.hr._f', ['label' => 'New expected confirmation date', 'path' => 'modalForm.new_date', 'type' => 'date', 'required' => true])
        @include('modules.hr._f', ['label' => 'Reason', 'path' => 'modalForm.reason', 'type' => 'textarea', 'required' => true])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitExtend" loading="submitExtend">Save</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'epf'" title="EPF registration" max-width="max-w-lg">
    <p class="mb-3 text-sm text-muted">Only the EPF record changes: not the employee code, joining date, attendance ID or pay history. Temporary and permanent employees can both be registered.</p>
    <div class="grid gap-4 text-sm">
        @include('modules.hr._f', ['label' => 'Status', 'path' => 'modalForm.status', 'type' => 'select', 'live' => true, 'required' => true, 'options' => ['registered' => 'EPF Registered', 'not_registered' => 'Not Registered']])
        @if (($modalForm['status'] ?? '') === 'registered')
            @include('modules.hr._f', ['label' => 'EPF membership number', 'path' => 'modalForm.membership_number', 'required' => true, 'hint' => 'Enter the official number as issued; it is kept as text, so 001 stays 001. Suggestion from the series: '.($modalForm['suggested'] ?? '').' (not proof of registration).'])
            @include('modules.hr._f', ['label' => 'Registration effective date (optional)', 'path' => 'modalForm.effective_date', 'type' => 'date'])
        @endif
        @include('modules.hr._f', ['label' => 'Notes (optional)', 'path' => 'modalForm.notes', 'type' => 'textarea'])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitEpf" loading="submitEpf">Save</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'transfer'" title="Transfer employee" max-width="max-w-2xl">
    <p class="mb-3 text-sm text-muted">Permanent change of the home assignment. Leave a field blank to keep it. A future date stays pending and is applied on that day.</p>
    <div class="grid gap-4 text-sm sm:grid-cols-2">
        @include('modules.hr._f', ['label' => 'Effective date', 'path' => 'modalForm.effective_date', 'type' => 'date', 'required' => true])
        @include('modules.hr._f', ['label' => 'Factory / location', 'path' => 'modalForm.location_id', 'type' => 'select', 'live' => true, 'blank' => 'Keep '.($employee->location?->name ?? 'none'), 'options' => $options['locations']])
        @include('modules.hr._f', ['label' => 'Business division', 'path' => 'modalForm.division_id', 'type' => 'select', 'live' => true, 'blank' => 'Keep '.$employee->division?->name, 'options' => $options['tDivisions']])
        @include('modules.hr._f', ['label' => 'Operational section', 'path' => 'modalForm.section_id', 'type' => 'select', 'blank' => 'Keep '.($employee->section?->name ?? 'none'), 'options' => $options['tSections']])
        @include('modules.hr._f', ['label' => 'Department', 'path' => 'modalForm.department_id', 'type' => 'select', 'blank' => 'Keep '.$employee->department?->name, 'options' => $options['tDepartments']])
        @include('modules.hr._f', ['label' => 'Designation', 'path' => 'modalForm.designation_id', 'type' => 'select', 'blank' => 'Keep '.($employee->designation?->name ?? 'none'), 'options' => $options['designations']])
        @include('modules.hr._f', ['label' => 'Reporting manager', 'path' => 'modalForm.reporting_manager_id', 'type' => 'select', 'blank' => 'Keep '.($employee->manager?->display_name ?? 'none'), 'options' => $options['managers']])
        @include('modules.hr._f', ['label' => 'Reason (optional)', 'path' => 'modalForm.reason', 'type' => 'textarea', 'wide' => true])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitTransfer" loading="submitTransfer">Transfer</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'assignment'" title="Temporary assignment" max-width="max-w-2xl">
    <p class="mb-3 text-sm text-muted">Short-term work elsewhere (not the Temporary employment category). The home assignment, code and EPF do not change.</p>
    <div class="grid gap-4 text-sm sm:grid-cols-2">
        @include('modules.hr._f', ['label' => 'Business division', 'path' => 'modalForm.division_id', 'type' => 'select', 'live' => true, 'required' => true, 'options' => $options['tDivisions']])
        @include('modules.hr._f', ['label' => 'Factory / location (optional)', 'path' => 'modalForm.location_id', 'type' => 'select', 'live' => true, 'options' => $options['locations']])
        @include('modules.hr._f', ['label' => 'Operational section (optional)', 'path' => 'modalForm.section_id', 'type' => 'select', 'options' => $options['aSections']])
        @include('modules.hr._f', ['label' => 'Department (optional)', 'path' => 'modalForm.department_id', 'type' => 'select', 'options' => $options['aDepartments']])
        @include('modules.hr._f', ['label' => 'Starts', 'path' => 'modalForm.starts_at', 'type' => 'datetime-local', 'required' => true])
        @include('modules.hr._f', ['label' => 'Ends (optional)', 'path' => 'modalForm.ends_at', 'type' => 'datetime-local'])
        @include('modules.hr._f', ['label' => 'Reason (optional)', 'path' => 'modalForm.reason', 'wide' => true])
        @include('modules.hr._f', ['label' => 'Notes (optional)', 'path' => 'modalForm.notes', 'type' => 'textarea', 'wide' => true])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitAssignment" loading="submitAssignment">Create assignment</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'link'" title="User account">
    <p class="mb-3 text-sm text-muted">Linking an account grants <strong>no permissions</strong>. One user can be linked to one employee. Employment status and account status stay independent.</p>
    @include('modules.hr._f', ['label' => 'User account', 'path' => 'modalForm.user_id', 'type' => 'select', 'blank' => 'Not linked', 'options' => $options['users']])
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitLink" loading="submitLink">Save</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'status'" title="Employment status">
    <p class="mb-3 text-sm text-muted">The record is kept when employment ends. The linked user account is <strong>not</strong> changed; use “Deactivate linked user account” for that.</p>
    <div class="grid gap-4 text-sm">
        @include('modules.hr._f', ['label' => 'Status', 'path' => 'modalForm.status', 'type' => 'select', 'live' => true, 'required' => true, 'options' => $options['statuses']])
        @include('modules.hr._f', ['label' => 'Effective date', 'path' => 'modalForm.effective_date', 'type' => 'date'])
        @if (in_array($modalForm['status'] ?? '', ['resigned', 'terminated', 'retired'], true))
            @include('modules.hr._f', ['label' => 'Resignation / notice date (optional)', 'path' => 'modalForm.resignation_date', 'type' => 'date'])
            @include('modules.hr._f', ['label' => 'Last working date (optional)', 'path' => 'modalForm.last_working_date', 'type' => 'date'])
        @endif
        @include('modules.hr._f', ['label' => 'Reason (optional)', 'path' => 'modalForm.reason', 'type' => 'textarea'])
    </div>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="submitStatus" loading="submitStatus">Save</x-ui.button></x-slot:footer>
</x-ui.modal>

<x-ui.modal :show="$modal === 'photo'" title="Photograph">
    <x-form.field label="Image (JPG, PNG or WebP, up to 2 MB)" name="photo" :required="true">
        <input type="file" wire:model="photo" accept="image/png,image/jpeg,image/webp" id="photo" class="block w-full text-sm">
    </x-form.field>
    <p class="mt-2 text-xs text-muted">Stored privately; shown only to people who may see personal information.</p>
    <x-slot:footer><x-ui.button wire:click="closeModal">Cancel</x-ui.button><x-ui.button variant="primary" wire:click="savePhoto" loading="savePhoto">Save</x-ui.button></x-slot:footer>
</x-ui.modal>
