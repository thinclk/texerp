<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\HolidayList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Adds or edits one holiday. Touching a past date changes history, so it needs a recorded reason. */
class SaveHoliday
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(User $actor, HolidayList $list, array $input, ?Holiday $holiday = null): Holiday
    {
        Gate::forUser($actor)->authorize('update', $list);
        if ($holiday && (int) $holiday->holiday_list_id !== $list->id) {
            throw ValidationException::withMessages(['date' => 'That holiday belongs to another list.']);
        }
        if (! $list->is_active) {
            throw ValidationException::withMessages(['date' => 'This holiday list is inactive.']);
        }
        $input = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $input);
        $data = Validator::make($input, [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$list->starts_on->toDateString(), 'before_or_equal:'.$list->ends_on->toDateString()],
            'description' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(array_keys(Holiday::TYPES))],
            'working_calendar_id' => ['nullable', 'integer', Rule::exists('hr_working_calendars', 'id')],
            'reason' => ['nullable', 'string', 'max:500'],
        ])->validate();

        $past = CarbonImmutable::parse($data['date'])->isBefore(today()) || ($holiday && $holiday->date->isBefore(today()));
        if ($past && empty($data['reason'])) {
            throw ValidationException::withMessages(['reason' => 'This changes a past date. Say why.']);
        }
        $key = (int) ($data['working_calendar_id'] ?? 0);
        if (Holiday::query()->where('holiday_list_id', $list->id)->whereDate('date', $data['date'])->where('calendar_key', $key)->when($holiday, fn ($q) => $q->whereKeyNot($holiday->id))->exists()) {
            throw ValidationException::withMessages(['date' => CarbonImmutable::parse($data['date'])->format('j M Y').' is already in this list.']);
        }

        return DB::transaction(function () use ($actor, $list, $data, $holiday, $key) {
            $old = $holiday ? $holiday->only(['description', 'type', 'working_calendar_id']) + ['date' => $holiday->date->toDateString()] : null;
            $record = $holiday ?? new Holiday(['holiday_list_id' => $list->id]);
            $record->fill(['date' => $data['date'], 'description' => $data['description'], 'type' => $data['type'],
                'working_calendar_id' => $data['working_calendar_id'] ?? null, 'calendar_key' => $key])->save();
            $this->audit->record('hr.holiday.'.($holiday ? 'updated' : 'added'), $list, $old,
                ['date' => $data['date'], 'description' => $data['description'], 'type' => $data['type'], 'reason' => $data['reason'] ?? null], $actor, $list->label());

            return $record;
        });
    }
}
