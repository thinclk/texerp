<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Actions\SaveHrSettings;
use App\Modules\HR\Actions\UpdateEmployee;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEvent;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class EmployeeCreationTest extends HrTestCase
{
    public function test_a_new_hire_defaults_to_temporary_with_a_temporary_code_and_an_expected_confirmation_date(): void
    {
        $admin = $this->hrUser();
        $users = User::count();
        $e = $this->makeEmployee($admin);

        $this->assertSame(EmploymentCategory::Temporary, $e->employment_category);
        $this->assertSame('HR-EMP-T-00001', $e->employee_code);
        $this->assertSame('2026-07-15', $e->expected_confirmation_date->toDateString()); // joining + 6 calendar months
        $this->assertSame('2026-01-15', $e->date_of_joining->toDateString());
        $this->assertSame('Nimal Perera', $e->display_name);
        $this->assertSame($users, User::count(), 'creating an employee must not create a user account');
        $this->assertNull($e->user_id);
        $this->assertTrue($e->codes()->where('is_current', true)->where('code', 'HR-EMP-T-00001')->exists());
        $this->assertTrue(EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'joined')->exists());
    }

    public function test_a_new_hire_cannot_be_forced_into_permanent(): void
    {
        $e = $this->makeEmployee(null, ['employment_category' => 'permanent', 'mode' => 'new_hire']);
        $this->assertSame(EmploymentCategory::Temporary, $e->employment_category);
    }

    public function test_confirmation_period_comes_from_hr_settings(): void
    {
        app(SaveHrSettings::class)->execute($this->hrUser(), ['hr_confirmation_period_months' => 3, 'hr_confirmation_reminder_days' => 14]);
        $e = $this->makeEmployee();
        $this->assertSame('2026-04-15', $e->expected_confirmation_date->toDateString());
    }

    public function test_month_end_joining_does_not_overflow(): void
    {
        $e = $this->makeEmployee(null, ['date_of_joining' => '2026-08-31']);
        $this->assertSame('2027-02-28', $e->expected_confirmation_date->toDateString());
    }

    public function test_the_expected_date_can_be_adjusted_with_a_reason_by_an_authorised_user(): void
    {
        $e = $this->makeEmployee(null, ['expected_confirmation_date' => '2026-09-01', 'expected_confirmation_reason' => 'Agreed in contract']);
        $this->assertSame('2026-09-01', $e->expected_confirmation_date->toDateString());

        $this->expectException(ValidationException::class);
        $this->makeEmployee(null, ['expected_confirmation_date' => '2026-09-01']); // no reason
    }

    public function test_adjusting_the_expected_date_needs_the_extend_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->makeEmployee($this->hrUser('hr.confirmations.extend'), ['expected_confirmation_date' => '2026-09-01', 'expected_confirmation_reason' => 'x']);
    }

    public function test_an_existing_permanent_employee_can_be_entered_with_their_codes_and_dates_and_no_artificial_history(): void
    {
        $e = $this->makeEmployee(null, [
            'mode' => 'existing', 'employment_category' => 'permanent', 'employee_code' => 'HR-EMP-00031', 'employee_number' => 'N-77',
            'date_of_joining' => '2019-03-01', 'confirmation_date' => '2019-09-01',
            'epf_status' => 'registered', 'epf_membership_number' => '031', 'epf_effective_date' => '2019-09-01',
        ]);

        $this->assertSame(EmploymentCategory::Permanent, $e->employment_category);
        $this->assertSame('HR-EMP-00031', $e->employee_code);
        $this->assertSame('2019-09-01', $e->confirmation_date->toDateString());
        $this->assertNull($e->expected_confirmation_date);
        $this->assertTrue($e->epf_registered);
        $this->assertSame('031', $e->epf->membership_number);
        // Entering someone who already existed records no "joined" / "confirmed" events (only the EPF record's own entry).
        $this->assertSame(0, EmployeeEvent::where('employee_id', $e->id)->whereIn('event_type', ['joined', 'confirmed', 'code_assigned'])->count());
        // ... and the series counters moved past the entered numbers.
        $next = $this->makeEmployee(null, ['mode' => 'existing', 'employment_category' => 'permanent', 'first_name' => 'Sunil', 'epf_status' => 'registered', 'epf_membership_number' => '032']);
        $this->assertSame('HR-EMP-00032', $next->employee_code);
    }

    public function test_an_existing_employee_can_be_entered_as_temporary_and_a_non_epf_permanent_one_too(): void
    {
        $t = $this->makeEmployee(null, ['mode' => 'existing', 'employment_category' => 'temporary', 'employee_code' => 'HR-EMP-T-00099', 'date_of_joining' => '2025-11-01']);
        $this->assertTrue($t->isTemporary());
        $this->assertSame('2026-05-01', $t->expected_confirmation_date->toDateString());

        $p = $this->makeEmployee(null, ['mode' => 'existing', 'employment_category' => 'permanent', 'first_name' => 'Kamal']);
        $this->assertFalse($p->epf_registered);
        $this->assertNull($p->epf);
    }

    public function test_existing_entry_and_manual_codes_need_their_own_permissions(): void
    {
        try {
            $this->makeEmployee($this->hrUser('hr.employees.enter-existing'), ['mode' => 'existing', 'employment_category' => 'permanent']);
            $this->fail('existing entry should be refused');
        } catch (AuthorizationException) {
            $this->assertSame(0, Employee::count());
        }
        $this->expectException(AuthorizationException::class);
        $this->makeEmployee($this->hrUser('hr.employees.assign-code'), ['employee_code' => 'X-1']);
    }

    public function test_a_code_in_use_or_ever_used_cannot_be_entered(): void
    {
        $a = $this->makeEmployee();
        try {
            $this->makeEmployee(null, ['first_name' => 'B', 'employee_code' => $a->employee_code]);
            $this->fail('duplicate code accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('employee_code', $e->errors());
        }
        $this->assertSame(1, Employee::count());
    }

    public function test_duplicate_employee_numbers_and_nic_numbers_are_refused(): void
    {
        $this->makeEmployee(null, ['employee_number' => 'EN-1', 'nic_number' => '199012345678']);
        $this->expectException(ValidationException::class);
        $this->makeEmployee(null, ['first_name' => 'Other', 'nic_number' => '199012345678']);
    }

    public function test_optional_information_may_be_left_out(): void
    {
        $e = $this->makeEmployee();
        $this->assertNull($e->date_of_birth);
        $this->assertNull($e->designation_id);
        $this->assertNull($e->reporting_manager_id);
        $this->assertNull($e->employee_number);
    }

    public function test_personal_information_needs_its_own_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->makeEmployee($this->hrUser('hr.personal.update'), ['nic_number' => '199012345678']);
    }

    public function test_organisation_relationships_are_validated(): void
    {
        $garmentSection = OperationalSection::query()->where('division_id', $this->division('GARMENT')->id)->first();
        if ($garmentSection) {
            try {
                $this->makeEmployee(null, ['section_id' => $garmentSection->id]); // knit employee, garment section
                $this->fail('section of another division accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('section_id', $e->errors());
            }
        }
        $garmentDept = Department::query()->where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        try {
            $this->makeEmployee(null, ['department_id' => $garmentDept->id]);
            $this->fail('department of another division accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('department_id', $e->errors());
        }
        // Shared (division-less) departments are fine for any division.
        $this->assertNotNull($this->makeEmployee(null, ['department_id' => $this->department('HR')->id])->id);
    }

    public function test_inactive_master_values_cannot_be_chosen_for_new_records(): void
    {
        $type = $this->type('INTERN');
        $type->update(['is_active' => false]);
        $this->expectException(ValidationException::class);
        $this->makeEmployee(null, ['employment_type_id' => $type->id]);
    }

    public function test_a_restricted_user_cannot_create_outside_their_division_scope(): void
    {
        $knitOnly = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->assertNotNull($this->makeEmployee($knitOnly)->id);

        $garmentDept = Department::query()->where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        $this->expectException(ValidationException::class);
        $this->makeEmployee($knitOnly, ['division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id]);
    }

    public function test_updating_changes_general_fields_and_protects_the_rest(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(UpdateEmployee::class)->execute($admin, $e, [
            'first_name' => 'Nimali', 'middle_name' => 'K', 'last_name' => 'Perera', 'employment_type_id' => $this->type('CONTRACT')->id, 'mobile' => '0771234567',
            'division_id' => $this->division('GARMENT')->id, 'employee_code' => 'HACK-1', 'employment_category' => 'permanent', // must be ignored
        ]);
        $e->refresh();

        $this->assertSame('Nimali K Perera', $e->display_name);
        $this->assertSame('0771234567', $e->mobile);
        $this->assertSame($this->division('KNIT')->id, $e->division_id, 'assignment changes only through a transfer');
        $this->assertSame('HR-EMP-T-00001', $e->employee_code);
        $this->assertTrue($e->isTemporary());
    }

    public function test_updating_without_personal_permission_ignores_personal_fields(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin, ['mobile' => '0771234567']);
        $limited = $this->hrUser('hr.personal.update');
        app(UpdateEmployee::class)->execute($limited, $e, ['first_name' => 'Nimal', 'mobile' => '0000000000']);
        $this->assertSame('0771234567', $e->fresh()->mobile);
    }

    public function test_emergency_contacts_and_device_ids_are_stored_and_device_ids_are_independent_of_codes(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin, [
            'emergency_contacts' => [['name' => 'Sita', 'relationship' => 'Spouse', 'phone' => '0712345678'], ['name' => 'Ravi', 'phone' => '0722345678']],
            'device_ids' => [['device_label' => 'gate', 'identifier' => '0042']],
        ]);
        $this->assertCount(2, $e->emergencyContacts);
        $this->assertSame('0042', $e->deviceIds->first()->identifier);

        $other = $this->makeEmployee($admin, ['first_name' => 'Other']);
        $this->expectException(ValidationException::class);
        app(UpdateEmployee::class)->execute($admin, $other, ['device_ids' => [['device_label' => 'gate', 'identifier' => '0042']]]);
    }

    public function test_the_employee_id_stays_the_same_when_the_row_is_updated(): void
    {
        $e = $this->makeEmployee();
        $id = $e->id;
        $e->forceFill(['first_name' => 'Changed'])->save();
        $this->assertSame($id, Employee::query()->where('employee_code', $e->employee_code)->value('id'));
    }
}
