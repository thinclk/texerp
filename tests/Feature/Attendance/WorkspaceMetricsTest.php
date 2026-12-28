<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Services\AttendanceWorkspaceMetrics;

class WorkspaceMetricsTest extends AttendanceTestCase
{
    public function test_charts_separate_scheduled_from_present_and_follow_the_viewers_scope(): void
    {
        $this->day('2027-03-12', ['08:00' => 'in', '18:00' => 'out']);
        $this->process('2027-03-12');
        $metrics = app(AttendanceWorkspaceMetrics::class);
        $point = fn (array $charts, string $title) => collect(collect($charts)->firstWhere('title', $title)['points'])->firstWhere('label', '12 Mar')['values'];

        $mine = $metrics->charts($this->officer);
        $this->assertSame([1, 0, 0], $point($mine, 'Attendance, last 7 days'));
        $this->assertSame([1, 1], $point($mine, 'Scheduled versus present, last 7 days'));

        $elsewhere = $this->restrictToDivisions($this->attendanceUser(), 'GARMENT');
        $theirs = $metrics->charts($elsewhere);
        $this->assertSame([0, 0, 0], $point($theirs, 'Attendance, last 7 days'));
        $this->assertSame([0, 0], $point($theirs, 'Scheduled versus present, last 7 days'));

        $this->assertSame([], $metrics->charts($this->userWithPermissions('attendance.records.view')));
        $this->assertSame([], $metrics->today($this->userWithPermissions('attendance.records.view')));
    }
}
