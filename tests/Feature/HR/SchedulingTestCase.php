<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Actions\AssignShift;
use App\Modules\HR\Actions\ScheduleShifts;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\HR\Support\ResolvedSchedule;
use Carbon\CarbonImmutable;
use Database\Seeders\SchedulingSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** "Today" is Monday 1 March 2027. Saturday is 6 March, Sunday 7 March. */
abstract class SchedulingTestCase extends HrTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-01 09:00:00');
        CarbonImmutable::setTestNow('2027-03-01 09:00:00');
        (new SchedulingSeeder)->run();
        $this->admin = $this->hrUser();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    protected function shift(string $code): ShiftType
    {
        return ShiftType::query()->where('code', $code)->firstOrFail();
    }

    protected function calendar(): WorkingCalendar
    {
        return WorkingCalendar::query()->where('code', 'STANDARD')->firstOrFail();
    }

    protected function assign(Employee $employee, string $code = 'DAY', array $over = [], ?User $actor = null): void
    {
        app(AssignShift::class)->execute($actor ?? $this->admin, [$employee->id], $over + ['shift_type_id' => $this->shift($code)->id, 'effective_from' => '2027-03-01']);
    }

    protected function roster(Employee $employee, string $date, ?string $code, ?User $actor = null): int
    {
        return app(ScheduleShifts::class)->execute($actor ?? $this->admin, [$employee->id], [$date], [
            'kind' => $code ? 'shift' : 'rest', 'shift_type_id' => $code ? $this->shift($code)->id : null, 'reason' => 'Test',
        ]);
    }

    protected function resolve(Employee $employee, string $date): ResolvedSchedule
    {
        return app(ScheduleResolver::class)->resolve($employee->fresh(), $date);
    }

    protected function holidayList(): HolidayList
    {
        return HolidayList::query()->firstOrCreate(['code' => 'H2027'], [
            'company_id' => $this->calendar()->company_id, 'name' => 'Holidays 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'is_active' => true,
        ]);
    }

    protected function assertInvalid(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors()));
        }
    }
}
