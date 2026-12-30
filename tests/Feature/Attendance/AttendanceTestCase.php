<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use App\Modules\Attendance\Actions\CreateManualPunch;
use App\Modules\Attendance\Actions\ProcessAttendance;
use App\Modules\Attendance\Actions\SaveDevice;
use App\Modules\Attendance\Actions\SaveDeviceMapping;
use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\ShiftVersions;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Tests\Feature\HR\SchedulingTestCase;

/**
 * Shifts are assigned from Monday 1 March 2027; "now" is then Monday 15 March 2027 09:00.
 * The DAY and NIGHT rules get a punch method (the seeded configuration deliberately has none).
 */
abstract class AttendanceTestCase extends SchedulingTestCase
{
    protected User $officer;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->officer = $this->attendanceUser();
        $this->configure('DAY');
        $this->configure('NIGHT');
        $this->employee = $this->makeEmployee($this->admin);
        $this->assign($this->employee);
        $this->travelToDate('2027-03-15 09:00:00');
    }

    protected function assertRefused(callable $callback, string $class = DomainException::class): void
    {
        try {
            $callback();
            $this->fail("Expected {$class}.");
        } catch (DomainException|AuthorizationException $e) {
            $this->assertInstanceOf($class, $e);
        }
    }

    protected function travelToDate(string $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    protected function attendanceUser(string ...$without): User
    {
        return $this->userWithPermissions(...array_values(array_diff(
            [...PermissionCatalog::forModule('attendance'), ...PermissionCatalog::forModule('hr')], $without)));
    }

    /** Configures a rule as it stood from the start (i.e. recorded before any day used the shift). */
    protected function configure(string $code, array $rule = []): void
    {
        $now = CarbonImmutable::now()->toDateTimeString();
        $this->travelToDate('2027-03-01 09:00:00');
        $shift = $this->shift($code);
        $shift->rule->update($rule + ['punch_method' => 'explicit_in_out', 'hours_method' => 'first_in_last_out']);
        app(ShiftVersions::class)->record($shift);
        $this->travelToDate($now);
    }

    protected function punch(string $at, string $type, ?Employee $employee = null): Punch
    {
        return app(CreateManualPunch::class)->execute($this->officer, [
            'employee_id' => ($employee ?? $this->employee)->id, 'occurred_at' => $at, 'punch_type' => $type, 'reason' => 'Test',
        ]);
    }

    /** @param  array<string, string>  $punches  time => type */
    protected function day(string $date, array $punches, ?Employee $employee = null): void
    {
        foreach ($punches as $time => $type) {
            $this->punch("{$date} {$time}", $type, $employee);
        }
    }

    protected function process(string $from, ?string $to = null, ?User $actor = null, bool $simulate = false): array
    {
        return app(ProcessAttendance::class)->execute($actor ?? $this->officer, ['from' => $from, 'to' => $to ?? $from], $simulate);
    }

    protected function record(string $date, ?Employee $employee = null): ?Record
    {
        return Record::query()->where('employee_id', ($employee ?? $this->employee)->id)->whereDate('date', $date)->first();
    }

    protected function processed(string $date, array $punches): Record
    {
        $this->day($date, $punches);
        $this->process($date);

        return $this->record($date);
    }

    protected function device(string $code = 'GATE'): Device
    {
        return app(SaveDevice::class)->execute($this->officer, ['code' => $code, 'name' => "{$code} terminal", 'connection_type' => 'csv', 'timezone' => 'Asia/Colombo']);
    }

    protected function map(Device $device, string $identifier, ?Employee $employee = null): void
    {
        app(SaveDeviceMapping::class)->execute($this->officer, $device, ['employee_id' => ($employee ?? $this->employee)->id, 'identifier' => $identifier]);
    }
}
