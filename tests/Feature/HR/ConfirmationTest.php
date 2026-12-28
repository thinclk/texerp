<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Models\AuditLog;
use App\Modules\HR\Actions\ApplyDueTransfers;
use App\Modules\HR\Actions\ChangeEmploymentStatus;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\ExtendConfirmationPeriod;
use App\Modules\HR\Actions\LinkEmployeeUser;
use App\Modules\HR\Actions\SaveEpfRegistration;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Livewire\Confirmations;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEvent;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class ConfirmationTest extends HrTestCase
{
    public function test_confirmation_never_happens_just_because_the_date_passed(): void
    {
        $e = $this->makeEmployee();
        $this->travelTo(now()->addYears(3));
        app(ApplyDueTransfers::class)->execute();
        $this->artisan('hr:apply-transfers')->assertSuccessful();

        $e->refresh();
        $this->assertTrue($e->isTemporary());
        $this->assertNull($e->confirmation_date);
        $this->assertTrue($e->expected_confirmation_date->isPast());
    }

    public function test_confirming_changes_category_and_code_but_keeps_the_identity_and_everything_attached(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin, ['employee_number' => 'N-5', 'device_ids' => [['device_label' => 'gate', 'identifier' => '0042']]]);
        $user = User::factory()->create();
        app(LinkEmployeeUser::class)->execute($admin, $e, $user->id);
        app(SaveEpfRegistration::class)->execute($admin, $e, ['status' => 'registered', 'membership_number' => '001', 'effective_date' => '2026-02-01']);
        $id = $e->id;
        $before = $e->fresh();

        $confirmed = app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2026-07-15', 'notes' => 'Good progress']);

        $this->assertSame($id, $confirmed->id);
        $this->assertSame(EmploymentCategory::Permanent, $confirmed->employment_category);
        $this->assertSame('HR-EMP-00001', $confirmed->employee_code);
        $this->assertSame('2026-07-15', $confirmed->confirmation_date->toDateString());
        // Preserved:
        $this->assertSame('2026-01-15', $confirmed->date_of_joining->toDateString());
        $this->assertSame('N-5', $confirmed->employee_number);
        $this->assertSame($user->id, $confirmed->user_id);
        $this->assertSame('0042', $confirmed->deviceIds()->first()->identifier);
        $this->assertTrue($confirmed->epf_registered);
        $this->assertSame('001', $confirmed->epf->membership_number);
        $this->assertSame($before->division_id, $confirmed->division_id);
        // Code history keeps the temporary code, ended, and marks the permanent one current.
        $codes = $confirmed->codes()->get();
        $this->assertSame(['HR-EMP-T-00001', 'HR-EMP-00001'], $codes->pluck('code')->all());
        $this->assertFalse($codes[0]->is_current);
        $this->assertSame('2026-07-15', $codes[0]->ended_on->toDateString());
        $this->assertTrue($codes[1]->is_current);
        // Timeline + audit trail.
        $this->assertTrue(EmployeeEvent::where('employee_id', $id)->where('event_type', 'confirmed')->exists());
        $audit = AuditLog::where('event', 'hr.employee.confirmed')->where('entity_id', $id)->firstOrFail();
        $this->assertSame('temporary', $audit->old_values['category']);
        $this->assertSame('permanent', $audit->new_values['category']);
    }

    public function test_an_authorised_existing_permanent_code_can_be_used_but_a_used_one_cannot(): void
    {
        $admin = $this->hrUser();
        $a = $this->makeEmployee($admin);
        $b = $this->makeEmployee($admin, ['first_name' => 'Second']);

        app(ConfirmEmployment::class)->execute($admin, $a, ['effective_date' => '2026-07-15', 'employee_code' => 'HR-EMP-00040']);
        $this->assertSame('HR-EMP-00040', $a->fresh()->employee_code);
        $this->assertSame('HR-EMP-00041', app(NumberingService::class)->peek(app(CompanySettings::class)->requireCurrent(), SeriesKey::PermanentEmployee));

        $this->expectException(ValidationException::class);
        app(ConfirmEmployment::class)->execute($admin, $b, ['effective_date' => '2026-07-15', 'employee_code' => 'HR-EMP-T-00001']); // a's old temporary code
    }

    public function test_confirmation_rules(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);

        try {
            app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => now()->addDay()->toDateString()]);
            $this->fail('future confirmation accepted');
        } catch (ValidationException) {
        }
        try {
            app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2025-12-31']);
            $this->fail('confirmation before joining accepted');
        } catch (ValidationException) {
        }
        app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2026-07-15']);
        $this->expectException(DomainException::class); // already permanent
        app(ConfirmEmployment::class)->execute($admin, $e->fresh(), ['effective_date' => '2026-08-01']);
    }

    public function test_confirming_needs_the_permission_and_scope(): void
    {
        $e = $this->makeEmployee();
        try {
            app(ConfirmEmployment::class)->execute($this->hrUser('hr.confirmations.confirm'), $e, ['effective_date' => '2026-07-15']);
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        $garmentOnly = $this->restrictToDivisions($this->hrUser(), 'GARMENT');
        $this->expectException(AuthorizationException::class);
        app(ConfirmEmployment::class)->execute($garmentOnly, $e, ['effective_date' => '2026-07-15']);
    }

    public function test_a_leaver_cannot_be_confirmed(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'resigned', 'last_working_date' => '2026-03-01']);
        $this->expectException(DomainException::class);
        app(ConfirmEmployment::class)->execute($admin, $e->fresh(), ['effective_date' => '2026-07-15']);
    }

    public function test_extending_requires_a_reason_records_history_and_counts_extensions(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);

        try {
            app(ExtendConfirmationPeriod::class)->execute($admin, $e, ['new_date' => '2026-10-15', 'reason' => '']);
            $this->fail('reason not required');
        } catch (ValidationException) {
        }
        app(ExtendConfirmationPeriod::class)->execute($admin, $e, ['new_date' => '2026-10-15', 'reason' => 'Needs more training']);
        $e->refresh();
        $this->assertSame('2026-10-15', $e->expected_confirmation_date->toDateString());
        $this->assertSame(1, $e->confirmation_extensions);
        $this->assertSame('2026-01-15', $e->date_of_joining->toDateString());

        app(ExtendConfirmationPeriod::class)->execute($admin, $e, ['new_date' => '2026-09-15', 'reason' => 'Performed well']); // brought forward
        $this->assertSame(1, $e->fresh()->confirmation_extensions);
        $this->assertTrue(EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'confirmation_extended')->exists());
        $this->assertTrue(EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'confirmation_date_adjusted')->exists());
    }

    public function test_extending_needs_its_permission_and_only_applies_to_temporary_employees(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        try {
            app(ExtendConfirmationPeriod::class)->execute($this->hrUser('hr.confirmations.extend'), $e, ['new_date' => '2026-10-15', 'reason' => 'x y z']);
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2026-07-15']);
        $this->expectException(DomainException::class);
        app(ExtendConfirmationPeriod::class)->execute($admin, $e->fresh(), ['new_date' => '2026-10-15', 'reason' => 'x y z']);
    }

    public function test_previous_codes_remain_searchable(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2026-07-15']);

        $this->assertSame([$e->id], Employee::query()->search('HR-EMP-T-00001')->pluck('id')->all());
        $this->assertSame([$e->id], Employee::query()->search('HR-EMP-00001')->pluck('id')->all());
        $this->assertSame([$e->id], Employee::query()->search('Perera')->pluck('id')->all());
    }

    public function test_the_confirmations_page_lists_upcoming_overdue_completed_and_extended(): void
    {
        $admin = $this->hrUser();
        $due = $this->makeEmployee($admin, ['first_name' => 'Due', 'date_of_joining' => now()->subMonths(5)->toDateString()]);
        $late = $this->makeEmployee($admin, ['first_name' => 'Late', 'date_of_joining' => now()->subMonths(8)->toDateString()]);
        $done = $this->makeEmployee($admin, ['first_name' => 'Done']);
        app(ConfirmEmployment::class)->execute($admin, $done, ['effective_date' => '2026-07-15']);
        app(ExtendConfirmationPeriod::class)->execute($admin, $due, ['new_date' => now()->addMonths(2)->toDateString(), 'reason' => 'extend it']);

        $page = function (string $view) use ($admin) {
            $this->actingAs($admin);

            return Livewire::test(Confirmations::class)->set('view', $view);
        };
        $page('upcoming')->assertSee('Due Perera')->assertDontSee('Late Perera');
        $page('overdue')->assertSee('Late Perera')->assertDontSee('Due Perera');
        $page('completed')->assertSee('Done Perera');
        $page('extended')->assertSee('Due Perera');
    }

    public function test_confirming_from_the_page_goes_through_the_action(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->actingAs($admin);
        Livewire::test(Confirmations::class)
            ->call('open', 'confirm', $e->id)->set('modalForm.effective_date', '2026-07-15')->call('submit')->assertHasNoErrors();
        $this->assertTrue($e->fresh()->isPermanent());
    }
}
