<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Actions\AssignCalendar;
use App\Modules\HR\Actions\AssignShift;
use App\Modules\HR\Actions\CancelRosterEntry;
use App\Modules\HR\Actions\CopySchedule;
use App\Modules\HR\Actions\EndShiftAssignment;
use App\Modules\HR\Actions\SaveHoliday;
use App\Modules\HR\Actions\SaveShiftType;
use App\Modules\HR\Actions\SaveWorkingCalendar;
use App\Modules\HR\Actions\ScheduleShifts;
use App\Modules\HR\Livewire\Employees\SchedulePanel;
use App\Modules\HR\Livewire\Scheduling\HolidaysPanel;
use App\Modules\HR\Livewire\Scheduling\Roster;
use App\Modules\HR\Livewire\Scheduling\ShiftAssignments;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\RosterEntry;
use App\Modules\HR\Models\ShiftAssignment;
use App\Modules\HR\Services\HrDashboard;
use App\Modules\Organisation\Models\Department;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

class SchedulingTest extends SchedulingTestCase
{
    private function garmentEmployee(): Employee
    {
        $department = Department::query()->where('division_id', $this->division('GARMENT')->id)->firstOrFail();

        return $this->makeEmployee($this->admin, ['first_name' => 'Garmenter', 'division_id' => $this->division('GARMENT')->id, 'department_id' => $department->id]);
    }

    public function test_weekly_offs_holidays_and_exceptions_are_classified(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e);
        $list = $this->holidayList();
        $save = app(SaveHoliday::class);
        $save->execute($this->admin, $list, ['date' => '2027-03-06', 'description' => 'Saturday off', 'type' => 'company']);
        $save->execute($this->admin, $list, ['date' => '2027-03-10', 'description' => 'Test public holiday', 'type' => 'public']);
        $save->execute($this->admin, $list, ['date' => '2027-03-14', 'description' => 'Make-up day', 'type' => 'working_day']);

        $this->assertSame('working', $this->resolve($e, '2027-03-05')->status);
        $this->assertSame('company_holiday', $this->resolve($e, '2027-03-06')->status);
        $this->assertSame('weekly_off', $this->resolve($e, '2027-03-07')->status);
        $this->assertNull($this->resolve($e, '2027-03-07')->startsAt);
        $this->assertSame('public_holiday', $this->resolve($e, '2027-03-10')->status);
        $this->assertSame('working', $this->resolve($e, '2027-03-14')->status); // a working Sunday
    }

    public function test_holiday_work_keeps_the_holiday_classification_and_needs_permission(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e);
        try {
            $this->roster($e, '2027-03-07', 'DAY', $this->hrUser('hr.roster.holiday-work'));
            $this->fail('holiday work scheduled without permission');
        } catch (AuthorizationException) {
            $this->assertSame(0, RosterEntry::count());
        }
        $this->roster($e, '2027-03-07', 'DAY');
        $s = $this->resolve($e, '2027-03-07');
        $this->assertSame(['holiday_work', 'weekly_off', true], [$s->status, $s->holidayType, $s->isScheduled()]);
        $this->assertTrue(RosterEntry::first()->is_holiday_work);
    }

    public function test_resolution_precedence_and_single_day_overrides(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assertSame(['unassigned', 'none'], [$this->resolve($e, '2027-03-02')->status, $this->resolve($e, '2027-03-02')->source]);

        $c = $this->calendar();
        app(SaveWorkingCalendar::class)->execute($this->admin, ['code' => 'STANDARD', 'name' => $c->name, 'default_shift_type_id' => $this->shift('GENERAL')->id], $c);
        $this->assertSame(['calendar_default', 'GENERAL'], [$this->resolve($e, '2027-03-02')->source, $this->resolve($e, '2027-03-02')->shiftCode]);

        $this->assign($e, 'DAY');
        $this->assertSame(['assignment', 'DAY'], [$this->resolve($e, '2027-03-02')->source, $this->resolve($e, '2027-03-02')->shiftCode]);

        $this->roster($e, '2027-03-02', 'NIGHT');
        $s = $this->resolve($e, '2027-03-02');
        $this->assertSame(['override', 'NIGHT', '2027-03-02 20:00', '2027-03-03 08:00'], [$s->source, $s->shiftCode, $s->startsAt->format('Y-m-d H:i'), $s->endsAt->format('Y-m-d H:i')]);
        $this->assertSame('2027-03-02', $s->date);
        $this->assertSame(['19:00', '10:00'], [$s->checkInOpensAt()->format('H:i'), $s->checkOutClosesAt()->format('H:i')]);
        $this->assertSame('DAY', $this->resolve($e, '2027-03-03')->shiftCode); // the default is untouched
        $this->assertSame(1, ShiftAssignment::count());

        $this->roster($e, '2027-03-02', null); // revise to a rest day; the old entry is kept
        $this->assertSame('rest_day', $this->resolve($e, '2027-03-02')->status);
        $this->assertSame(['superseded', 'active'], RosterEntry::orderBy('id')->pluck('status')->all());

        app(CancelRosterEntry::class)->execute($this->admin, RosterEntry::latest('id')->first());
        $this->assertSame('DAY', $this->resolve($e, '2027-03-02')->shiftCode);
    }

    public function test_calendar_precedence_is_employee_then_department_then_division_then_company(): void
    {
        $e = $this->makeEmployee($this->admin);
        $assign = app(AssignCalendar::class);
        $make = fn (string $code) => app(SaveWorkingCalendar::class)->execute($this->admin, ['code' => $code, 'name' => $code, 'day_1' => true]);
        $this->assertSame('company', $this->resolve($e, '2027-03-02')->calendarSource);

        foreach (['division' => $e->division_id, 'department' => $e->department_id, 'employee' => $e->id] as $scope => $id) {
            $calendar = $make(strtoupper($scope));
            $assign->execute($this->admin, ['working_calendar_id' => $calendar->id, 'scope_type' => $scope, 'target_id' => $id, 'effective_from' => '2027-03-01']);
            $s = $this->resolve($e, '2027-03-02');
            $this->assertSame([$scope, strtoupper($scope)], [$s->calendarSource, $s->calendarName]);
        }
        $this->assertInvalid('effective_from', fn () => $assign->execute($this->admin, ['working_calendar_id' => $this->calendar()->id, 'scope_type' => 'division', 'target_id' => $e->division_id, 'effective_from' => '2027-03-01']));
    }

    public function test_overnight_shifts_may_not_collide_with_the_neighbouring_day(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e, 'DAY');
        $early = app(SaveShiftType::class)->execute($this->admin, ['code' => 'EARLY', 'name' => 'Early', 'start_time' => '05:00', 'end_time' => '14:00', 'working_time_rule_id' => $this->shift('DAY')->working_time_rule_id]);
        $this->roster($e, '2027-03-02', 'NIGHT'); // ends 3 March 08:00, the default day shift starts at 08:00: allowed

        $this->assertInvalid('shift_type_id', fn () => $this->roster($e, '2027-03-03', 'EARLY'));
        $this->assertInvalid('shift_type_id', function () use ($e, $early) {
            app(ScheduleShifts::class)->execute($this->admin, [$e->id], ['2027-03-09', '2027-03-10'], ['kind' => 'shift', 'shift_type_id' => $this->shift('NIGHT')->id, 'reason' => 'x']);
            app(ScheduleShifts::class)->execute($this->admin, [$e->id], ['2027-03-11'], ['kind' => 'shift', 'shift_type_id' => $early->id, 'reason' => 'x']);
        });
        $this->assertSame(1, RosterEntry::whereDate('date', '<=', '2027-03-03')->count());
    }

    public function test_past_dates_cannot_be_rostered(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assertInvalid('dates.0', fn () => $this->roster($e, '2027-02-26', 'DAY'));
    }

    public function test_assignments_are_effective_dated_without_overlap(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e, 'GENERAL', ['effective_from' => '2026-02-01']); // first assignment may be backdated
        $this->assertInvalid('effective_from', fn () => $this->assign($e, 'DAY', ['effective_from' => '2027-02-01']));
        $this->assign($e, 'NIGHT', ['effective_from' => '2027-03-15']);

        $this->assertSame('2027-03-14', ShiftAssignment::orderBy('id')->first()->effective_to->toDateString());
        $this->assertSame('GENERAL', $this->resolve($e, '2027-03-12')->shiftCode);
        $this->assertSame('NIGHT', $this->resolve($e, '2027-03-15')->shiftCode);
        $this->assertInvalid('effective_from', fn () => $this->assign($e, 'DAY', ['effective_from' => '2027-03-10'])); // before the planned one

        app(EndShiftAssignment::class)->execute($this->admin, ShiftAssignment::latest('id')->first());
        $this->assertSame('GENERAL', $this->resolve($e, '2027-03-15')->shiftCode);
    }

    public function test_bulk_assignment_is_all_or_nothing_and_needs_the_bulk_permission(): void
    {
        $a = $this->makeEmployee($this->admin);
        $b = $this->makeEmployee($this->admin, ['first_name' => 'Two']);
        $input = ['shift_type_id' => $this->shift('DAY')->id, 'effective_from' => '2027-03-01'];
        try {
            app(AssignShift::class)->execute($this->hrUser('hr.shift-assignments.bulk'), [$a->id, $b->id], $input);
            $this->fail('bulk without permission');
        } catch (AuthorizationException) {
            $this->assertSame(0, ShiftAssignment::count());
        }
        $this->assign($b, 'NIGHT', ['effective_from' => '2027-04-01']);
        $this->assertInvalid('effective_from', fn () => app(AssignShift::class)->execute($this->admin, [$a->id, $b->id], $input));
        $this->assertSame(1, ShiftAssignment::count());
        $this->assertSame(2, app(AssignShift::class)->execute($this->admin, [$a->id, $b->id], ['effective_to' => '2027-03-31'] + $input));
    }

    public function test_access_scopes_stop_a_knit_supervisor_touching_garment_employees(): void
    {
        $knit = $this->makeEmployee($this->admin);
        $garment = $this->garmentEmployee();
        $supervisor = $this->restrictToDivisions($this->hrUser(), 'KNIT');
        $this->assign($knit, 'DAY', [], $supervisor);

        foreach ([
            fn () => $this->assign($garment, 'DAY', [], $supervisor),
            fn () => $this->roster($garment, '2027-03-02', 'DAY', $supervisor),
            fn () => app(AssignShift::class)->execute($supervisor, [$knit->id, $garment->id], ['shift_type_id' => $this->shift('DAY')->id, 'effective_from' => '2027-05-01']),
            fn () => app(AssignCalendar::class)->execute($supervisor, ['working_calendar_id' => $this->calendar()->id, 'scope_type' => 'division', 'target_id' => $garment->division_id, 'effective_from' => '2027-03-01']),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('scope not enforced');
            } catch (AuthorizationException) {
                $this->assertSame(0, ShiftAssignment::where('employee_id', $garment->id)->count() + RosterEntry::count());
            }
        }
        $this->actingAs($supervisor);
        Livewire::test(Roster::class)->assertSee('Nimal')->assertDontSee('Garmenter');
        Livewire::test(ShiftAssignments::class)->assertDontSee('Garmenter');
    }

    public function test_override_and_schedule_permissions_differ(): void
    {
        $e = $this->makeEmployee($this->admin);
        $overrideOnly = $this->userWithPermissions('hr.roster.view', 'hr.roster.override');
        $this->assertSame(1, $this->roster($e, '2027-03-02', 'DAY', $overrideOnly));
        try {
            $this->roster($e, '2027-03-02', 'NIGHT', $overrideOnly); // revising needs roster.cancel
            $this->fail('revised without permission');
        } catch (AuthorizationException) {
            $this->assertSame(1, RosterEntry::count());
        }
        $this->expectException(AuthorizationException::class);
        app(ScheduleShifts::class)->execute($overrideOnly, [$e->id], ['2027-03-03', '2027-03-04'], ['kind' => 'rest', 'reason' => 'x']);
    }

    public function test_copying_a_schedule_never_creates_holiday_work(): void
    {
        $e = $this->makeEmployee($this->admin);
        $this->assign($e);
        $this->roster($e, '2027-03-02', 'NIGHT');
        $this->roster($e, '2027-03-05', 'GENERAL');
        app(SaveHoliday::class)->execute($this->admin, $this->holidayList(), ['date' => '2027-03-12', 'description' => 'Test', 'type' => 'public']);

        $result = app(CopySchedule::class)->execute($this->admin, [$e->id], ['source_from' => '2027-03-01', 'source_to' => '2027-03-07', 'target_from' => '2027-03-08']);
        $this->assertSame(['copied' => 1, 'skipped' => 1], $result);
        $this->assertSame('NIGHT', $this->resolve($e, '2027-03-09')->shiftCode);
        $this->assertSame('public_holiday', $this->resolve($e, '2027-03-12')->status);
    }

    public function test_dashboard_figures_follow_permissions_and_scope(): void
    {
        $knit = $this->makeEmployee($this->admin);
        $this->garmentEmployee();
        $this->assign($knit);
        $figures = fn ($user) => collect(app(HrDashboard::class)->stats($user))->pluck('value', 'label');

        $all = $figures($this->admin);
        $this->assertSame([1, 1, 1], [$all['With a shift assigned'], $all['Without a shift'], $all['Scheduled to work today']]);
        $this->assertSame(0, $figures($this->restrictToDivisions($this->hrUser(), 'KNIT'))['Without a shift']);
        $this->assertArrayNotHasKey('Scheduled to work today', $figures($this->userWithPermissions('hr.employees.view'))->all());
    }

    public function test_the_scheduling_pages_render_and_work(): void
    {
        $e = $this->makeEmployee($this->admin);
        $list = $this->holidayList();
        $this->actingAs($this->admin);
        foreach (['hr.shift-types.index', 'hr.shift-types.create', 'hr.working-time-rules.index', 'hr.working-time-rules.create', 'hr.working-calendars.index', 'hr.working-calendars.create', 'hr.holiday-lists.index', 'hr.holiday-lists.create', 'hr.shift-assignments.index', 'hr.roster.index', 'hr.dashboard'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('hr.shift-types.show', $this->shift('NIGHT')))->assertOk()->assertSee('Duration summary');
        $this->get(route('hr.working-calendars.show', $this->calendar()))->assertOk()->assertSee('Who follows this calendar');
        $this->get(route('hr.holiday-lists.show', $list))->assertOk()->assertSee('Add holiday');

        Livewire::test(ShiftAssignments::class)->call('openNew')->set('picked', [(string) $e->id])
            ->set('form.shift_type_id', (string) $this->shift('DAY')->id)->call('save')->assertHasNoErrors()->assertSee('Day Shift');
        Livewire::test(Roster::class)->assertSee('Nimal')->assertSee('DAY')->call('openCell', $e->id, '2027-03-02')
            ->set('form.shift_type_id', (string) $this->shift('NIGHT')->id)->set('form.reason', 'Cover')->call('saveCell')->assertHasNoErrors()
            ->set('view', 'month')->assertSee('March 2027')->call('step', 1)->assertSee('April 2027')->call('goToday')->assertSee('March 2027')
            ->set('selected', [(string) $e->id])->call('openSchedule')->set('form.kind', 'rest')->set('form.reason', 'Leave day')->call('saveSchedule')->assertHasNoErrors()
            ->set('selected', [(string) $e->id])->call('openCopy')->assertSee('Copy schedule');
        Livewire::test(HolidaysPanel::class, ['recordId' => $list->id])->call('openAdd')->set('form.date', '2027-03-17')->set('form.description', 'Panel holiday')
            ->call('saveEntry')->assertHasNoErrors()->assertSee('Panel holiday')->set('view', 'calendar')->assertSee('March 2027')->assertSee('Panel holiday');
        Livewire::test(SchedulePanel::class, ['employeeId' => $e->id])->assertSee('Day Shift')->assertSee('Next 14 days')->call('openAssign')->assertSee('Assign default shift');
    }

    public function test_the_scheduling_pages_are_closed_without_permission(): void
    {
        $this->actingAs($this->userWithPermissions('hr.employees.view'));
        foreach (['hr.shift-types.index', 'hr.shift-assignments.index', 'hr.roster.index', 'hr.holiday-lists.index'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
    }
}
