<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Actions\ChangeCorrectionStatus;
use App\Modules\Attendance\Actions\ReopenAttendance;
use App\Modules\Attendance\Actions\ReviewException;
use App\Modules\Attendance\Actions\SaveCorrection;
use App\Modules\Attendance\Actions\VerifyAttendance;
use App\Modules\Attendance\Livewire\Checkins;
use App\Modules\Attendance\Livewire\Corrections;
use App\Modules\Attendance\Livewire\ImportPage;
use App\Modules\Attendance\Livewire\Processing;
use App\Modules\Attendance\Livewire\ProcessingHub;
use App\Modules\Attendance\Livewire\Records;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceDashboard;
use App\Modules\Attendance\Services\AttendanceReports;
use App\Modules\Reporting\Actions\ExportReport;
use App\Modules\Reporting\Livewire\ReportPage;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

class WorkflowTest extends AttendanceTestCase
{
    private const DATE = '2027-03-02';

    private function correction(array $over = []): Correction
    {
        $c = app(SaveCorrection::class)->execute($this->officer, $over + [
            'employee_id' => $this->employee->id, 'date' => self::DATE, 'type' => 'times', 'proposed_out' => '2027-03-02 18:00', 'reason' => 'Forgot to punch out',
        ]);
        app(ChangeCorrectionStatus::class)->submit($this->officer, $c);

        return $c;
    }

    public function test_approval_creates_a_revision_without_touching_raw_punches_and_self_approval_is_refused(): void
    {
        $this->processed(self::DATE, ['08:00' => 'in']);
        $correction = $this->correction();
        $this->assertSame('submitted', $correction->status);
        $this->assertSame('2027-03-02 08:00', $correction->original['first_in']);

        $this->assertRefused(fn () => app(ChangeCorrectionStatus::class)->approve($this->officer, $correction));

        $admin = $this->superAdmin();
        $own = app(SaveCorrection::class)->execute($admin, ['employee_id' => $this->employee->id, 'date' => self::DATE, 'type' => 'times', 'proposed_out' => '2027-03-02 17:00', 'reason' => 'x']);
        app(ChangeCorrectionStatus::class)->submit($admin, $own);
        $this->assertRefused(fn () => app(ChangeCorrectionStatus::class)->approve($admin, $own));
        $this->assertNull($this->record(self::DATE)->last_out);
    }

    public function test_an_approved_correction_is_applied_and_survives_reprocessing(): void
    {
        $this->processed(self::DATE, ['08:00' => 'in']);
        $correction = $this->correction();
        app(ChangeCorrectionStatus::class)->approve($this->attendanceUser(), $correction);

        $r = $this->record(self::DATE);
        $this->assertSame(['present', 600, 2], [$r->classification, $r->worked_minutes, $r->revision]);
        $this->assertSame(['missing_config'], $r->exception_codes); // no thresholds are configured
        $this->assertSame(1, Punch::query()->count());
        $this->assertNull($r->revisions()->reorder('id')->first()->data['last_out']);

        $this->assertSame(1, $this->process(self::DATE)['counts']['unchanged']);
    }

    public function test_rejection_needs_a_reason_and_changes_nothing(): void
    {
        $this->processed(self::DATE, ['08:00' => 'in']);
        $correction = $this->correction();
        $reviewer = $this->attendanceUser();
        $this->assertInvalid('rejection_reason', fn () => app(ChangeCorrectionStatus::class)->reject($reviewer, $correction, ' '));
        app(ChangeCorrectionStatus::class)->reject($reviewer, $correction, 'No evidence');

        $this->assertSame('rejected', $correction->status);
        $this->assertNull($this->record(self::DATE)->last_out);
        $this->assertRefused(fn () => app(ChangeCorrectionStatus::class)->approve($reviewer, $correction));
    }

    public function test_critical_exceptions_block_verification_without_an_override_and_verified_records_are_locked(): void
    {
        $r = $this->processed(self::DATE, ['08:00' => 'in']);
        $verify = app(VerifyAttendance::class);

        $this->assertSame(0, $verify->execute($this->officer, [$r->id])['verified']);
        $this->assertRefused(fn () => $verify->execute($this->attendanceUser('attendance.verification.override'), [$r->id], 'because'), AuthorizationException::class);
        $this->assertSame(1, $verify->execute($this->officer, [$r->id], 'Confirmed with supervisor')['verified']);
        $this->assertTrue($r->refresh()->isVerified());

        $this->punch('2027-03-02 18:00:00', 'out');
        $this->assertSame(1, $this->process(self::DATE)['counts']['locked']);
        $this->assertNull($r->refresh()->last_out);
        $late = $this->correction();
        $this->assertRefused(fn () => app(ChangeCorrectionStatus::class)->approve($this->attendanceUser(), $late));

        $this->assertInvalid('reason', fn () => app(ReopenAttendance::class)->execute($this->officer, $r, ''));
        app(ReopenAttendance::class)->execute($this->officer, $r, 'Missing checkout found');
        $this->process(self::DATE);
        $this->assertSame('18:00', $r->refresh()->last_out->format('H:i'));
        $this->assertEqualsCanonicalizing(['processed', 'verified', 'reopened', 'reprocessed'], $r->revisions()->pluck('event')->all());
    }

    public function test_reviewing_an_exception_keeps_the_decision_until_the_facts_change(): void
    {
        $r = $this->processed(self::DATE, ['08:30' => 'in', '18:00' => 'out']);
        $late = AttendanceException::query()->where('type', 'late_entry')->firstOrFail();
        $review = app(ReviewException::class);

        $this->assertInvalid('note', fn () => $review->execute($this->officer, $late, ['status' => 'dismissed']));
        $review->execute($this->officer, $late, ['status' => 'dismissed', 'note' => 'Bus strike']);
        $this->process(self::DATE);
        $this->assertSame('dismissed', $late->refresh()->status);
        $this->assertNotContains('late_entry', $r->refresh()->exception_codes);
    }

    public function test_scopes_hide_other_divisions_everywhere(): void
    {
        $r = $this->processed(self::DATE, ['08:00' => 'in', '18:00' => 'out']);
        $garment = $this->restrictToDivisions($this->attendanceUser(), 'GARMENT');

        $this->assertSame(0, Record::query()->visibleTo($garment)->count());
        $this->assertSame(0, app(VerifyAttendance::class)->execute($garment, [$r->id])['verified']);
        $this->assertSame(0, $this->process(self::DATE, actor: $garment)['employees']);
        $this->assertSame([], app(AttendanceReports::class)->build($garment, 'daily', ['from' => self::DATE, 'to' => self::DATE])['rows']);
        $this->assertSame(0, app(AttendanceDashboard::class)->figures($garment, self::DATE)['present']);
        $this->assertRefused(fn () => app(SaveCorrection::class)->execute($garment, [
            'employee_id' => $this->employee->id, 'date' => self::DATE, 'type' => 'classification', 'proposed_classification' => 'absent', 'reason' => 'x',
        ]), AuthorizationException::class);

        $packing = $this->attendanceUser();
        $this->actingAs($packing);
        $this->assertSame(1, Record::query()->visibleTo($packing)->count());
        $this->actingAs($garment)->get(route('attendance.records.show', $r))->assertNotFound();
    }

    public function test_export_is_authorised_and_neutralises_formulas(): void
    {
        $this->employee->forceFill(['display_name' => '=HYPERLINK("x")'])->save();
        $this->processed(self::DATE, ['08:00' => 'in', '18:00' => 'out']);
        $filters = ['from' => self::DATE, 'to' => self::DATE];

        $csv = app(ExportReport::class)->execute($this->officer, 'attendance-daily', $filters);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertRefused(fn () => app(ExportReport::class)->execute($this->attendanceUser('attendance.reports.export'), 'attendance-daily', $filters), AuthorizationException::class);
    }

    public function test_dashboard_figures_and_every_report(): void
    {
        $this->processed(self::DATE, ['08:30' => 'in', '18:00' => 'out']);
        $f = app(AttendanceDashboard::class)->figures($this->officer, self::DATE);
        $this->assertSame([1, 1, 1, 1, 0, 1], [$f['expected'], $f['with_checkins'], $f['present'], $f['late'], $f['absent'], $f['unverified']]);

        foreach (array_keys(AttendanceReports::TYPES) as $type) {
            $report = app(AttendanceReports::class)->build($this->officer, $type, ['from' => '2027-03-01', 'to' => '2027-03-05']);
            $this->assertNotEmpty($report['headers'], $type);
        }
        $monthly = app(AttendanceReports::class)->build($this->officer, 'monthly', ['from' => '2027-03-01', 'to' => '2027-03-05'])['rows'][0];
        $this->assertSame('4', $monthly[9]); // four of the five days are not processed
    }

    public function test_pages_render_and_require_their_permissions(): void
    {
        $r = $this->processed(self::DATE, ['08:00' => 'in']);
        $device = $this->device();
        $this->actingAs($this->officer)->withSession($this->freshSession());

        foreach (['attendance.dashboard', 'attendance.records.index', 'attendance.checkins.index', 'attendance.imports.index', 'attendance.processing.index',
            'attendance.settings.index', 'attendance.devices.index',
            'attendance.devices.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('attendance.records.show', $r))->assertOk()->assertSee('Candidate overtime');
        foreach (['exceptions', 'corrections'] as $tab) {
            $this->get(route("attendance.{$tab}.index"))->assertRedirect(route('attendance.processing.index', ['tab' => $tab]));
        }
        foreach (array_keys(ProcessingHub::TABS) as $tab) {
            $this->get(route('attendance.processing.index', ['tab' => $tab]))->assertOk()->assertSee('Verification');
        }
        $this->get(route('attendance.devices.show', $device))->assertOk()->assertSee('Employee identifiers');
        $this->get(route('core.workspaces.show', 'hr-time'))->assertOk()->assertSee('Attendance Dashboard');

        Livewire::test(Records::class)->set('from', self::DATE)->set('selected', [(string) $r->id])->call('verify')->assertHasNoErrors();
        Livewire::test(Corrections::class)->call('openNew')->call('save')->assertHasErrors('form.employee_id');
        Livewire::test(Checkins::class)->call('openNew')->call('save')->assertHasErrors('form.reason');
        Livewire::test(Processing::class)->set('form.from', self::DATE)->set('form.to', self::DATE)->call('preview')->assertHasNoErrors();
        $this->get(route('attendance.reports.index', ['type' => 'matrix']))->assertRedirect(route('reports.attendance-matrix'));
        $this->get(route('reports.attendance-matrix'))->assertOk()->assertSee('P present');
        Livewire::test(ReportPage::class, ['report' => 'attendance-matrix'])->call('export')->assertFileDownloaded();
        // Livewire prunes uploads older than a day by real file time, so the upload runs on the real clock.
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        Livewire::test(ImportPage::class)
            ->set('file', UploadedFile::fake()->createWithContent('p.csv', "User ID,DateTime\n1,2027-03-02 08:00:00\n"))
            ->assertHasNoErrors()
            ->assertSet('options.columns.datetime', '1')->call('runPreview')->assertHasNoErrors()->assertSee('Unmatched')
            ->call('import')->assertHasNoErrors();
        $this->assertSame(2, Punch::query()->count());

        $this->actingAs($this->userWithPermissions('hr.dashboard.view'))->withSession($this->freshSession());
        foreach (['attendance.dashboard', 'attendance.records.index', 'reports.attendance-daily'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->get(route('hr.dashboard'))->assertDontSee('Daily Attendance');
    }
}
