<?php

namespace App\Support;

use App\Modules\Organisation\Masters\Masters;
use Illuminate\Support\Str;

/** The "Create new …" entry of a dropdown that picks another record. Offered only to users who may create one. */
final class CreateLink
{
    /** Form field (last part of the wire:model path) => what it picks. */
    private const FIELDS = [
        'location_id' => 'locations',
        'division_id' => 'divisions',
        'section_id' => 'sections',
        'department_id' => 'departments',
        'designation_id' => 'designations',
        'employment_type_id' => 'employment-types',
        'grade_id' => 'employee-grades',
        'working_time_rule_id' => 'working-time-rules',
        'shift_type_id' => 'shift-types',
        'default_shift_type_id' => 'shift-types',
        'working_calendar_id' => 'working-calendars',
        'salary_calculation_type_id' => 'salary-calculation-types',
        'salary_component_id' => 'salary-components',
        'document_type_id' => 'document-types',
        'leave_type_id' => 'leave-types',
        'employee_id' => 'employees',
        'reporting_manager_id' => 'employees',
        'user_id' => 'users',
    ];

    /** Records with their own pages: key => [route, permission, noun]. Everything else is a master. */
    private const PAGES = [
        'employees' => ['hr.employees.create', 'hr.employees.create', 'employee'],
        'users' => ['core.users.create', 'core.users.create', 'user'],
    ];

    public static function keyFor(string $path): ?string
    {
        return self::FIELDS[Str::afterLast($path, '.')] ?? null;
    }

    /** @return array{url: string, noun: string}|null */
    public static function for(?string $key): ?array
    {
        if ($key === null) {
            return null;
        }
        if (isset(self::PAGES[$key])) {
            [$route, $permission, $noun] = self::PAGES[$key];

            return auth()->user()?->can($permission) ? ['url' => route($route), 'noun' => $noun] : null;
        }
        $master = Masters::all()[$key] ?? null;

        return $master && auth()->user()?->can($master::permissionFor('create'))
            ? ['url' => $master::route('create'), 'noun' => $master::noun()]
            : null;
    }
}
