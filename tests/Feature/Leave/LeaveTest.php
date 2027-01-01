<?php

namespace Tests\Feature\Leave;

use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Support\PermissionCatalog;
use App\Modules\Leave\Actions\ChangeLeaveStatus;
use App\Modules\Leave\Actions\ManageLeaveBalances;
use App\Modules\Leave\Actions\SaveLeaveRequest;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Livewire\Balances;
use App\Modules\Leave\Livewire\Configuration;
use App\Modules\Leave\Livewire\Management;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveBalances;
use Database\Seeders\LeaveSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\Feature\Attendance\AttendanceTestCase;

/** "Today" is Monday 15 March 2027; the employee works the DAY shift. Entitlements here are synthetic. */
class LeaveTest extends AttendanceTestCase
{
    private LeaveType $annual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LeaveSeeder::class);
        $this->officer = $this->leaveUser();
        $this->annual = $this->type_('ANNUAL', ['pay_type' => 'paid', 'annual_entitlement' => 14]);
    }

    private function leaveUser(string ...$without)
    {
        return $this->userWithPermissions(...array_values(array_diff(
            [...PermissionCatalog::forModule('attendance'), ...PermissionCatalog::forModule('hr'), ...PermissionCatalog::forModule('leave')], $without)));
    }

    private function type_(string $code, array $policy): LeaveType
    {
        $type = LeaveType::query()->where('code', $code)->firstOrFail();

        return app(SaveLeaveType::class)->execute($this->officer, $policy + $type->only(['code', 'name', ...LeaveType::POLICY]), $type);
    }

    private function allocate(float $days): void
    {
        app(ManageLeaveBalances::class)->record($this->officer, ['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'leave_year' => 2027, 'entry_type' => 'allocation', 'days' => $days]);
    }

    private function draft(string $from, ?string $to = null, array $over = []): LeaveRequest
    {
        return app(SaveLeaveRequest::class)->execute($this->officer, $over + ['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'from_date' => $from, 'to_date' => $to, 'reason' => 'Family']);
    }

    private function approver()
    {
        return $this->leaveUser();
    }

    private function approved(string $from, ?string $to = null, array $over = []): LeaveRequest
    {
        $change = app(ChangeLeaveStatus::class);
        $request = $change->submit($this->officer, $this->draft($from, $to, $over));

        return $change->approve($this->approver(), $request);
    }

    private function balance(): float
    {
        return app(LeaveBalances::class)->balance($this->employee->id, $this->annual->id, 2027);
    }

    public function test_approval_consumes_once_updates_attendance_and_cancellation_restores(): void
    {
        $this->allocate(5);
        // Friday to Monday: the weekly off days are not counted.
        $request = $this->approved('2027-03-05', '2027-03-08');
        $expected = $request->leaveDays()->count();

        $this->assertSame((float) $expected, $request->days);
        $this->assertLessThan(4, $expected);
        $this->assertSame(5.0 - $expected, $this->balance());
        $this->assertSame('paid_leave', $this->record('2027-03-05')->classification);
        $this->assertRefused(fn () => app(ChangeLeaveStatus::class)->approve($this->approver(), $request), DomainException::class);
        $this->assertSame(1, LeaveTransaction::query()->where('entry_type', 'consumption')->count());

        app(ChangeLeaveStatus::class)->cancel($this->approver(), $request, 'Came to work');
        $this->assertSame(5.0, $this->balance());
        // Not "absent": nothing has confirmed that the check-in data for that day is complete.
        $this->assertSame('pending', $this->record('2027-03-05')->classification);
        $this->assertSame(0, $request->leaveDays()->count());
    }

    public function test_balance_overlap_half_day_and_self_approval_rules(): void
    {
        $change = app(ChangeLeaveStatus::class);
        $this->assertInvalid('leave_type_id', fn () => $change->submit($this->officer, $this->draft('2027-03-18')));

        $this->allocate(1);
        $first = $change->submit($this->officer, $this->draft('2027-03-18', null, ['half' => 'first']));
        $second = $change->submit($this->officer, $this->draft('2027-03-18', null, ['half' => 'second']));
        $this->assertInvalid('from_date', fn () => $change->submit($this->officer, $this->draft('2027-03-18')));
        // Pending requests are reserved, so nothing is left for a third day.
        $this->assertInvalid('leave_type_id', fn () => $change->submit($this->officer, $this->draft('2027-03-19')));
        $this->assertRefused(fn () => $change->approve($this->officer, $first), AuthorizationException::class);
        $this->assertInvalid('review_note', fn () => $change->reject($this->approver(), $second, ' '));
        $change->reject($this->approver(), $second, 'Busy');
        $this->assertSame('approved', $change->approve($this->approver(), $first)->status);
        $this->assertSame(0.5, $this->balance());
    }

    public function test_undecided_pay_treatment_and_verified_attendance_block_approval(): void
    {
        $change = app(ChangeLeaveStatus::class);
        $casual = LeaveType::query()->where('code', 'CASUAL')->firstOrFail();
        $this->type_('CASUAL', ['requires_balance' => false]);
        $request = $change->submit($this->officer, $this->draft('2027-03-18', null, ['leave_type_id' => $casual->id]));
        $this->assertRefused(fn () => $change->approve($this->approver(), $request), DomainException::class);

        $this->allocate(5);
        $this->day('2027-03-02', ['08:00' => 'in', '18:00' => 'out']);
        $this->process('2027-03-02');
        app(VerifyAttendance::class)->execute($this->officer, [$this->record('2027-03-02')->id]);
        $this->assertRefused(fn () => $change->submit($this->officer, $this->draft('2027-03-02')), DomainException::class);
    }

    public function test_entitlement_grant_and_year_close_happen_once(): void
    {
        $manage = app(ManageLeaveBalances::class);
        $this->assertSame(1, $manage->grant($this->officer, $this->annual->id, 2027));
        $this->assertSame(0, $manage->grant($this->officer, $this->annual->id, 2027));
        $this->assertSame(14.0, $this->balance());

        $this->type_('ANNUAL', ['carry_forward_max' => 5, 'carry_forward_expiry_months' => 3]);
        $this->travelToDate('2028-01-02 09:00:00');
        $this->assertSame(1, $manage->closeYear($this->officer, $this->annual->id, 2027));
        $this->assertSame(0, $manage->closeYear($this->officer, $this->annual->id, 2027));
        $this->assertSame(0.0, $this->balance());
        $this->assertSame(5.0, app(LeaveBalances::class)->balance($this->employee->id, $this->annual->id, 2028));
        $this->travelToDate('2028-04-02 09:00:00');
        $this->assertSame(1, $manage->expireCarried($this->officer, $this->annual->id, 2028));
        $this->assertSame(0.0, app(LeaveBalances::class)->balance($this->employee->id, $this->annual->id, 2028));
    }

    public function test_self_service_and_scope(): void
    {
        $this->allocate(5);
        $self = $this->userWithPermissions('leave.self.use');
        $this->employee->forceFill(['user_id' => $self->id])->save();
        $mine = app(SaveLeaveRequest::class)->execute($self, ['employee_id' => $this->employee->id, 'leave_type_id' => $this->annual->id, 'from_date' => '2027-03-18', 'reason' => 'x']);
        app(ChangeLeaveStatus::class)->submit($self, $mine);
        $this->assertSame([$mine->id], LeaveRequest::query()->visibleTo($self)->pluck('id')->all());
        $this->assertRefused(fn () => app(ChangeLeaveStatus::class)->approve($self, $mine), AuthorizationException::class);

        $other = $this->makeEmployee($this->admin);
        $this->assertRefused(fn () => app(SaveLeaveRequest::class)->execute($self, ['employee_id' => $other->id, 'leave_type_id' => $this->annual->id, 'from_date' => '2027-03-18', 'reason' => 'x']), AuthorizationException::class);

        $garment = $this->restrictToDivisions($this->leaveUser(), 'GARMENT');
        $this->assertSame(0, LeaveRequest::query()->visibleTo($garment)->count());
        $this->assertRefused(fn () => app(ChangeLeaveStatus::class)->approve($garment, $mine), AuthorizationException::class);
    }

    public function test_pages_render_and_require_their_permissions(): void
    {
        $this->allocate(5);
        $request = app(ChangeLeaveStatus::class)->submit($this->officer, $this->draft('2027-03-18'));
        $this->actingAs($this->officer)->withSession($this->freshSession());

        foreach (['leave.requests.index', 'leave.balances.index', 'leave.configuration', 'leave.leave-types.index', 'leave.leave-types.create', 'reports.leave-balance', 'reports.leave-history'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('core.workspaces.show', 'hr-leave'))->assertOk()->assertSee('Leave Management')->assertSee('Pending leave approvals');
        Livewire::test(Management::class)->call('view', $request->id)->assertSee('Balance now')->call('closeModal')->set('tab', 'history')->assertDontSee($this->employee->display_name)
            ->call('openNew')->call('save')->assertHasErrors('form.reason');
        Livewire::test(Balances::class)->assertSee($this->employee->display_name)->call('showHistory', $this->employee->id)->assertSee('Allocation')
            ->set('tab', 'calendar')->assertSee($this->employee->display_name);
        Livewire::test(Configuration::class)->set('yearStart', '13-40')->call('save')->assertHasErrors('yearStart');

        $this->actingAs($this->userWithPermissions('hr.dashboard.view'))->withSession($this->freshSession());
        foreach (['leave.requests.index', 'leave.balances.index', 'leave.configuration'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('hr.dashboard'))->assertDontSee('Leave Management');
    }
}
