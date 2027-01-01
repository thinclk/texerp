<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\HR\Actions\ChangeEmploymentStatus;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\CreateEmployee;
use App\Modules\HR\Actions\CreateTemporaryAssignment;
use App\Modules\HR\Actions\DeactivateEmployeeUser;
use App\Modules\HR\Actions\ExtendConfirmationPeriod;
use App\Modules\HR\Actions\LinkEmployeeUser;
use App\Modules\HR\Actions\SaveEpfRegistration;
use App\Modules\HR\Actions\TransferEmployee;
use App\Modules\HR\Actions\UpdateEmployee;
use App\Modules\HR\Actions\UpdateEmployeePhoto;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrSettings;
use App\Modules\HR\Services\NumberingService;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\HR\Support\PickLists;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One page for creating and for viewing / editing an employee (the same header, tabs and cards).
 * Thin: binds state and calls Actions. Personal values are loaded into the browser state ONLY for users who may
 * see them, and compensation / banking / documents / history live in their own components that authorise themselves.
 */
class Show extends Component
{
    use HandlesActions, WithFileUploads;

    private const PERSONAL = EmployeeRules::PERSONAL;

    private const MODALS = ['confirm', 'extend', 'epf', 'transfer', 'assignment', 'link', 'status', 'photo'];

    /** Tab each field is shown on (anything not listed is on the first tab). */
    private const TAB_FIELDS = [
        'personal' => EmployeeRules::PERSONAL,
        'employment' => ['employment_type_id', 'grade_id', 'contract_start_date', 'contract_end_date', 'location_id', 'division_id', 'section_id', 'department_id', 'designation_id', 'reporting_manager_id', 'device_ids'],
    ];

    #[Locked]
    public ?int $employeeId = null;

    /** New record only: entering someone who is already employed (otherwise a new hire). */
    public bool $isExisting = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $tab = 'overview';

    public ?string $modal = null;

    /** @var array<string, mixed> */
    public array $modalForm = [];

    public $photo = null;

    public int $activityLimit = 10;

    public function mount(?int $employee = null): void
    {
        $user = auth()->user();
        if ($employee !== null) {
            $model = Employee::query()->findOrFail($employee);
            $this->authorize('view', $model);
            $this->employeeId = $model->id;
            $this->fillForm($model);
        } else {
            $this->authorize('create', Employee::class);
            $this->form = $this->blank();
        }
    }

    private function employee(): ?Employee
    {
        if ($this->employeeId === null) {
            return null;
        }
        $employee = Employee::query()->with(['division', 'department', 'section', 'location', 'designation', 'grade', 'employmentType', 'manager', 'epf'])->findOrFail($this->employeeId);
        $this->authorize('view', $employee); // re-checked on every request, not only on mount

        return $employee;
    }

    private function can(string $permission): bool
    {
        return auth()->user()->can($permission);
    }

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return [
            'mode' => 'new_hire', 'employment_category' => 'temporary', 'status' => 'active', 'employee_code' => '', 'employee_number' => '',
            'salutation' => '', 'first_name' => '', 'middle_name' => '', 'last_name' => '', 'preferred_name' => '', 'company_email' => '',
            'gender' => '', 'date_of_birth' => '', 'nic_number' => '', 'nationality' => 'Sri Lankan', 'marital_status' => '', 'religion' => '', 'blood_group' => '',
            'mobile' => '', 'alternative_phone' => '', 'personal_email' => '', 'current_address' => '', 'permanent_address' => '',
            'location_id' => '', 'division_id' => '', 'section_id' => '', 'department_id' => '', 'designation_id' => '', 'grade_id' => '',
            'employment_type_id' => '', 'reporting_manager_id' => '', 'date_of_joining' => today()->toDateString(), 'contract_start_date' => '', 'contract_end_date' => '',
            'epf_status' => '', 'epf_membership_number' => '', 'epf_effective_date' => '', 'epf_notes' => '',
            'emergency_contacts' => [], 'device_ids' => [],
        ];
    }

    private function fillForm(Employee $e): void
    {
        $s = fn ($v) => $v === null ? '' : (string) $v;
        $d = fn ($v) => $v?->format('Y-m-d') ?? '';
        $form = [
            'employee_number' => $s($e->employee_number), 'salutation' => $s($e->salutation), 'first_name' => $s($e->first_name), 'middle_name' => $s($e->middle_name),
            'last_name' => $s($e->last_name), 'preferred_name' => $s($e->preferred_name), 'company_email' => $s($e->company_email),
            'location_id' => $s($e->location_id), 'division_id' => $s($e->division_id), 'section_id' => $s($e->section_id), 'department_id' => $s($e->department_id),
            'designation_id' => $s($e->designation_id), 'grade_id' => $s($e->grade_id), 'employment_type_id' => $s($e->employment_type_id),
            'reporting_manager_id' => $s($e->reporting_manager_id), 'date_of_joining' => $d($e->date_of_joining),
            'contract_start_date' => $d($e->contract_start_date), 'contract_end_date' => $d($e->contract_end_date),
            'device_ids' => $e->deviceIds()->whereNull('attendance_device_id')->where('is_active', true)->orderByDesc('is_primary')->orderBy('id')->get(['device_label', 'identifier'])->map(fn ($x) => $x->only(['device_label', 'identifier']))->all(),
        ];
        if ($this->can('hr.personal.view')) {
            $form += [
                'gender' => $s($e->gender), 'date_of_birth' => $d($e->date_of_birth), 'nic_number' => $s($e->nic_number),
                'nationality' => $s($e->nationality), 'marital_status' => $s($e->marital_status), 'religion' => $s($e->religion), 'blood_group' => $s($e->blood_group), 'mobile' => $s($e->mobile),
                'alternative_phone' => $s($e->alternative_phone), 'personal_email' => $s($e->personal_email), 'current_address' => $s($e->current_address),
                'permanent_address' => $s($e->permanent_address),
                'emergency_contacts' => $e->emergencyContacts()->get(['name', 'relationship', 'phone', 'alternative_phone'])->map(fn ($c) => array_map($s, $c->only(['name', 'relationship', 'phone', 'alternative_phone'])))->all(),
            ];
        }
        $this->form = $form;
    }

    public function updatedTab(): void
    {
        if (! array_key_exists($this->tab, $this->tabs())) {
            $this->tab = 'overview';
        }
    }

    /** @return array<string, string> only tabs the user may open */
    private function tabs(): array
    {
        $tabs = ['overview' => $this->employeeId ? 'Overview' : 'Basic Details'];
        if ($this->employeeId === null || $this->can('hr.personal.view')) {
            $tabs['personal'] = 'Personal Information';
        }
        $tabs['employment'] = 'Employment';
        if ($this->employeeId !== null) {
            $this->can('hr.compensation.view') && $tabs['compensation'] = 'Compensation';
            ($this->can('hr.banking.view') || $this->can('hr.epf.view')) && $tabs['banking'] = 'Banking & Statutory';
            $this->can('hr.documents.view') && $tabs['documents'] = 'Documents';
            ($this->can('hr.shift-assignments.view') || $this->can('hr.roster.view')) && $tabs['schedule'] = 'Work Schedule';
            $this->can('hr.history.view') && $tabs['history'] = 'History';
            $this->can('core.audit.view') && $tabs['activity'] = 'Activity';
        }

        return $tabs;
    }

    public function showMoreActivity(): void
    {
        $this->activityLimit = min($this->activityLimit + 10, 100);
    }

    public function addContact(): void
    {
        count($this->form['emergency_contacts'] ?? []) < 10 && $this->form['emergency_contacts'][] = ['name' => '', 'relationship' => '', 'phone' => '', 'alternative_phone' => ''];
    }

    public function removeContact(int $i): void
    {
        unset($this->form['emergency_contacts'][$i]);
        $this->form['emergency_contacts'] = array_values($this->form['emergency_contacts']);
    }

    public function addDevice(): void
    {
        count($this->form['device_ids'] ?? []) < 10 && $this->form['device_ids'][] = ['device_label' => 'default', 'identifier' => ''];
    }

    public function removeDevice(int $i): void
    {
        unset($this->form['device_ids'][$i]);
        $this->form['device_ids'] = array_values($this->form['device_ids']);
    }

    public function updatedFormDivisionId(): void
    {
        if ($this->employeeId === null) {
            $this->form['section_id'] = '';
            $this->form['department_id'] = '';
        }
    }

    public function updatedIsExisting(): void
    {
        if ($this->employeeId !== null) {
            return;
        }
        $this->form['mode'] = $this->isExisting ? 'existing' : 'new_hire';
        if (! $this->isExisting) {
            // Hidden fields must not be submitted with a new hire.
            $this->form = array_replace($this->form, ['employment_category' => 'temporary', 'status' => 'active', 'employee_code' => '', 'employee_number' => '']);
        }
        $this->resetErrorBag();
    }

    public function updatedFormEmploymentTypeId(): void
    {
        if (! $this->hasContractPeriod()) {
            $this->form['contract_start_date'] = '';
            $this->form['contract_end_date'] = '';
        }
    }

    private function hasContractPeriod(): bool
    {
        $id = (int) ($this->form['employment_type_id'] ?? 0);

        return $id > 0 && EmploymentType::query()->whereKey($id)->where('has_contract_period', true)->exists();
    }

    /** Opens the tab holding the first problem (if the open one has none) and says which tab each problem is on. */
    protected function invalidLines(array $errors): array
    {
        if ($this->modal !== null) {
            return array_merge(...array_values($errors));
        }
        $tabs = $this->tabs();
        $lines = [];
        $found = [];
        foreach ($errors as $field => $messages) {
            $root = explode('.', $field)[0];
            $tab = collect(self::TAB_FIELDS)->search(fn ($fields) => in_array($root, $fields, true)) ?: 'overview';
            $found[] = $tab;
            foreach ($messages as $message) {
                $lines[] = isset($tabs[$tab]) ? "{$tabs[$tab]}: {$message}" : $message;
            }
        }
        if ($found !== [] && ! in_array($this->tab, $found, true)) {
            $this->tab = array_values(array_intersect(array_keys($tabs), $found))[0] ?? $this->tab;
        }

        return $lines;
    }

    public function useSuggestedEpf(): void
    {
        $this->form['epf_membership_number'] = app(NumberingService::class)->peek(app(CompanySettings::class)->requireCurrent(), SeriesKey::EpfNumber);
    }

    public function save(CreateEmployee $create, UpdateEmployee $update): void
    {
        $user = auth()->user();
        if ($this->employeeId === null) {
            [$ok, $saved] = $this->run(fn () => $create->execute($user, $this->form), 'form');
            if ($ok) {
                session()->flash('success', 'Employee created.');
                $this->redirect(route('hr.employees.index'));
            }

            return;
        }

        $editable = ['salutation', 'first_name', 'middle_name', 'last_name', 'preferred_name', 'company_email', 'employee_number', 'grade_id', 'employment_type_id', 'contract_start_date', 'contract_end_date', 'device_ids'];
        $payload = Arr::only($this->form, $editable);
        if ($this->can('hr.personal.update')) {
            $payload += Arr::only($this->form, self::PERSONAL);
        }
        [$ok] = $this->run(fn () => $update->execute($user, $this->employee(), $payload), 'form', 'Employee saved.');
        $ok && $this->fillForm($this->employee());
    }

    public function savePhoto(UpdateEmployeePhoto $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->photo), 'photo', 'Photograph saved.');
        if ($ok) {
            $this->reset('photo', 'modal');
        }
    }

    public function removePhoto(UpdateEmployeePhoto $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->employee(), null), 'photo', 'Photograph removed.');
    }

    // ---- lifecycle modals --------------------------------------------------------------------------------------------
    public function openModal(string $name): void
    {
        abort_unless(in_array($name, self::MODALS, true) && $this->employeeId !== null, 404);
        $e = $this->employee();
        $this->resetErrorBag();
        $this->modal = $name;
        $this->modalForm = match ($name) {
            'confirm' => ['effective_date' => today()->toDateString(), 'employee_code' => '', 'notes' => '', 'suggested' => app(NumberingService::class)->peek(app(CompanySettings::class)->requireCurrent(), SeriesKey::PermanentEmployee)],
            'extend' => ['new_date' => $e->expected_confirmation_date?->addMonthsNoOverflow(1)->toDateString() ?? '', 'reason' => ''],
            'epf' => [
                'status' => $e->epf?->status->value ?? 'not_registered',
                'membership_number' => $this->can('hr.epf.view') ? (string) ($e->epf?->membership_number ?? '') : '',
                'effective_date' => $this->can('hr.epf.view') ? ($e->epf?->effective_date?->format('Y-m-d') ?? '') : '', 'notes' => '',
                'suggested' => app(NumberingService::class)->peek(app(CompanySettings::class)->requireCurrent(), SeriesKey::EpfNumber),
            ],
            'transfer' => ['effective_date' => today()->toDateString(), 'location_id' => '', 'division_id' => '', 'section_id' => '', 'department_id' => '', 'designation_id' => '', 'reporting_manager_id' => '', 'reason' => ''],
            'assignment' => ['division_id' => '', 'location_id' => '', 'section_id' => '', 'department_id' => '', 'starts_at' => now()->format('Y-m-d\TH:i'), 'ends_at' => '', 'reason' => '', 'notes' => ''],
            'link' => ['user_id' => (string) ($e->user_id ?? '')],
            'status' => ['status' => $e->status->value, 'effective_date' => today()->toDateString(), 'resignation_date' => '', 'last_working_date' => '', 'reason' => ''],
            default => [],
        };
    }

    public function closeModal(): void
    {
        $this->reset('modal', 'modalForm', 'photo');
        $this->resetErrorBag();
    }

    private function finish(bool $ok): void
    {
        if ($ok) {
            $this->closeModal();
            $this->fillForm($this->employee());
        }
    }

    public function submitConfirm(ConfirmEmployment $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), Arr::except($this->modalForm, 'suggested')), 'modalForm', 'Employment confirmed.');
        $this->finish($ok);
    }

    public function submitExtend(ExtendConfirmationPeriod $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->modalForm), 'modalForm', 'Confirmation date updated.');
        $this->finish($ok);
    }

    public function submitEpf(SaveEpfRegistration $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), Arr::except($this->modalForm, 'suggested')), 'modalForm', 'EPF registration saved.');
        $this->finish($ok);
    }

    public function submitTransfer(TransferEmployee $action): void
    {
        [$ok, $t] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->modalForm), 'modalForm');
        if ($ok) {
            $this->toast('success', $t->status === 'pending' ? 'Transfer scheduled for '.$t->effective_date->format('j M Y').'.' : 'Employee transferred.');
        }
        $this->finish($ok);
    }

    public function submitAssignment(CreateTemporaryAssignment $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->modalForm), 'modalForm', 'Temporary assignment created.');
        $this->finish($ok);
    }

    public function submitLink(LinkEmployeeUser $action): void
    {
        $userId = ($this->modalForm['user_id'] ?? '') === '' ? null : (int) $this->modalForm['user_id'];
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $userId), 'modalForm', $userId ? 'User account linked.' : 'User account unlinked.');
        $this->finish($ok);
    }

    public function submitStatus(ChangeEmploymentStatus $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->employee(), $this->modalForm), 'modalForm', 'Status updated.');
        $this->finish($ok);
    }

    public function deactivateUser(DeactivateEmployeeUser $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->employee()), '', 'User account deactivated.');
    }

    public function render(): View
    {
        $user = auth()->user();
        $employee = $this->employee();
        $tabs = $this->tabs();
        $this->tab = array_key_exists($this->tab, $tabs) ? $this->tab : 'overview';

        $int = fn (string $k) => ($this->form[$k] ?? '') === '' ? null : (int) $this->form[$k];
        $divisionId = $int('division_id');
        $access = app(EmployeeAccess::class);

        $mf = $this->modalForm;
        $mInt = fn (string $k) => ($mf[$k] ?? '') === '' ? null : (int) $mf[$k];

        $activity = null;
        $hasMore = false;
        if ($employee && $this->tab === 'activity' && $this->can('core.audit.view')) {
            $entries = AuditLog::query()->with('user:id,name,username')->where('entity_type', 'Employee')->where('entity_id', $employee->id)
                ->latest('id')->limit($this->activityLimit + 1)->get();
            $hasMore = $entries->count() > $this->activityLimit;
            $activity = $entries->take($this->activityLimit);
        }

        $previous = $employee ? Employee::query()->visibleTo($user)->where('hr_employees.id', '>', $employee->id)->orderBy('hr_employees.id')->value('hr_employees.id') : null;
        $next = $employee ? Employee::query()->visibleTo($user)->where('hr_employees.id', '<', $employee->id)->orderByDesc('hr_employees.id')->value('hr_employees.id') : null;

        $transferDivision = $mInt('division_id') ?? $employee?->division_id;
        $assignDivision = $mInt('division_id');

        return view('modules.hr.employees.show', [
            'employee' => $employee,
            'tabs' => $tabs,
            'creating' => $employee === null,
            'canUpdate' => $employee ? $access->can($user, 'hr.employees.update', $employee) : true,
            'canPersonalView' => $this->can('hr.personal.view'),
            'canPersonalEdit' => $this->can('hr.personal.update'),
            'canEpfView' => $this->can('hr.epf.view'),
            'canExisting' => $this->can('hr.employees.enter-existing'),
            'canAssignCode' => $this->can('hr.employees.assign-code'),
            'canEpfManage' => $this->can('hr.epf.manage'),
            'showContract' => $this->hasContractPeriod(),
            'can' => $employee ? [
                'confirm' => $employee->isTemporary() && ! $employee->status->isLeaver() && $access->can($user, 'hr.confirmations.confirm', $employee),
                'extend' => $employee->isTemporary() && ! $employee->status->isLeaver() && $access->can($user, 'hr.confirmations.extend', $employee),
                'epf' => $access->can($user, 'hr.epf.manage', $employee),
                'transfer' => ! $employee->status->isLeaver() && $access->can($user, 'hr.transfers.create', $employee),
                'assignment' => ! $employee->status->isLeaver() && $access->can($user, 'hr.assignments.create', $employee),
                'link' => $access->can($user, 'hr.employees.link-user', $employee),
                'status' => $access->can($user, 'hr.employees.manage-status', $employee),
                'deactivateUser' => $employee->user_id && $access->can($user, 'hr.employees.deactivate-user', $employee) && ($employee->status->isLeaver() || $employee->status === EmploymentStatus::Inactive),
                'photo' => $this->can('hr.personal.update') && $access->can($user, 'hr.employees.update', $employee),
            ] : [],
            'linkedUser' => $employee?->user_id ? User::query()->find($employee->user_id, ['id', 'name', 'username', 'status']) : null,
            'codes' => $employee ? $employee->codes()->orderByDesc('id')->get() : collect(),
            'directReports' => $employee ? Employee::query()->visibleTo($user)->where('reporting_manager_id', $employee->id)->count() : 0,
            'options' => [
                'salutations' => array_combine(EmployeeRules::SALUTATIONS, EmployeeRules::SALUTATIONS),
                'genders' => EmployeeRules::GENDERS, 'marital' => EmployeeRules::MARITAL, 'religions' => EmployeeRules::RELIGIONS, 'blood' => EmployeeRules::BLOOD,
                'categories' => collect(EmploymentCategory::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all(),
                'statuses' => collect(EmploymentStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all(),
                'types' => PickLists::employmentTypes($int('employment_type_id')),
                'grades' => PickLists::grades($int('grade_id')),
                'designations' => PickLists::designations($int('designation_id')),
                'locations' => PickLists::locations($int('location_id')),
                'divisions' => PickLists::divisions($user, $int('division_id')),
                'departments' => PickLists::departments($user, $divisionId, $int('department_id')),
                'sections' => PickLists::sections($user, $divisionId, $int('location_id'), $int('section_id')),
                'managers' => PickLists::managers($user, $employee?->id),
                // modal pick lists
                'tDivisions' => PickLists::divisions($user), 'tDepartments' => PickLists::departments($user, $transferDivision),
                'tSections' => PickLists::sections($user, $transferDivision, $mInt('location_id')),
                'aDepartments' => PickLists::departments($user, $assignDivision), 'aSections' => PickLists::sections($user, $assignDivision, $mInt('location_id')),
                'users' => $this->modal === 'link' ? PickLists::linkableUsers($employee?->user_id) : [],
            ],
            'activity' => $activity, 'hasMoreActivity' => $hasMore,
            'previous' => $previous, 'next' => $next,
            'confirmationMonths' => app(HrSettings::class)->confirmationMonths(),
            'title' => $employee ? $employee->display_name : 'New Employee',
        ])->title($employee ? $employee->display_name : 'New Employee');
    }
}
