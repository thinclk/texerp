<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\WorkingCalendar;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Saves a calendar. A change of the weekly pattern applies from today; earlier days keep the old pattern. */
class SaveWorkingCalendar extends SaveHrMaster
{
    protected function model(): string
    {
        return WorkingCalendar::class;
    }

    protected function table(): string
    {
        return 'hr_working_calendars';
    }

    protected function ids(): array
    {
        return ['default_shift_type_id'];
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        $rules = parent::rules($existing, $company);
        foreach (array_keys(WorkingCalendar::WEEKDAYS) as $day) {
            $rules["day_{$day}"] = ['sometimes', 'boolean'];
        }

        return $rules + ['default_shift_type_id' => ['nullable', 'integer', Rule::exists('hr_shift_types', 'id')]];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        if ($this->days($data, $existing) === []) {
            $v->errors()->add('day_1', 'Choose at least one working day.');
        }
    }

    public function execute(User $actor, array $data, ?OrgModel $existing = null): OrgModel
    {
        return DB::transaction(function () use ($actor, $data, $existing) {
            $old = $existing?->load('versions');
            $days = $this->days($data, $old);
            $shift = array_key_exists('default_shift_type_id', $data) ? ((int) $data['default_shift_type_id'] ?: null) : $old?->default_shift_type_id;
            $changed = ! $old || $old->workingDays() !== $days || $old->default_shift_type_id !== $shift;

            /** @var WorkingCalendar $calendar */
            $calendar = parent::execute($actor, $data, $existing);
            if (! WorkingCalendar::query()->where('is_default', true)->exists()) {
                $calendar->forceFill(['is_default' => true])->save();
            }
            if ($changed) {
                $from = $calendar->versions()->exists() ? today() : '1970-01-01';
                $version = $calendar->versions()->whereDate('effective_from', $from)->first() ?? $calendar->versions()->make(['effective_from' => $from]);
                $version->fill(['working_days' => $days, 'default_shift_type_id' => $shift])->save();
                if ($existing) {
                    $calendar->load('versions');
                    $this->audit->record('hr.working_calendar.pattern_changed', $calendar, null, $calendar->auditValues(), $actor, $calendar->label());
                }
            }

            return $calendar->load('versions');
        });
    }

    /** @return list<int> */
    private function days(array $data, ?OrgModel $existing): array
    {
        $current = $existing instanceof WorkingCalendar ? $existing->workingDays() : [];

        return array_values(array_filter(array_keys(WorkingCalendar::WEEKDAYS), fn ($d) => (bool) ($data["day_{$d}"] ?? in_array($d, $current, true))));
    }
}
