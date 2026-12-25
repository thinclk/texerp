<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Models\AuditLog;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\SaveEpfRegistration;
use App\Modules\HR\Livewire\Employees\Index;
use App\Modules\HR\Livewire\Employees\Show;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EpfHistory;
use App\Modules\HR\Services\HrDashboard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class EpfTest extends HrTestCase
{
    public function test_a_permanent_non_epf_employee_can_become_registered_later_without_other_changes(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin, ['mode' => 'existing', 'employment_category' => 'permanent', 'employee_code' => 'HR-EMP-00005', 'device_ids' => [['identifier' => '77']]]);
        $this->assertFalse($e->epf_registered);
        $joined = $e->date_of_joining->toDateString();
        $history = $e->events()->count();

        app(SaveEpfRegistration::class)->execute($admin, $e, ['status' => 'registered', 'membership_number' => '005', 'effective_date' => '2026-04-01', 'notes' => 'Registered at head office']);
        $e->refresh();

        $this->assertTrue($e->epf_registered);
        $this->assertSame('005', $e->epf->membership_number);
        $this->assertSame('HR-EMP-00005', $e->employee_code, 'the permanent code is untouched');
        $this->assertSame($joined, $e->date_of_joining->toDateString());
        $this->assertSame('77', $e->deviceIds()->first()->identifier);
        $this->assertSame(1, Employee::count(), 'no second employee record');
        $this->assertSame($history + 1, $e->events()->count());
    }

    public function test_a_temporary_employee_can_have_epf_registration_information(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $e, ['status' => 'registered', 'membership_number' => '012']);
        $e->refresh();
        $this->assertTrue($e->isTemporary());
        $this->assertTrue($e->epf_registered);
    }

    public function test_leading_zeros_are_preserved_as_text(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $e, ['status' => 'registered', 'membership_number' => '001']);
        $this->assertSame('001', \DB::table('hr_employee_epf')->where('employee_id', $e->id)->value('membership_number'));
        $this->assertSame('string', \DB::selectOne("select data_type as t from information_schema.columns where table_schema = database() and table_name = 'hr_employee_epf' and column_name = 'membership_number'")->t === 'varchar' ? 'string' : 'other');
    }

    public function test_duplicate_numbers_are_refused_even_after_the_first_holder_was_deregistered(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        $b = $this->makeEmployee($admin, ['first_name' => 'Second']);
        app(SaveEpfRegistration::class)->execute($admin, $a, ['status' => 'registered', 'membership_number' => '031']);

        try {
            app(SaveEpfRegistration::class)->execute($admin, $b, ['status' => 'registered', 'membership_number' => '031']);
            $this->fail('duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('membership_number', $e->errors());
        }

        app(SaveEpfRegistration::class)->execute($admin, $a, ['status' => 'not_registered']);
        $this->assertFalse($a->fresh()->epf_registered);
        $this->expectException(ValidationException::class); // the number is still in the history of $a
        app(SaveEpfRegistration::class)->execute($admin, $b, ['status' => 'registered', 'membership_number' => '031']);
    }

    public function test_the_same_employee_may_re_register_with_their_own_number_and_history_is_kept(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        $svc = app(SaveEpfRegistration::class);
        $svc->execute($admin, $a, ['status' => 'registered', 'membership_number' => '031', 'effective_date' => '2026-02-01']);
        $svc->execute($admin, $a, ['status' => 'not_registered']);
        $svc->execute($admin, $a, ['status' => 'registered', 'membership_number' => '031', 'effective_date' => '2026-06-01']);
        $this->assertSame(3, EpfHistory::where('employee_id', $a->id)->count());
        $this->assertTrue($a->fresh()->epf_registered);
    }

    public function test_a_number_is_required_for_registration_and_format_is_checked(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        foreach ([['status' => 'registered'], ['status' => 'registered', 'membership_number' => 'bad number!']] as $input) {
            try {
                app(SaveEpfRegistration::class)->execute($admin, $a, $input);
                $this->fail('invalid input accepted');
            } catch (ValidationException) {
            }
        }
        $this->assertFalse($a->fresh()->epf_registered);
    }

    public function test_epf_changes_need_the_manage_permission_and_scope(): void
    {
        $a = $this->makeEmployee();
        try {
            app(SaveEpfRegistration::class)->execute($this->hrUser('hr.epf.manage'), $a, ['status' => 'registered', 'membership_number' => '001']);
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        $this->expectException(AuthorizationException::class);
        app(SaveEpfRegistration::class)->execute($this->restrictToDivisions($this->hrUser(), 'GARMENT'), $a, ['status' => 'registered', 'membership_number' => '001']);
    }

    public function test_the_audit_log_and_timeline_never_contain_the_epf_number(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $a, ['status' => 'registered', 'membership_number' => '987654']);
        $audit = AuditLog::where('event', 'hr.epf.changed')->firstOrFail();
        $this->assertStringNotContainsString('987654', json_encode([$audit->old_values, $audit->new_values]));
        $this->assertStringNotContainsString('987654', json_encode($a->events()->get()->toArray()));
    }

    public function test_confirmation_does_not_touch_epf_registration(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $a, ['status' => 'registered', 'membership_number' => '020']);
        app(ConfirmEmployment::class)->execute($admin, $a, ['effective_date' => '2026-07-15']);
        $this->assertSame('020', $a->fresh()->epf->membership_number);
    }

    public function test_without_epf_view_the_number_and_status_are_not_exposed_in_the_ui(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        app(SaveEpfRegistration::class)->execute($admin, $a, ['status' => 'registered', 'membership_number' => '424242']);

        $this->actingAs($this->hrUser('hr.epf.view', 'hr.banking.view'));
        Livewire::test(Show::class, ['employee' => $a->id])->assertDontSee('424242')->assertDontSee('EPF Registered');
        $this->get(route('hr.employees.index'))->assertOk()->assertDontSee('EPF Registered');

        $this->actingAs($admin);
        Livewire::test(Show::class, ['employee' => $a->id])->assertSee('EPF Registered');
    }

    public function test_no_epf_record_means_not_recorded_which_is_different_from_confirmed_not_registered(): void
    {
        $admin = $this->hrUser();
        $unknown = $this->makeEmployee($admin, ['first_name' => 'Unknown']);
        $confirmed = $this->makeEmployee($admin, ['first_name' => 'Confirmedno', 'mode' => 'existing', 'employment_category' => 'permanent', 'epf_status' => 'not_registered']);
        $blank = $this->makeEmployee($admin, ['first_name' => 'Blankstatus', 'epf_status' => '']);

        $this->assertSame('not_recorded', $unknown->fresh()->epfState());
        $this->assertSame('not_recorded', $blank->fresh()->epfState());
        $this->assertSame('not_registered', $confirmed->fresh()->epfState());
        $this->assertNull($unknown->fresh()->epf);

        $this->actingAs($admin);
        Livewire::test(Index::class)->assertSee('EPF not recorded')->assertSee('Not Registered');
        Livewire::test(Index::class)->set('filters', [['field' => 'epf', 'op' => 'is', 'value' => 'not_registered']])
            ->assertSee('Confirmedno')->assertDontSee('Unknown Perera');
        $stats = collect(app(HrDashboard::class)->stats($admin))->pluck('value', 'label');
        $this->assertSame(1, $stats['Non-registered employees']);
        $this->assertSame(2, $stats['EPF status not recorded']);
    }
}
