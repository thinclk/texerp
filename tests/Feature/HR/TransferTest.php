<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Actions\ApplyDueTransfers;
use App\Modules\HR\Actions\CancelTransfer;
use App\Modules\HR\Actions\TransferEmployee;
use App\Modules\HR\Models\EmployeeEvent;
use App\Modules\HR\Models\EmployeeTransfer;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class TransferTest extends HrTestCase
{
    public function test_a_current_dated_transfer_applies_immediately_and_keeps_the_history(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $oldDept = $e->department_id;
        $garmentDept = Department::where('division_id', $this->division('GARMENT')->id)->firstOrFail();

        $t = app(TransferEmployee::class)->execute($admin, $e, [
            'effective_date' => today()->toDateString(), 'division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id,
            'designation_id' => Designation::query()->value('id'), 'reason' => 'Skill match',
        ]);

        $e->refresh();
        $this->assertSame(EmployeeTransfer::APPLIED, $t->status);
        $this->assertSame($this->division('GARMENT')->id, $e->division_id);
        $this->assertSame($garmentDept->id, $e->department_id);
        $this->assertSame($oldDept, $t->from_department_id);
        $this->assertSame($garmentDept->id, $t->to_department_id);
        $this->assertSame($admin->id, $t->created_by);
        $this->assertNotNull($t->applied_at);
        $this->assertSame('HR-EMP-T-00001', $e->employee_code, 'a transfer never changes the code or category');
        $this->assertTrue($e->isTemporary());
        $this->assertTrue(EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'transferred')->exists());
        $this->assertTrue(EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'designation_changed')->exists());
    }

    public function test_a_future_dated_transfer_does_not_change_anything_until_its_date(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $designation = Designation::query()->value('id');
        $t = app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->addDays(10)->toDateString(), 'designation_id' => $designation]);

        $this->assertSame(EmployeeTransfer::PENDING, $t->status);
        $this->assertNull($e->fresh()->designation_id);
        $this->assertSame(0, app(ApplyDueTransfers::class)->execute(), 'nothing is due yet');

        $this->travelTo(today()->addDays(10)->setTime(1, 0));
        $this->assertSame(1, app(ApplyDueTransfers::class)->execute());
        $this->assertSame($designation, $e->fresh()->designation_id);
    }

    public function test_applying_due_transfers_is_idempotent(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->addDay()->toDateString(), 'designation_id' => Designation::query()->value('id')]);
        $this->travelTo(today()->addDays(2));

        $this->assertSame(1, app(ApplyDueTransfers::class)->execute());
        $this->assertSame(0, app(ApplyDueTransfers::class)->execute());
        $this->artisan('hr:apply-transfers')->expectsOutputToContain('Applied 0')->assertSuccessful();
        $this->assertSame(1, EmployeeEvent::where('employee_id', $e->id)->where('event_type', 'transferred')->count());
        $this->assertSame(1, EmployeeTransfer::where('status', 'applied')->count());
    }

    public function test_pending_transfers_apply_in_date_order(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $desigs = Designation::query()->orderBy('id')->limit(2)->pluck('id');
        app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->addDays(5)->toDateString(), 'designation_id' => $desigs[1]]);
        app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->addDays(2)->toDateString(), 'designation_id' => $desigs[0]]);
        $this->travelTo(today()->addDays(10));
        app(ApplyDueTransfers::class)->execute();
        $this->assertSame($desigs[1], $e->fresh()->designation_id, 'the later transfer wins');
    }

    public function test_cancelling_a_pending_transfer_works_but_an_applied_one_is_history(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $pending = app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->addDays(3)->toDateString(), 'designation_id' => Designation::query()->value('id')]);
        app(CancelTransfer::class)->execute($admin, $pending);
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->travelTo(today()->addDays(5));
        $this->assertSame(0, app(ApplyDueTransfers::class)->execute());

        $this->travelBack();
        $applied = app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->toDateString(), 'designation_id' => Designation::query()->value('id')]);
        $this->expectException(DomainException::class);
        app(CancelTransfer::class)->execute($admin, $applied);
    }

    public function test_reporting_manager_changes_are_validated_for_self_reference_and_loops(): void
    {
        $admin = $this->hrUser();
        $boss = $this->makeEmployee($admin, ['first_name' => 'Boss']);
        $mid = $this->makeEmployee($admin, ['first_name' => 'Mid', 'reporting_manager_id' => $boss->id]);
        $low = $this->makeEmployee($admin, ['first_name' => 'Low', 'reporting_manager_id' => $mid->id]);
        $today = today()->toDateString();

        foreach ([[$boss, $boss], [$boss, $low], [$boss, $mid]] as [$employee, $manager]) {
            try {
                app(TransferEmployee::class)->execute($admin, $employee, ['effective_date' => $today, 'reporting_manager_id' => $manager->id]);
                $this->fail("{$employee->display_name} -> {$manager->display_name} accepted");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('reporting_manager_id', $e->errors());
            }
        }
        $this->assertNull($boss->fresh()->reporting_manager_id);
        app(TransferEmployee::class)->execute($admin, $low, ['effective_date' => $today, 'reporting_manager_id' => $boss->id]); // valid
        $this->assertSame($boss->id, $low->fresh()->reporting_manager_id);
    }

    public function test_a_transfer_needs_a_change_valid_references_permission_and_scope(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $today = today()->toDateString();
        try {
            app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => $today]);
            $this->fail('empty transfer accepted');
        } catch (ValidationException) {
        }
        try {
            app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => $today, 'department_id' => Department::where('division_id', $this->division('GARMENT')->id)->value('id')]);
            $this->fail('department of another division accepted');
        } catch (ValidationException) {
        }
        try {
            app(TransferEmployee::class)->execute($this->hrUser('hr.transfers.create'), $e, ['effective_date' => $today, 'designation_id' => Designation::query()->value('id')]);
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        // A knit-only user cannot move someone INTO garment.
        $knit = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->expectException(ValidationException::class);
        $garmentDept = Department::where('division_id', $this->division('GARMENT')->id)->firstOrFail();
        app(TransferEmployee::class)->execute($knit, $e, ['effective_date' => $today, 'division_id' => $this->division('GARMENT')->id, 'department_id' => $garmentDept->id]);
    }

    public function test_a_moved_employee_does_not_keep_a_section_of_the_old_division(): void
    {
        $admin = $this->hrUser();
        $knitSection = OperationalSection::where('division_id', $this->division('KNIT')->id)->first();
        $this->assertNotNull($knitSection, 'the seeded organisation has a knit section');
        $e = $this->makeEmployee($admin, ['section_id' => $knitSection->id, 'location_id' => $knitSection->location_id]);
        app(TransferEmployee::class)->execute($admin, $e, ['effective_date' => today()->toDateString(), 'division_id' => $this->division('SHARED')->id, 'department_id' => $this->department('HR')->id]);
        $this->assertNull($e->fresh()->section_id);
    }
}
