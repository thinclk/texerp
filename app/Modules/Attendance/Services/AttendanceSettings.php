<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Core\Models\Setting;

/** Attendance settings, stored in the shared `settings` table. */
class AttendanceSettings
{
    public const SELF_APPROVAL = 'attendance_allow_self_approval';

    public const DATA_COMPLETE_THROUGH = 'attendance_data_complete_through';

    public const DUPLICATE_SECONDS = 'attendance_duplicate_window_seconds';

    public function allowsSelfApproval(): bool
    {
        return $this->value(self::SELF_APPROVAL) === '1';
    }

    /** Date up to which an authorised user confirmed that every source file has been loaded; null = never. */
    public function dataCompleteThrough(): ?string
    {
        return $this->value(self::DATA_COMPLETE_THROUGH) ?: null;
    }

    public function duplicateSeconds(): int
    {
        $value = $this->value(self::DUPLICATE_SECONDS);

        return $value === null || $value === '' ? 60 : (int) $value;
    }

    public function put(string $name, ?string $value): void
    {
        Setting::query()->updateOrCreate(['name' => $name], ['value' => $value ?? '']);
    }

    private function value(string $name): ?string
    {
        return Setting::query()->where('name', $name)->value('value');
    }
}
