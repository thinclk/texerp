<?php

namespace App\Modules\Attendance\Actions;

use App\Models\User;
use App\Modules\Attendance\Services\AttendanceSettings;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SaveAttendanceSettings
{
    public function __construct(private readonly AuditLogger $audit, private readonly AttendanceSettings $settings, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, array $input): void
    {
        $this->access->ensure($actor, 'attendance.settings.update');
        $v = Validator::make($input, [
            'allow_self_approval' => ['required', 'boolean'],
            'data_complete_through' => ['nullable', 'date', 'before:today'],
            'duplicate_window_seconds' => ['required', 'integer', 'between:0,600'],
        ])->validate();

        DB::transaction(function () use ($actor, $v) {
            $before = $this->snapshot();
            $this->settings->put(AttendanceSettings::SELF_APPROVAL, $v['allow_self_approval'] ? '1' : '0');
            $this->settings->put(AttendanceSettings::DATA_COMPLETE_THROUGH, $v['data_complete_through'] ?? null);
            $this->settings->put(AttendanceSettings::DUPLICATE_SECONDS, (string) $v['duplicate_window_seconds']);
            [$old, $new] = $this->audit->diff($before, $this->snapshot());
            $new !== [] && $this->audit->record('attendance.settings.updated', null, $old, $new, $actor, 'Attendance settings');
        });
    }

    private function snapshot(): array
    {
        return [
            'self_approval' => $this->settings->allowsSelfApproval(), 'data_complete_through' => $this->settings->dataCompleteThrough(),
            'duplicate_window_seconds' => $this->settings->duplicateSeconds(),
        ];
    }
}
