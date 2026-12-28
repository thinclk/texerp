<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\Organisation\Models\BusinessDivision;
use Carbon\CarbonImmutable;

/**
 * Attendance figures contributed to the HR overview and the Shifts & Attendance workspace. Every query is
 * limited to the viewer's scope and every figure needs its own permission. Scheduled (planned) and present
 * (recorded) are always separate numbers.
 */
class AttendanceWorkspaceMetrics
{
    private const DAYS = 7;

    public function __construct(private readonly AttendanceDashboard $dashboard, private readonly ScheduleResolver $schedules) {}

    /** Today at a glance, for the HR overview. @return list<array{label: string, value: int, route: ?string}> */
    public function summary(User $user): array
    {
        $stats = [];
        if ($user->can('attendance.dashboard.view')) {
            $f = $this->dashboard->figures($user, today()->toDateString());
            $route = 'attendance.dashboard';
            $stats[] = ['label' => 'Scheduled today', 'value' => $f['expected'], 'route' => $route];
            $stats[] = ['label' => 'Present today', 'value' => $f['present'], 'route' => $route];
            $stats[] = ['label' => 'Late today', 'value' => $f['late'], 'route' => $route];
        }

        return [...$stats, ...$this->pending($user)];
    }

    /** @return list<array{label: string, value: int, route: ?string}> */
    public function today(User $user): array
    {
        $stats = [];
        if ($user->can('attendance.dashboard.view')) {
            $f = $this->dashboard->figures($user, today()->toDateString());
            $route = $user->can('attendance.records.view') ? 'attendance.records.index' : 'attendance.dashboard';
            foreach (['with_checkins' => 'With check-ins today', 'present' => 'Present today', 'absent' => 'Absent today', 'pending' => 'Pending today',
                'late' => 'Late arrivals today', 'early' => 'Early exits today', 'missing' => 'Missing punches today'] as $key => $label) {
                $stats[] = ['label' => $label, 'value' => $f[$key], 'route' => $route];
            }
        }

        return [...$stats, ...$this->pending($user)];
    }

    /** Work waiting for someone, across all dates. @return list<array{label: string, value: int, route: string}> */
    private function pending(User $user): array
    {
        $stats = [];
        if ($user->can('attendance.exceptions.view')) {
            $stats[] = ['label' => 'Open attendance exceptions', 'route' => 'attendance.exceptions.index',
                'value' => AttendanceException::query()->visibleTo($user)->whereIn('status', AttendanceException::UNRESOLVED)->count()];
        }
        if ($user->can('attendance.corrections.view')) {
            $stats[] = ['label' => 'Corrections awaiting approval', 'route' => 'attendance.corrections.index',
                'value' => Correction::query()->visibleTo($user)->where('status', 'submitted')->count()];
        }

        return $stats;
    }

    /** @return list<array<string, mixed>> the last seven days, and today by division */
    public function charts(User $user): array
    {
        if (! $user->can('attendance.dashboard.view')) {
            return [];
        }
        $to = CarbonImmutable::today();
        $from = $to->subDays(self::DAYS - 1);

        $rows = Record::query()->visibleTo($user)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get(['date', 'classification', 'division_id', 'is_late']);
        $byDay = $rows->groupBy(fn (Record $r) => $r->date->toDateString());

        $planned = [];
        foreach (Employee::query()->visibleTo($user)->get()->chunk(200) as $chunk) {
            foreach ($this->schedules->resolveRange($chunk, $from->toDateString(), $to->toDateString()) as $days) {
                foreach ($days as $date => $day) {
                    $planned[$date] = ($planned[$date] ?? 0) + ($day->isScheduled() ? 1 : 0);
                }
            }
        }

        $trend = $compare = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $records = $byDay->get($d->toDateString(), collect());
            $count = fn (string $c) => $records->where('classification', $c)->count();
            $trend[] = ['label' => $d->format('j M'), 'values' => [$count('present'), $count('pending'), $count('absent')]];
            $compare[] = ['label' => $d->format('j M'), 'values' => [$planned[$d->toDateString()] ?? 0, $count('present')]];
        }

        $todays = $byDay->get($to->toDateString(), collect())->groupBy('division_id');
        $names = BusinessDivision::query()->whereIn('id', $todays->keys())->orderBy('name')->pluck('name', 'id');

        return [
            ['type' => 'columns', 'title' => 'Attendance, last 7 days', 'stacked' => true, 'points' => $trend, 'empty' => 'No attendance processed in this period.',
                'series' => [['name' => 'Present', 'tone' => 'success'], ['name' => 'Pending', 'tone' => 'warning'], ['name' => 'Absent', 'tone' => 'danger']]],
            ['type' => 'columns', 'title' => 'Scheduled versus present, last 7 days', 'points' => $compare, 'empty' => 'Nothing scheduled or recorded in this period.',
                'series' => [['name' => 'Scheduled', 'tone' => 'context'], ['name' => 'Present', 'tone' => 'brand']]],
            ['type' => 'table', 'title' => 'Today by division', 'columns' => ['Division', 'Present', 'Pending', 'Absent', 'Late'], 'empty' => 'No attendance processed for today.',
                'rows' => $names->map(fn (string $name, int $id) => [$name,
                    $todays[$id]->where('classification', 'present')->count(), $todays[$id]->where('classification', 'pending')->count(),
                    $todays[$id]->where('classification', 'absent')->count(), $todays[$id]->where('is_late', true)->count()])->values()->all()],
        ];
    }
}
