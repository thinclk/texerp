<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\ShiftMath;
use Carbon\CarbonImmutable;

/** Permission-scoped report tables, shared by the page and the CSV export. Durations only: never money. */
class AttendanceReports
{
    public const TYPES = [
        'daily' => 'Daily attendance', 'monthly' => 'Employee monthly summary', 'matrix' => 'Attendance matrix', 'late' => 'Late entries',
        'early' => 'Early exits', 'missing' => 'Missing punches', 'holiday' => 'Holiday work', 'exceptions' => 'Exceptions',
    ];

    private const CODES = ['present' => 'P', 'absent' => 'A', 'half_day' => 'HD', 'weekly_off' => 'WO', 'public_holiday' => 'PH', 'company_holiday' => 'CH',
        'rest_day' => 'R', 'paid_leave' => 'PL', 'unpaid_leave' => 'UL', 'half_day_leave' => 'HL', 'holiday_worked' => 'HW', 'unscheduled_work' => 'UW', 'not_employed' => '-', 'pending' => '?'];

    public const MATRIX_LEGEND = 'P present, A absent, HD half day, WO weekly off, PH public holiday, CH company holiday, R rest day, PL paid leave, UL unpaid leave, HL half-day leave, HW holiday worked, UW unscheduled work, ? pending, blank = not processed. * = verified.';

    /**
     * @param  array{from: string, to: string, division_id?: mixed, department_id?: mixed, search?: ?string}  $filters
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function build(User $user, string $type, array $filters): array
    {
        $from = CarbonImmutable::parse($filters['from'])->toDateString();
        $to = CarbonImmutable::parse($filters['to'])->toDateString();
        $narrow = fn ($q) => $q->visibleTo($user)
            ->when($filters['division_id'] ?? null, fn ($w, $id) => $w->where('hr_employees.division_id', (int) $id))
            ->when($filters['department_id'] ?? null, fn ($w, $id) => $w->where('hr_employees.department_id', (int) $id))
            ->when(trim((string) ($filters['search'] ?? '')) !== '', fn ($w) => $w->search($filters['search']));
        $employeeIds = fn () => $narrow(Employee::query())->select('hr_employees.id');
        $records = fn () => Record::query()->visibleTo($user)->whereIn('hr_attendance_records.employee_id', $employeeIds())
            ->whereBetween('date', [$from, $to])->with(['employee:id,display_name,employee_code', 'department:id,name'])
            ->orderBy('date')->orderBy('employee_id');

        return match ($type) {
            'monthly' => $this->monthly($narrow(Employee::query()), $records()->get(), $from, $to),
            'matrix' => $this->matrix($records()->get(), $from, $to),
            'exceptions' => $this->exceptions(AttendanceException::query()->visibleTo($user)
                ->where(fn ($q) => $q->whereIn('employee_id', $employeeIds())->orWhereNull('employee_id'))
                ->whereBetween('date', [$from, $to])->with('employee:id,display_name,employee_code')->orderBy('date')->orderBy('id')->get()),
            'late' => $this->list($records()->where('is_late', true)->get(), ['Late (min)' => fn ($r) => $r->late_minutes, 'Grace (min)' => fn ($r) => $r->snapshot['rules']['late_entry_grace_minutes'] ?? 0]),
            'early' => $this->list($records()->where('is_early', true)->get(), ['Early (min)' => fn ($r) => $r->early_minutes, 'Grace (min)' => fn ($r) => $r->snapshot['rules']['early_exit_grace_minutes'] ?? 0]),
            'missing' => $this->list($records()->get()->filter(fn ($r) => array_intersect($r->exception_codes, ['missing_in', 'missing_out', 'no_punches'])),
                ['Problem' => fn ($r) => implode(', ', array_map(fn ($c) => AttendanceException::TYPES[$c], array_intersect($r->exception_codes, ['missing_in', 'missing_out', 'no_punches'])))]),
            'holiday' => $this->list($records()->where(fn ($q) => $q->where('classification', 'holiday_worked')->orWhere('schedule_status', 'holiday_work')->orWhere('ot_holiday_minutes', '>', 0))->get(),
                ['Holiday' => fn ($r) => $r->holiday_name ?? '—', 'Scheduled' => fn ($r) => $r->schedule_status === 'holiday_work' ? 'Yes' : 'No', 'Holiday minutes (candidate)' => fn ($r) => $r->ot_holiday_minutes]),
            default => $this->list($records()->get(), ['Review' => fn ($r) => Record::REVIEW[$r->review_status]]),
        };
    }

    private function list(iterable $records, array $extra): array
    {
        $rows = [];
        foreach ($records as $r) {
            $rows[] = [
                $r->date->format('Y-m-d'), $r->employee->employee_code, $r->employee->display_name, $r->department?->name ?? '', $r->shift_name ?? '',
                $r->first_in?->format('Y-m-d H:i') ?? '', $r->last_out?->format('Y-m-d H:i') ?? '', ShiftMath::hours($r->adjusted_minutes),
                $r->classificationLabel(), ...array_map(fn ($f) => (string) $f($r), array_values($extra)),
            ];
        }

        return ['headers' => ['Date', 'Code', 'Employee', 'Department', 'Shift', 'IN', 'OUT', 'Worked', 'Status', ...array_keys($extra)], 'rows' => $rows];
    }

    /** "Missing" counts days inside the period (up to today, while employed) that have no processed record at all. */
    private function monthly($employees, $records, string $from, string $to): array
    {
        $byEmployee = $records->groupBy('employee_id');
        $end = min($to, today()->toDateString());
        $rows = [];
        foreach ($employees->orderBy('display_name')->get(['hr_employees.id', 'display_name', 'employee_code', 'date_of_joining', 'last_working_date']) as $e) {
            $start = max($from, $e->date_of_joining->toDateString());
            $stop = $e->last_working_date ? min($end, $e->last_working_date->toDateString()) : $end;
            $days = $start > $stop ? 0 : (int) CarbonImmutable::parse($start)->diffInDays($stop) + 1;
            $mine = $byEmployee->get($e->id, collect());
            $count = fn (string ...$c) => $mine->whereIn('classification', $c)->count();
            $rows[] = array_map(strval(...), [
                $e->employee_code, $e->display_name, $count('present'), $count('half_day'), $count('absent'), $count('holiday_worked'),
                $count('weekly_off', 'public_holiday', 'company_holiday', 'rest_day'), $count('pending'), $mine->where('review_status', 'verified')->count(),
                max(0, $days - $mine->filter(fn ($r) => $r->date->toDateString() <= $stop)->count()), $mine->where('is_late', true)->count(), ShiftMath::hours((int) $mine->sum('adjusted_minutes')),
            ]);
        }

        return ['headers' => ['Code', 'Employee', 'Present', 'Half day', 'Absent', 'Holiday worked', 'Off days', 'Pending', 'Verified', 'Not processed', 'Late', 'Worked'], 'rows' => $rows];
    }

    private function matrix($records, string $from, string $to): array
    {
        $dates = [];
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to && count($dates) < 31; $d = $d->addDay()) {
            $dates[] = $d;
        }
        $rows = [];
        foreach ($records->groupBy('employee_id') as $mine) {
            $byDate = $mine->keyBy(fn ($r) => $r->date->toDateString());
            $e = $mine->first()->employee;
            $rows[] = [$e->employee_code, $e->display_name, ...array_map(function ($d) use ($byDate) {
                $r = $byDate->get($d->toDateString());

                return $r ? self::CODES[$r->classification].($r->isVerified() ? '*' : '') : '';
            }, $dates)];
        }
        usort($rows, fn ($a, $b) => strcmp($a[1], $b[1]));

        return ['headers' => ['Code', 'Employee', ...array_map(fn ($d) => $d->format('d M'), $dates)], 'rows' => $rows];
    }

    private function exceptions($items): array
    {
        return ['headers' => ['Date', 'Code', 'Employee', 'Type', 'Severity', 'Status', 'Detail', 'Note'], 'rows' => $items->map(fn ($x) => [
            $x->date->format('Y-m-d'), $x->employee?->employee_code ?? '', $x->employee?->display_name ?? 'Unmatched', AttendanceException::TYPES[$x->type],
            ucfirst($x->severity), AttendanceException::STATUSES[$x->status], $x->message, (string) $x->note,
        ])->all()];
    }
}
