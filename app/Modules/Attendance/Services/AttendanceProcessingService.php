<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Events\AttendanceRecordRevised;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Punch;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Models\RecordRevision;
use App\Modules\Attendance\Support\LeaveSource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Models\TemporaryAssignment;
use App\Modules\HR\Services\AssignmentHistory;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\HR\Support\ResolvedSchedule;
use App\Support\PeriodLocks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Builds daily records from raw check-ins and the planned schedule (read only through ScheduleResolver).
 * Deterministic and idempotent; verified records are never touched. It does not authorise: Actions do, and
 * pass only employees the actor may process.
 */
class AttendanceProcessingService
{
    private const PADDING_DAYS = 2;

    public function __construct(
        private readonly ScheduleResolver $resolver,
        private readonly AttendanceCalculator $calculator,
        private readonly AttendanceSettings $settings,
        private readonly AssignmentHistory $history,
        private readonly LeaveSource $leave,
    ) {}

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array{counts: array<string, int>, errors: list<string>, rows: list<array<string, mixed>>}
     */
    public function process(Collection $employees, string $from, string $to, ?int $userId, bool $simulate = false): array
    {
        $result = ['counts' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'exceptions' => 0, 'skipped' => 0, 'locked' => 0, 'errors' => 0], 'errors' => [], 'rows' => []];
        $now = CarbonImmutable::now();
        $first = CarbonImmutable::parse($from)->startOfDay();
        $last = CarbonImmutable::parse($to)->startOfDay();
        $padFrom = $first->subDays(self::PADDING_DAYS);
        $padTo = $last->addDays(self::PADDING_DAYS);
        $completeThrough = $this->settings->dataCompleteThrough();
        $duplicateSeconds = $this->settings->duplicateSeconds();
        $liveRules = ShiftType::query()->with('rule')->get()->keyBy('id');

        foreach ($employees->chunk(50) as $chunk) {
            $ids = $chunk->pluck('id')->all();
            $schedules = $this->resolver->resolveRange($chunk, $padFrom->toDateString(), $padTo->toDateString());
            $punches = Punch::query()->usable()->whereIn('employee_id', $ids)
                ->where('occurred_at', '>=', $padFrom)->where('occurred_at', '<', $padTo->addDay())
                ->orderBy('occurred_at')->orderBy('id')->get(['id', 'employee_id', 'occurred_at', 'punch_type'])->groupBy('employee_id');
            $corrections = Correction::query()->where('status', 'approved')->whereIn('employee_id', $ids)
                ->whereBetween('date', [$from, $to])->orderBy('reviewed_at')->orderBy('id')->get()
                ->groupBy(fn ($c) => $c->employee_id.'|'.$c->date->toDateString());
            $temporary = TemporaryAssignment::query()->where('status', 'active')->whereIn('employee_id', $ids)->get()->groupBy('employee_id');
            $transfers = $this->history->transfers($ids);
            $leave = $this->leave->between($ids, $from, $to);
            $existing = Record::query()->whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])->get()
                ->keyBy(fn ($r) => $r->employee_id.'|'.$r->date->toDateString());

            foreach ($chunk as $employee) {
                $days = $schedules[$employee->id];
                [$inside, $outside, $conflicting] = $this->associate($days, $punches->get($employee->id, collect()));

                for ($day = $first; $day <= $last; $day = $day->addDay()) {
                    $date = $day->toDateString();
                    $key = $employee->id.'|'.$date;
                    try {
                        $s = $days[$date];
                        $in = $inside[$date] ?? [];
                        $out = $outside[$date] ?? [];
                        $both = $conflicting[$date] ?? [];
                        $fix = $corrections->get($key);
                        $onLeave = $leave[$employee->id][$date] ?? [];
                        $none = ! $in && ! $out && ! $both && ! $fix && ! $onLeave;

                        // Nothing to say yet: the future, a shift whose window has not opened, or no employment.
                        $opens = $s->isScheduled() ? $s->checkInOpensAt() : $day;
                        if ($day->gt($now) || ($none && ($s->status === 'not_employed' || $now->lt($opens) || (! $s->isScheduled() && $day->isSameDay($now))))) {
                            $result['counts']['skipped']++;

                            continue;
                        }
                        $record = $existing->get($key);
                        if ($record?->isVerified()) {
                            $result['counts']['locked']++;

                            continue;
                        }

                        $rules = $s->rules;
                        // A method left undecided in the dated snapshot may be decided later; decided values are never replaced.
                        if ($s->shiftTypeId && ($live = $liveRules->get($s->shiftTypeId)?->rule)) {
                            $rules['punch_method'] ??= $live->punch_method;
                            $rules['hours_method'] ??= $live->hours_method;
                        }

                        $calc = $this->calculator->calculate([
                            'schedule' => $s, 'rules' => $rules, 'punches' => $in, 'outside' => $out, 'conflicting' => $both,
                            'correction' => $fix ? $this->merge($fix) : null,
                            'closed' => $now->gt($s->isScheduled() ? $s->checkOutClosesAt() : $day->endOfDay()),
                            // A night shift ends the next day, so that day's files must be loaded too.
                            'dataComplete' => $completeThrough !== null && ($s->isScheduled() ? $s->checkOutClosesAt()->toDateString() : $date) <= $completeThrough,
                            'leave' => $onLeave,
                            'holidays' => [$date => $s->holidayType, $day->addDay()->toDateString() => $days[$day->addDay()->toDateString()]->holidayType],
                            'duplicateSeconds' => $duplicateSeconds,
                        ]);

                        $home = $this->history->homeOn($employee, $date, $transfers->get($employee->id));
                        [$work, $unclear] = $this->workedIn($home, $s, $day, $temporary->get($employee->id, collect()));
                        $unclear && $calc['exceptions']['division_unresolved'] = ['warning', 'A temporary assignment covers only part of the shift; confirm the working division.'];

                        $values = $this->values($s, $home, $work, $calc, $rules, $fix?->last()->id);
                        $result['counts']['exceptions'] += count($calc['exceptions']);

                        if ($simulate) {
                            $state = ! $record ? 'created' : ($record->result_hash === $values['result_hash'] ? 'unchanged' : 'updated');
                            $result['counts'][$state]++;
                            if (count($result['rows']) < 50) {
                                $result['rows'][] = ['employee' => $employee->display_name, 'code' => $employee->employee_code, 'date' => $date, 'change' => $state,
                                    'classification' => Record::CLASSIFICATIONS[$values['classification']], 'worked' => $values['worked_minutes'],
                                    'exceptions' => array_map(fn ($t) => AttendanceException::TYPES[$t], array_keys($calc['exceptions']))];
                            }

                            continue;
                        }
                        $result['counts'][$this->save($employee->id, $date, $values, $calc['exceptions'], $userId)]++;
                    } catch (Throwable $e) {
                        report($e);
                        $result['counts']['errors']++;
                        count($result['errors']) < 20 && $result['errors'][] = "{$employee->employee_code} on {$date}: could not be processed.";
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Gives each punch to at most one shift. A punch inside the recognition window of two shifts goes to neither
     * (both are flagged); one outside every window stays on its calendar date.
     *
     * @param  array<string, ResolvedSchedule>  $days
     * @return array{0: array<string, list<array>>, 1: array<string, list<array>>, 2: array<string, list<array>>}
     */
    private function associate(array $days, Collection $punches): array
    {
        $inside = $outside = $conflicting = [];
        $windows = [];
        foreach ($days as $date => $s) {
            if ($s->isScheduled()) {
                $windows[$date] = [$s->checkInOpensAt(), $s->checkOutClosesAt()];
            }
        }
        foreach ($punches as $punch) {
            $p = ['id' => $punch->id, 'at' => $punch->occurred_at, 'type' => $punch->punch_type];
            $dates = array_keys(array_filter($windows, fn ($w) => $p['at']->betweenIncluded($w[0], $w[1])));
            if (count($dates) === 1) {
                $inside[$dates[0]][] = $p;
            } elseif ($dates) {
                foreach ($dates as $date) {
                    $conflicting[$date][] = $p;
                }
            } else {
                $date = $p['at']->toDateString();
                isset($windows[$date]) ? $outside[$date][] = $p : $inside[$date][] = $p;
            }
        }

        return [$inside, $outside, $conflicting];
    }

    /** Later approvals win, field by field. */
    private function merge(Collection $corrections): array
    {
        $out = ['in' => null, 'out' => null, 'classification' => null];
        foreach ($corrections as $c) {
            $out['in'] = $c->proposed_in ?? $out['in'];
            $out['out'] = $c->proposed_out ?? $out['out'];
            $out['classification'] = $c->proposed_classification ?? $out['classification'];
        }

        return $out;
    }

    /** @return array{0: array{0: ?int, 1: ?int}, 1: bool} [work division, work department], undeterminable */
    private function workedIn(array $home, ResolvedSchedule $s, CarbonImmutable $day, Collection $assignments): array
    {
        [$from, $to] = $s->isScheduled() ? [$s->startsAt, $s->endsAt] : [$day, $day->endOfDay()];
        $overlapping = $assignments->filter(fn ($a) => $a->starts_at < $to && ($a->ends_at === null || $a->ends_at > $from));
        if ($overlapping->isEmpty()) {
            return [[$home['division_id'], $home['department_id']], false];
        }
        $a = $overlapping->first();
        if ($overlapping->count() > 1 || $a->starts_at > $from || ($a->ends_at !== null && $a->ends_at < $to)) {
            return [[null, null], true];
        }

        return [[$a->division_id, $a->department_id ?? ($a->division_id === $home['division_id'] ? $home['department_id'] : null)], false];
    }

    private function values(ResolvedSchedule $s, array $home, array $work, array $calc, array $rules, ?int $correctionId): array
    {
        $values = [
            ...$home, 'work_division_id' => $work[0], 'work_department_id' => $work[1],
            'schedule_status' => $s->status, 'shift_type_id' => $s->shiftTypeId, 'shift_name' => $s->shiftName,
            'working_calendar_id' => $s->calendarId, 'holiday_type' => $s->holidayType, 'holiday_name' => $s->holidayName,
            'starts_at' => $s->startsAt, 'ends_at' => $s->endsAt, ...$calc['values'],
        ];
        $values['snapshot'] = $calc['snapshot'] + [
            'rules' => $rules, 'calendar' => $s->calendarName, 'schedule_source' => $s->source, 'correction_id' => $correctionId,
        ];
        ksort($values['snapshot']);
        ksort($values['snapshot']['rules']);
        $plain = array_map(fn ($v) => $v instanceof CarbonImmutable ? $v->format('Y-m-d H:i:s') : $v, $values);
        ksort($plain);
        $values['result_hash'] = hash('sha256', json_encode([$plain, array_keys($calc['exceptions'])]));

        return $values;
    }

    /** @return 'created'|'updated'|'unchanged'|'locked' */
    private function save(int $employeeId, string $date, array $values, array $exceptions, ?int $userId): string
    {
        return DB::transaction(function () use ($employeeId, $date, $values, $exceptions, $userId) {
            $record = Record::query()->where('employee_id', $employeeId)->whereDate('date', $date)->lockForUpdate()->first();
            // Verified days and days inside a finalised payroll period are left alone.
            if ($record?->isVerified() || app(PeriodLocks::class)->reason($employeeId, $date, $date)) {
                return 'locked';
            }
            $state = ! $record ? 'created' : ($record->result_hash === $values['result_hash'] ? 'unchanged' : 'updated');

            if ($state !== 'unchanged') {
                $record ??= new Record(['employee_id' => $employeeId, 'date' => $date, 'revision' => 0]);
                $record->fill($values + ['exception_codes' => [], 'review_status' => 'unreviewed']);
                $record->revision++;
                $record->processed_at = now();
                $record->processed_by = $userId;
                $record->save();
            }
            $this->syncExceptions($record, $exceptions);
            $this->refreshReview($record);

            if ($state !== 'unchanged') {
                $this->revise($record, $state === 'created' ? 'processed' : 'reprocessed', $userId);
            }

            return $state;
        });
    }

    public function revise(Record $record, string $event, ?int $userId, ?string $note = null): void
    {
        RecordRevision::query()->create([
            'attendance_record_id' => $record->id, 'revision' => $record->revision, 'event' => $event, 'note' => $note,
            'data' => collect($record->getAttributes())->except(['id', 'created_at', 'updated_at', 'result_hash', 'snapshot', 'exception_codes'])->all()
                + ['exception_codes' => $record->exception_codes, 'snapshot' => $record->snapshot],
            'created_by' => $userId,
        ]);
        event(new AttendanceRecordRevised($record, $event));
    }

    /** New problems open, vanished ones resolve themselves, human decisions stand while the facts are unchanged. */
    private function syncExceptions(Record $record, array $detected): void
    {
        $date = $record->date->toDateString();
        $rows = AttendanceException::query()->where('employee_id', $record->employee_id)->whereDate('date', $date)->get()->keyBy('type');

        foreach ($detected as $type => [$severity, $message]) {
            $signature = hash('sha256', $message.'|'.implode(',', array_column($record->snapshot['punches'] ?? [], 'id')));
            $row = $rows->get($type) ?? new AttendanceException([
                'dedupe_key' => "{$record->employee_id}|{$date}|{$type}", 'employee_id' => $record->employee_id, 'date' => $date, 'type' => $type, 'status' => 'open',
            ]);
            $closed = ! in_array($row->status, AttendanceException::UNRESOLVED, true);
            if ($closed && ($row->signature !== $signature || $row->reviewed_by === null)) {
                $row->fill(['status' => 'open', 'note' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
            }
            $row->fill(['attendance_record_id' => $record->id, 'severity' => $severity, 'message' => mb_substr($message, 0, 500), 'signature' => $signature])->save();
        }
        foreach ($rows as $type => $row) {
            if (! isset($detected[$type]) && in_array($row->status, AttendanceException::UNRESOLVED, true)) {
                $row->update(['status' => 'resolved', 'note' => 'No longer detected after processing.', 'reviewed_by' => null, 'reviewed_at' => null]);
            }
        }
    }

    /** Review status and indicators follow the exceptions that still need attention (verified records are left alone). */
    public function refreshReview(Record $record): void
    {
        if ($record->isVerified()) {
            return;
        }
        $types = $record->exceptions()->whereIn('status', AttendanceException::UNRESOLVED)->orderBy('type')->pluck('type')->all();
        $record->forceFill(['exception_codes' => $types, 'review_status' => $types ? 'needs_review' : 'unreviewed'])->save();
    }
}
