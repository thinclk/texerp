<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\BackgroundEntry;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\EmployeeRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Optional history: internal employment, previous employment, education, skills, certifications. */
class SaveBackgroundEntry
{
    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Employee $employee, array $input, ?BackgroundEntry $entry = null): BackgroundEntry
    {
        $this->access->ensure($actor, 'hr.history.update', $employee);
        if ($entry && $entry->employee_id !== $employee->id) {
            abort(404);
        }
        $v = Validator::make(EmployeeRules::normalise($input), [
            'kind' => ['required', Rule::in(array_keys(BackgroundEntry::KINDS))], 'title' => ['required', 'string', 'max:200'],
            'organisation' => ['nullable', 'string', 'max:200'], 'from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'details' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        $entry ??= new BackgroundEntry(['employee_id' => $employee->id]);
        $entry->fill($v)->save();
        $this->audit->record($entry->wasRecentlyCreated ? 'hr.background.created' : 'hr.background.updated', $entry, null, ['kind' => $entry->kind, 'title' => $entry->title], $actor, $employee->label());

        return $entry;
    }

    public function delete(User $actor, Employee $employee, BackgroundEntry $entry): void
    {
        $this->access->ensure($actor, 'hr.history.update', $employee);
        abort_unless($entry->employee_id === $employee->id, 404);
        $entry->delete();
        $this->audit->record('hr.background.deleted', $entry, null, ['kind' => $entry->kind, 'title' => $entry->title], $actor, $employee->label());
    }
}
