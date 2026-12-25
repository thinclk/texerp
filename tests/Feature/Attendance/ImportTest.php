<?php

namespace Tests\Feature\Attendance;

use App\Modules\Attendance\Actions\ImportCheckins;
use App\Modules\Attendance\Actions\RematchPunches;
use App\Modules\Attendance\Actions\SetPunchExclusion;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Models\Punch;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

class ImportTest extends AttendanceTestCase
{
    private Device $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gate = $this->device();
        $this->map($this->gate, '0042');
    }

    private function file(string ...$lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, "\xEF\xBB\xBFDevice ID,Time,State\n".implode("\n", $lines)."\n");

        return $path;
    }

    private function csvOptions(array $over = []): array
    {
        return $over + [
            'columns' => ['identifier' => 0, 'datetime' => 1, 'type' => 2], 'date_format' => 'd/m/Y', 'time_format' => 'H:i',
            'timezone' => 'Asia/Colombo', 'device_id' => $this->gate->id,
        ];
    }

    private function import(string $path, array $options = []): array
    {
        return app(ImportCheckins::class)->execute($this->officer, $path, $this->csvOptions($options), 'punches.csv')
            ->only(['total_rows', 'imported_rows', 'duplicate_rows', 'unmatched_rows', 'invalid_rows', 'status']);
    }

    public function test_preview_writes_nothing_and_import_reports_every_outcome(): void
    {
        $path = $this->file('0042,02/03/2027 07:58,C/In', '42,02/03/2027 07:59,C/In', '0042,31/02/2027 08:00,C/In', '0042,02/03/2027 07:58,C/In', '0042,02/03/2027 18:00,C/Out');

        $preview = app(ImportCheckins::class)->preview($this->officer, $path, $this->csvOptions());
        $this->assertSame(['total' => 5, 'new' => 4, 'duplicate' => 1, 'unmatched' => 1, 'invalid' => 1], $preview['totals']);
        $this->assertSame(0, Punch::query()->count());

        $this->assertSame(['total_rows' => 5, 'imported_rows' => 4, 'duplicate_rows' => 1, 'unmatched_rows' => 1, 'invalid_rows' => 1, 'status' => 'completed'], $this->import($path));
        $first = Punch::query()->orderBy('id')->first();
        $this->assertSame(['0042', 'in', 'C/In', $this->employee->id], [$first->external_identifier, $first->punch_type, $first->original_punch_type, $first->employee_id]);
        $this->assertSame('invalid', Punch::query()->whereNull('occurred_at')->value('status'));
        $this->assertSame(1, AttendanceException::query()->where('type', 'unknown_employee')->count());

        $this->assertSame(0, $this->import($path)['imported_rows']); // the same file again adds nothing
        $this->assertSame(4, Punch::query()->count());
    }

    public function test_time_zone_separate_columns_and_simultaneous_distinct_events(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($path, "id;date;time;state\n0042;2027-03-02;02:30:00;in\n0042;2027-03-02;02:30:00;out\n0099;2027-03-02;02:30:00;in\n");

        $result = $this->import($path, ['columns' => ['identifier' => 0, 'date' => 1, 'time' => 2, 'type' => 3], 'date_format' => 'Y-m-d', 'time_format' => 'H:i:s', 'timezone' => 'UTC']);
        $this->assertSame(3, $result['imported_rows']);
        $this->assertSame('08:00', Punch::query()->first()->occurred_at->format('H:i'));
    }

    public function test_a_large_file_is_imported_in_batches(): void
    {
        $lines = [];
        for ($i = 0; $i < 3000; $i++) {
            $lines[] = sprintf('%04d,02/03/2027 %02d:%02d,C/In', $i, intdiv($i, 60) % 24, $i % 60);
        }
        $this->assertSame(3000, $this->import($this->file(...$lines))['imported_rows']);
    }

    public function test_rematching_and_reasoned_exclusion_preserve_the_raw_event(): void
    {
        $this->import($this->file('7,02/03/2027 08:00,C/In'));
        $punch = Punch::query()->first();
        $this->assertSame('unmatched', $punch->status);

        $other = $this->makeEmployee($this->admin, ['first_name' => 'Sunil']);
        $this->map($this->gate, '7', $other);
        $this->assertSame(1, app(RematchPunches::class)->execute($this->officer));
        $this->assertSame($other->id, $punch->refresh()->employee_id);
        $this->assertSame('resolved', AttendanceException::query()->where('type', 'unknown_employee')->value('status'));

        $this->assertInvalid('reason', fn () => app(SetPunchExclusion::class)->execute($this->officer, $punch, true, ''));
        app(SetPunchExclusion::class)->execute($this->officer, $punch, true, 'Test swipe');
        $this->assertSame('excluded', $punch->refresh()->status);

        $this->expectException(LogicException::class);
        $punch->update(['occurred_at' => '2027-03-02 09:00:00']);
    }

    public function test_one_employee_may_have_different_identifiers_on_different_devices(): void
    {
        $other = $this->device('STORE');
        $this->map($other, 'A-1');
        $this->import($this->file('A-1,02/03/2027 08:00,C/In'), ['device_id' => $other->id]);
        $this->import($this->file('A-1,02/03/2027 09:00,C/In'));

        $this->assertSame(['matched', 'unmatched'], Punch::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_importing_needs_the_permission_and_an_unrestricted_scope(): void
    {
        $restricted = $this->restrictToDivisions($this->attendanceUser(), 'KNIT');
        foreach ([$restricted, $this->attendanceUser('attendance.checkins.import')] as $user) {
            try {
                app(ImportCheckins::class)->preview($user, $this->file(), $this->csvOptions());
                $this->fail('Import should have been refused.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
