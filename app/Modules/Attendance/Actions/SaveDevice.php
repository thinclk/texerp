<?php

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Models\Device;
use App\Modules\HR\Actions\SaveHrMaster;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Models\OrgModel;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Device configuration. Saving a device never contacts it: connectivity is not implemented. */
class SaveDevice extends SaveHrMaster
{
    protected function model(): string
    {
        return Device::class;
    }

    protected function table(): string
    {
        return 'hr_attendance_devices';
    }

    protected function auditPrefix(): string
    {
        return 'attendance.';
    }

    protected function ids(): array
    {
        return ['location_id', 'section_id', 'port'];
    }

    protected function rules(?OrgModel $existing, Company $company): array
    {
        return parent::rules($existing, $company) + [
            'manufacturer' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100', Rule::unique('hr_attendance_devices', 'serial_number')->ignore($existing?->id)],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')],
            'section_id' => ['nullable', 'integer', Rule::exists('operational_sections', 'id')],
            'connection_type' => ['required', Rule::in(array_keys(Device::CONNECTION_TYPES))],
            'host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.:_-]+$/'], // host or IP only, never a URL with credentials
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    protected function check(Validator $v, array $data, ?OrgModel $existing, Company $company): void
    {
        $section = empty($data['section_id']) ? null : OperationalSection::query()->find($data['section_id']);
        if ($section && ! empty($data['location_id']) && (int) $section->location_id !== (int) $data['location_id']) {
            $v->errors()->add('section_id', 'That section is in a different location.');
        }
    }
}
