<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Core\Navigation\NavigationRegistry;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\CreateTemporaryAssignment;
use App\Modules\HR\Actions\SaveCompensation;
use App\Modules\HR\Actions\SaveEpfRegistration;
use App\Modules\HR\Actions\TransferEmployee;
use App\Modules\HR\Livewire\Assignments;
use App\Modules\HR\Livewire\Employees\Index;
use App\Modules\HR\Livewire\Employees\Show;
use App\Modules\HR\Livewire\NumberingSeriesPage;
use App\Modules\HR\Livewire\SettingsPage;
use App\Modules\HR\Livewire\Transfers;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Services\HrSettings;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use Livewire\Livewire;

class PagesTest extends HrTestCase
{
    public function test_the_hr_workspace_is_one_sidebar_entry_with_grouped_real_links(): void
    {
        $user = $this->hrUser();
        $this->actingAs($user);
        $nav = app(NavigationRegistry::class);

        $this->assertContains('hr', array_map(fn ($w) => $w->key, $nav->workspaces($user)));
        $landing = fn (string $key) => $nav->landing($nav->workspace($key, $user), $user);
        $labels = fn (string $key, string $section) => array_map(fn ($i) => $i->label, $landing($key)['sections'][$section]);
        $this->assertSame([], $landing('hr')['sections'], 'the overview holds no master links');
        $this->assertSame(['hr-lifecycle', 'hr-time', 'hr-config'], array_map(fn ($w) => $w->key, $landing('hr')['children']));
        $this->assertSame(['Employees', 'Employment Confirmations', 'Employee Transfers', 'Temporary Assignments', 'Employee Documents'], $labels('hr-lifecycle', 'Employee Management'));
        $this->assertSame(['Employment Types', 'Employee Grades', 'Document Types', 'Numbering Series'], $labels('hr-config', 'Employment'));
        $this->assertSame(['Salary Calculation Types', 'Salary Components'], $labels('hr-config', 'Pay'));
        $this->assertSame(['HR Settings'], $labels('hr-config', 'General'));
        foreach (['hr-lifecycle', 'hr-time', 'hr-config'] as $key) {
            foreach ($landing($key)['sections'] as $items) {
                foreach ($items as $item) {
                    $this->assertTrue(\Route::has($item->route), $item->route);
                }
            }
        }
        $this->get(route('hr.dashboard'))->assertOk()->assertSee('Total employees')->assertSee('Employee Lifecycle')->assertSee('HR Configuration');
        $this->get(route('core.home'))->assertOk()->assertSee('Human Resources');
    }

    public function test_the_workspace_is_hidden_and_closed_without_permission(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody);
        $this->get(route('hr.dashboard'))->assertForbidden();
        $this->get(route('hr.employees.index'))->assertForbidden();
        $this->get(route('core.home'))->assertOk()->assertDontSee('Human Resources');

        $listOnly = $this->userWithPermissions('hr.employees.view'); // reaches Employee Lifecycle, but not the overview
        $this->actingAs($listOnly)->get(route('hr.dashboard'))->assertForbidden();
        $this->assertNull(app(NavigationRegistry::class)->workspace('hr', $listOnly));
        $this->assertSame(['hr-lifecycle'], array_map(fn ($w) => $w->key, app(NavigationRegistry::class)->children('hr', $listOnly)));
    }

    public function test_the_dashboard_shows_the_department_by_employment_type_breakdown(): void
    {
        $admin = $this->hrUser();
        $this->makeEmployee($admin);
        $this->makeEmployee($admin, ['first_name' => 'Two', 'employment_type_id' => $this->type('CONTRACT')->id]);
        $this->actingAs($admin)->get(route('core.workspaces.show', 'hr-lifecycle'))->assertOk()->assertSee('by department and employment type')->assertSee('Knitting')->assertSee('Contract');
    }

    public function test_every_hr_page_renders_for_an_authorised_user(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveCompensation::class)->execute($admin, $e, ['salary_calculation_type_id' => SalaryCalculationType::value('id'), 'base_rate' => '1000', 'effective_from' => '2026-01-15']);
        $this->actingAs($admin);
        foreach (['hr.dashboard', 'hr.employees.index', 'hr.employees.create', 'hr.confirmations.index', 'hr.transfers.index', 'hr.assignments.index', 'hr.documents.index', 'hr.numbering.index', 'hr.settings.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('hr.employees.show', $e))->assertOk()->assertSee($e->display_name);
        foreach (['overview', 'personal', 'employment', 'compensation', 'banking', 'documents', 'history', 'activity'] as $tab) {
            Livewire::test(Show::class, ['employee' => $e->id])->set('tab', $tab)->assertOk()->assertSee($e->display_name);
        }
    }

    public function test_tabs_and_actions_are_shown_only_when_permitted(): void
    {
        $e = $this->makeEmployee();
        $this->actingAs($this->userWithPermissions('hr.dashboard.view', 'hr.employees.view'));
        $page = Livewire::test(Show::class, ['employee' => $e->id]);
        $page->assertDontSee('Compensation')->assertDontSee('Banking')->assertDontSee('Documents')->assertDontSee('Personal Information')
            ->assertDontSee('Confirm employment')->assertDontSee('Transfer employee')->assertDontSee('Update EPF registration')->assertDontSee('Link a user account');

        $this->actingAs($this->hrUser());
        Livewire::test(Show::class, ['employee' => $e->id])->assertSee('Confirm employment')->assertSee('Extend temporary period')->assertSee('Update EPF registration')
            ->assertSee('Transfer employee')->assertSee('Create temporary assignment')->assertSee('Link a user account')->assertSee('Update employment status');
    }

    public function test_personal_data_never_reaches_the_browser_for_users_who_may_not_see_it(): void
    {
        $e = $this->makeEmployee(null, ['nic_number' => '199012345678', 'mobile' => '0771112223', 'current_address' => '12 Temple Road']);
        $this->actingAs($this->hrUser('hr.personal.view'));
        $page = Livewire::test(Show::class, ['employee' => $e->id])->set('tab', 'overview');
        $this->assertArrayNotHasKey('nic_number', $page->get('form'));
        $this->assertArrayNotHasKey('mobile', $page->get('form'));
        $page->assertDontSee('199012345678')->assertDontSee('0771112223');
        $this->get(route('hr.employees.show', $e))->assertDontSee('12 Temple Road');
        $this->get(route('hr.employees.photo', $e))->assertForbidden();
    }

    public function test_an_employee_can_be_created_from_the_page_and_the_new_record_page_matches_the_record_page(): void
    {
        $admin = $this->hrUser();
        $this->actingAs($admin);
        $this->get(route('hr.employees.create'))->assertOk()->assertSee('New Employee')->assertSee('Basic Info')->assertSee('set automatically')->assertSee('Not Saved');

        $page = Livewire::test(Show::class)->set('form.first_name', 'Kamal')->set('form.last_name', 'Silva')
            ->set('form.division_id', (string) $this->division('KNIT')->id)->set('form.department_id', (string) $this->department('KNITTING')->id)
            ->set('form.employment_type_id', (string) $this->type()->id)->set('form.date_of_joining', '2026-12-01')->call('save')->assertHasNoErrors();
        $e = Employee::where('first_name', 'Kamal')->firstOrFail();
        $page->assertRedirect(route('hr.employees.index'));
        $this->assertSame('Employee created.', session('success'));
        $this->assertTrue($e->isTemporary());
    }

    public function test_page_validation_errors_land_on_the_form(): void
    {
        $this->actingAs($this->hrUser());
        Livewire::test(Show::class)->call('save')->assertHasErrors(['form.first_name', 'form.division_id', 'form.department_id', 'form.employment_type_id']);
    }

    public function test_missing_fields_raise_a_warning_and_open_the_tab_that_holds_them(): void
    {
        $this->actingAs($this->hrUser());

        Livewire::test(Show::class)->set('form.first_name', 'Kamal')->call('save')
            ->assertSet('tab', 'employment')
            ->assertDispatched('toast', fn ($name, $p) => $p['type'] === 'warning' && str_contains($p['message'], 'Employment: The department field is required.'));
    }

    public function test_the_new_record_hides_existing_employee_fields_until_ticked(): void
    {
        $this->actingAs($this->hrUser());

        Livewire::test(Show::class)->assertDontSee('Employee number')->assertDontSee('Employment category')->assertDontSee('Expected confirmation date')
            ->set('isExisting', true)->assertSet('form.mode', 'existing')->assertSee('Employee number')->assertSee('Employment category')->assertDontSee('Confirmation date')
            ->set('form.employee_number', 'N-1')->set('isExisting', false)->assertSet('form.mode', 'new_hire')->assertSet('form.employee_number', '');
    }

    public function test_contract_dates_appear_only_for_types_with_a_contract_period(): void
    {
        $this->actingAs($this->hrUser());

        Livewire::test(Show::class)->set('tab', 'employment')->assertDontSee('Contract start')
            ->set('form.employment_type_id', (string) $this->type('CONTRACT')->id)->assertSee('Contract start')
            ->set('form.contract_start_date', '2026-01-01')
            ->set('form.employment_type_id', (string) $this->type()->id)->assertDontSee('Contract start')->assertSet('form.contract_start_date', '');
    }

    public function test_editing_from_the_page_saves_through_the_action(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->actingAs($admin);
        Livewire::test(Show::class, ['employee' => $e->id])->set('form.first_name', 'Renamed')->call('save')->assertHasNoErrors();
        $this->assertSame('Renamed Perera', $e->fresh()->display_name);
    }

    public function test_lifecycle_dialogs_work_end_to_end(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->actingAs($admin);
        $page = Livewire::test(Show::class, ['employee' => $e->id]);

        $page->call('openModal', 'epf')->set('modalForm.status', 'registered')->set('modalForm.membership_number', '007')->call('submitEpf')->assertHasNoErrors();
        $this->assertSame('007', $e->fresh()->epf->membership_number);

        $page->call('openModal', 'extend')->set('modalForm.new_date', '2026-12-31')->set('modalForm.reason', 'Training pending')->call('submitExtend')->assertHasNoErrors();
        $this->assertSame('2026-12-31', $e->fresh()->expected_confirmation_date->toDateString());

        $page->call('openModal', 'transfer')->set('modalForm.designation_id', (string) Designation::value('id'))->call('submitTransfer')->assertHasNoErrors();
        $this->assertNotNull($e->fresh()->designation_id);

        $page->call('openModal', 'assignment')->set('modalForm.division_id', (string) $this->division('GARMENT')->id)->set('modalForm.starts_at', now()->addDay()->format('Y-m-d\TH:i'))->call('submitAssignment')->assertHasNoErrors();
        $this->assertSame(1, $e->temporaryAssignments()->count());

        $user = User::factory()->create();
        $page->call('openModal', 'link')->set('modalForm.user_id', (string) $user->id)->call('submitLink')->assertHasNoErrors();
        $this->assertSame($user->id, $e->fresh()->user_id);

        $page->call('openModal', 'confirm')->set('modalForm.effective_date', '2026-12-01')->call('submitConfirm')->assertHasNoErrors();
        $this->assertTrue($e->fresh()->isPermanent());

        $page->call('openModal', 'status')->set('modalForm.status', 'suspended')->call('submitStatus')->assertHasNoErrors();
        $this->assertSame('suspended', $e->fresh()->status->value);
    }

    public function test_modals_cannot_be_opened_without_authority_to_act(): void
    {
        $e = $this->makeEmployee();
        $this->actingAs($this->userWithPermissions('hr.dashboard.view', 'hr.employees.view'));
        $page = Livewire::test(Show::class, ['employee' => $e->id])->call('openModal', 'confirm')->set('modalForm.effective_date', '2026-12-01')->call('submitConfirm');
        $this->assertTrue($e->fresh()->isTemporary(), 'the Action refuses even if the dialog was forced open');
    }

    public function test_the_list_searches_current_and_previous_codes_and_filters(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin, ['first_name' => 'Alpha']);
        $b = $this->makeEmployee($admin, ['first_name' => 'Beta', 'employee_number' => 'EMP-9001']);
        app(ConfirmEmployment::class)->execute($admin, $a, ['effective_date' => '2026-07-15']);
        $this->actingAs($admin);

        Livewire::test(Index::class)->set('search', 'HR-EMP-T-00001')->assertSee('Alpha')->assertDontSee('Beta');
        Livewire::test(Index::class)->set('search', 'HR-EMP-00001')->assertSee('Alpha')->assertDontSee('Beta');
        Livewire::test(Index::class)->set('search', 'EMP-9001')->assertSee('Beta')->assertDontSee('Alpha');
        Livewire::test(Index::class)->set('filters', [['field' => 'category', 'op' => 'is', 'value' => 'permanent']])->assertSee('Alpha')->assertDontSee('Beta');
        Livewire::test(Index::class)->set('filters', [['field' => 'category', 'op' => 'is', 'value' => 'temporary']])->assertSee('Beta')->assertDontSee('Alpha');
        Livewire::test(Index::class)->set('filters', [['field' => 'status', 'op' => 'is', 'value' => 'inactive']])->assertDontSee('Alpha')->assertDontSee('Beta');
        Livewire::test(Index::class)->set('filters', [['field' => 'joined', 'op' => 'after', 'value' => '2026-12-31']])->assertDontSee('Alpha');
        Livewire::test(Index::class)->set('sort', 'code')->call('sortBy', 'code')->assertOk();
    }

    public function test_epf_filter_and_column_are_available_only_with_epf_permission(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $e, ['status' => 'registered', 'membership_number' => '001']);

        $this->actingAs($admin);
        Livewire::test(Index::class)->set('filters', [['field' => 'epf', 'op' => 'is', 'value' => 'registered']])->assertSee($e->display_name)->assertSee('EPF Registered');
        Livewire::test(Index::class)->set('filters', [['field' => 'epf', 'op' => 'is', 'value' => 'not_registered']])->assertDontSee($e->display_name);

        $this->actingAs($this->hrUser('hr.epf.view'));
        Livewire::test(Index::class)->set('filters', [['field' => 'epf', 'op' => 'is', 'value' => 'not_recorded']])->assertSee($e->display_name)->assertDontSee('EPF Registered');
    }

    public function test_the_confirmation_filter_uses_the_reminder_period(): void
    {
        $admin = $this->hrUser();
        $soon = $this->makeEmployee($admin, ['first_name' => 'Soonish', 'date_of_joining' => today()->subMonths(6)->addDays(10)->toDateString()]);
        $late = $this->makeEmployee($admin, ['first_name' => 'Lateish', 'date_of_joining' => today()->subMonths(8)->toDateString()]);
        $far = $this->makeEmployee($admin, ['first_name' => 'Faraway', 'date_of_joining' => today()->toDateString()]);
        $this->actingAs($admin);
        Livewire::test(Index::class)->set('filters', [['field' => 'confirmation', 'op' => 'is', 'value' => 'upcoming']])->assertSee('Soonish')->assertDontSee('Lateish')->assertDontSee('Faraway');
        Livewire::test(Index::class)->set('filters', [['field' => 'confirmation', 'op' => 'is', 'value' => 'overdue']])->assertSee('Lateish')->assertDontSee('Soonish');
    }

    public function test_the_numbering_and_settings_pages_save(): void
    {
        $this->actingAs($this->hrUser());
        Livewire::test(NumberingSeriesPage::class)->set('series.epf_number.next_number', '31')->call('save', 'epf_number')->assertHasNoErrors();
        $this->assertSame(31, NumberingSeries::where('series_key', 'epf_number')->value('next_number'));
        Livewire::test(SettingsPage::class)->set('values.hr_confirmation_period_months', '9')->call('save')->assertHasNoErrors();
        $this->assertSame(9, app(HrSettings::class)->confirmationMonths());
        Livewire::test(SettingsPage::class)->set('values.hr_confirmation_period_months', '0')->call('save')->assertHasErrors('values.hr_confirmation_period_months');
    }

    public function test_the_numbering_and_settings_pages_are_read_only_without_update_permission(): void
    {
        $user = $this->hrUser('hr.numbering.update', 'hr.settings.update');
        $this->actingAs($user);
        $this->get(route('hr.numbering.index'))->assertOk();
        Livewire::test(NumberingSeriesPage::class)->set('series.epf_number.next_number', '99')->call('save', 'epf_number');
        $this->assertSame(1, NumberingSeries::where('series_key', 'epf_number')->value('next_number'));
        Livewire::test(SettingsPage::class)->set('values.hr_confirmation_period_months', '12')->call('save');
        $this->assertSame(6, app(HrSettings::class)->confirmationMonths());
    }

    public function test_transfers_assignments_and_documents_lists_only_show_visible_employees(): void
    {
        $admin = $this->hrUser();
        $knit = $this->makeEmployee($admin, ['first_name' => 'Knitter']);
        $garmentDept = Department::where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        $garment = $this->makeEmployee($admin, ['first_name' => 'Garmenter', 'division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id]);
        foreach ([$knit, $garment] as $emp) {
            app(TransferEmployee::class)->execute($admin, $emp, ['effective_date' => today()->addDays(5)->toDateString(), 'designation_id' => Designation::value('id')]);
            app(CreateTemporaryAssignment::class)->execute($admin, $emp, ['division_id' => $this->division('SHARED')->id, 'starts_at' => now()->addDays(2)->format('Y-m-d H:i')]);
        }
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT', 'SHARED');
        $this->actingAs($knitOnly);
        Livewire::test(Transfers::class)->assertSee('Knitter')->assertDontSee('Garmenter');
        Livewire::test(Assignments::class)->assertSee('Knitter')->assertDontSee('Garmenter');
        $this->actingAs($admin);
        Livewire::test(Transfers::class)->assertSee('Knitter')->assertSee('Garmenter');
    }

    public function test_the_audit_redaction_list_covers_hr_secrets(): void
    {
        $audit = app(AuditLogger::class);
        $redacted = $audit->redact(['account_number' => '1', 'iban' => '2', 'tax_id' => '3', 'etf_reference' => '4', 'membership_number' => '5', 'nic_number' => '6', 'base_rate' => '7', 'amount' => '8', 'name' => 'visible']);
        foreach (['account_number', 'iban', 'tax_id', 'etf_reference', 'membership_number', 'nic_number', 'base_rate', 'amount'] as $key) {
            $this->assertSame('[redacted]', $redacted[$key], $key);
        }
        $this->assertSame('visible', $redacted['name']);
    }
}
