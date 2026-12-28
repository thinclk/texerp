<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Actions\CancelTemporaryAssignment;
use App\Modules\HR\Actions\ChangeEmploymentStatus;
use App\Modules\HR\Actions\ConfirmEmployment;
use App\Modules\HR\Actions\CreateTemporaryAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\TemporaryAssignment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class TemporaryAssignmentTest extends HrTestCase
{
    private function input(array $over = []): array
    {
        return $over + ['division_id' => $this->division('GARMENT')->id, 'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'ends_at' => now()->addDays(8)->format('Y-m-d H:i'), 'reason' => 'Peak orders'];
    }

    public function test_an_assignment_never_changes_the_home_assignment_category_code_or_epf(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $before = $e->only(['division_id', 'department_id', 'section_id', 'employee_code', 'employment_category', 'epf_registered', 'status']);

        $a = app(CreateTemporaryAssignment::class)->execute($admin, $e, $this->input());

        $this->assertSame($before, $e->fresh()->only(array_keys($before)));
        $this->assertSame($this->division('GARMENT')->id, $a->division_id);
        $this->assertSame('active', $a->status);
        $this->assertSame('upcoming', $a->phase());
        $this->assertTrue($e->events()->where('event_type', 'temporary_assignment')->exists());
    }

    public function test_overlapping_assignments_are_refused_but_adjacent_and_cancelled_ones_are_fine(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $first = app(CreateTemporaryAssignment::class)->execute($admin, $e, ['division_id' => $this->division('GARMENT')->id, 'starts_at' => '2027-03-01 08:00', 'ends_at' => '2027-03-10 17:00']);

        foreach ([['2027-03-05 08:00', '2027-03-06 08:00'], ['2027-02-25 08:00', '2027-03-02 08:00'], ['2027-03-09 08:00', null], ['2027-02-01 08:00', '2027-04-01 08:00']] as [$s, $en]) {
            try {
                app(CreateTemporaryAssignment::class)->execute($admin, $e, ['division_id' => $this->division('KNIT')->id, 'starts_at' => $s, 'ends_at' => $en]);
                $this->fail("overlap {$s} accepted");
            } catch (ValidationException $ex) {
                $this->assertArrayHasKey('starts_at', $ex->errors());
            }
        }
        // back to back is allowed
        app(CreateTemporaryAssignment::class)->execute($admin, $e, ['division_id' => $this->division('KNIT')->id, 'starts_at' => '2027-03-10 17:00', 'ends_at' => '2027-03-12 17:00']);
        // a cancelled assignment no longer blocks
        app(CancelTemporaryAssignment::class)->execute($admin, $first);
        app(CreateTemporaryAssignment::class)->execute($admin, $e, ['division_id' => $this->division('KNIT')->id, 'starts_at' => '2027-03-02 08:00', 'ends_at' => '2027-03-04 08:00']);
        $this->assertSame(2, TemporaryAssignment::where('status', 'active')->count());
    }

    public function test_an_assignment_is_independent_of_the_temporary_employment_category(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(ConfirmEmployment::class)->execute($admin, $e, ['effective_date' => '2026-07-15']);
        $a = app(CreateTemporaryAssignment::class)->execute($admin, $e->fresh(), $this->input());
        $this->assertTrue($e->fresh()->isPermanent(), 'a permanent employee can still be temporarily assigned');
        $this->assertNotNull($a->id);
    }

    public function test_validation_scope_and_permission(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        try {
            app(CreateTemporaryAssignment::class)->execute($admin, $e, $this->input(['starts_at' => '2027-03-05 08:00', 'ends_at' => '2027-03-01 08:00']));
            $this->fail('end before start accepted');
        } catch (ValidationException) {
        }
        try {
            app(CreateTemporaryAssignment::class)->execute($this->hrUser('hr.assignments.create'), $e, $this->input());
            $this->fail('allowed without permission');
        } catch (AuthorizationException) {
        }
        // a knit-only user cannot post someone into garment
        $knit = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->expectException(ValidationException::class);
        app(CreateTemporaryAssignment::class)->execute($knit, $e, $this->input());
    }

    public function test_cancel_upcoming_end_current_and_refuse_ended(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $upcoming = app(CreateTemporaryAssignment::class)->execute($admin, $e, $this->input());
        app(CancelTemporaryAssignment::class)->execute($admin, $upcoming);
        $this->assertSame('cancelled', $upcoming->fresh()->phase());

        $current = TemporaryAssignment::create(['employee_id' => $e->id, 'division_id' => $this->division('GARMENT')->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(2), 'status' => 'active']);
        app(CancelTemporaryAssignment::class)->execute($admin, $current);
        $this->assertSame('ended', $current->fresh()->phase());

        $this->expectException(DomainException::class);
        app(CancelTemporaryAssignment::class)->execute($admin, $current->fresh());
    }

    public function test_a_leaver_cannot_be_assigned(): void
    {
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        app(ChangeEmploymentStatus::class)->execute($admin, $e, ['status' => 'terminated']);
        $this->expectException(DomainException::class);
        app(CreateTemporaryAssignment::class)->execute($admin, Employee::find($e->id), $this->input());
    }
}
