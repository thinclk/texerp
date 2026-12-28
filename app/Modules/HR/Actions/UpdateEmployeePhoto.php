<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Sets (or, with null, removes) the photograph; private disk only. Needs hr.employees.update AND hr.personal.update. */
class UpdateEmployeePhoto
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Employee $employee, ?UploadedFile $photo): Employee
    {
        $this->access->ensure($actor, 'hr.employees.update', $employee);
        $this->access->ensure($actor, 'hr.personal.update', $employee);
        $old = $employee->photo_path;
        $path = null;
        if ($photo) {
            Validator::make(['photo' => $photo], ['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']])->validate();
            $path = $photo->storeAs("hr/employee-photos/{$employee->id}", Str::uuid().'.'.Str::lower($photo->getClientOriginalExtension()), UploadEmployeeDocument::DISK);
        }
        $employee->forceFill(['photo_path' => $path, 'updated_by' => $actor->id])->save();
        if ($old) {
            Storage::disk(UploadEmployeeDocument::DISK)->delete($old);
        }
        $this->audit->record('hr.employee.photo_changed', $employee, null, ['photo' => $path ? 'set' : 'removed'], $actor, $employee->label());

        return $employee;
    }
}
