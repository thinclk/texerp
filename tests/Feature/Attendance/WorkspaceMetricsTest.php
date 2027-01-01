<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Services\AttendanceWorkspaceMetrics;

class WorkspaceMetricsTest extends AttendanceTestCase
{
    public function test_an_open_day_counts_check_ins_as_present_and_never_as_absence(): void
    {
        $metrics = app(AttendanceWorkspaceMetrics::class);
        $cards = fn ($user) => collect($metrics->today($user))->pluck('value', 'label')->all();
        $this->travelToDate('2027-03-12 09:00:00');

        $before = $cards($this->officer);
        $this->assertSame([0, 0, '—'], [$before['Present'], $before['Absent'], $before['Attendance rate']]);
        $this->assertSame(1, $this->donut($metrics, $this->officer)['Not yet known']);

        $this->day('2027-03-12', ['08:00' => 'in']);
        $this->travelToDate('2027-03-12 09:00:00');
        $this->assertSame(1, $cards($this->officer)['Present']);
        $this->assertSame(['Present' => 1, 'On leave' => 0, 'Absent' => 0, 'Not yet known' => 0], $this->donut($metrics, $this->officer));
    }

    public function test_cards_charts_and_attention_follow_the_viewers_scope_and_permissions(): void
    {
        $this->day('2027-03-12', ['08:00' => 'in', '18:00' => 'out']);
        $this->process('2027-03-12');
        $this->travelToDate('2027-03-13 09:00:00');
        $metrics = app(AttendanceWorkspaceMetrics::class);
        $trend = fn ($user) => collect(collect($metrics->charts($user))->firstWhere('type', 'line')['points'])->firstWhere('label', '12 Mar')['values'];
        $waiting = fn ($user) => collect(collect($metrics->charts($user))->firstWhere('title', 'Requires attention')['items'])->pluck('value', 'label');

        $this->assertSame([1, 0, 0], $trend($this->officer));
        $this->assertSame(1, $waiting($this->officer)['Pending verification']);

        $elsewhere = $this->restrictToDivisions($this->attendanceUser(), 'GARMENT');
        $this->assertSame([0, 0, 0], $trend($elsewhere));
        $this->assertSame(0, $waiting($elsewhere)['Pending verification']);

        $recordsOnly = $this->userWithPermissions('attendance.records.view');
        $this->assertSame([], $metrics->today($recordsOnly));
        $this->assertSame(['Pending verification'], $waiting($recordsOnly)->keys()->all());
    }

    /** @return array<string, int> */
    private function donut(AttendanceWorkspaceMetrics $metrics, $user): array
    {
        return collect(collect($metrics->charts($user))->firstWhere('title', 'Attendance status today')['items'])->pluck('value', 'label')->all();
    }
}
