<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Services\ShiftVersions;
use App\Modules\HR\Support\BreakRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Replaces the breaks of a shift (their past definitions survive in the shift's versions). */
class SaveShiftBreaks
{
    public function __construct(private readonly AuditLogger $audit, private readonly ShiftVersions $versions) {}

    public function execute(User $actor, ShiftType $type, array $breaks): void
    {
        Gate::forUser($actor)->authorize('update', $type);

        $breaks = array_values(array_map(fn ($b) => array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), $b), $breaks));
        $data = Validator::make(['breaks' => $breaks], [
            'breaks' => ['array', 'max:10'],
            'breaks.*.name' => ['required', 'string', 'max:100'],
            'breaks.*.sequence' => ['required', 'integer', 'min:1', 'max:99', 'distinct'],
            'breaks.*.duration_minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'breaks.*.start_time' => ['nullable', 'date_format:H:i'],
            'breaks.*.end_time' => ['nullable', 'date_format:H:i'],
            'breaks.*.is_paid' => ['required', 'boolean'],
            'breaks.*.is_active' => ['required', 'boolean'],
        ], [], ['breaks.*.name' => 'break name', 'breaks.*.sequence' => 'sequence', 'breaks.*.duration_minutes' => 'duration'])->validate()['breaks'] ?? [];

        if ($problems = BreakRules::problems(substr($type->start_time, 0, 5), substr($type->end_time, 0, 5), $data)) {
            throw ValidationException::withMessages(['breaks' => $problems]);
        }

        DB::transaction(function () use ($actor, $type, $data) {
            $old = $type->breaks()->get(['name', 'duration_minutes', 'is_paid'])->toArray();
            $type->breaks()->delete();
            foreach ($data as $break) {
                $type->breaks()->create($break);
            }
            $this->versions->record($type);
            $this->audit->record('hr.shift_type.breaks_updated', $type, ['breaks' => $old],
                ['breaks' => $type->breaks()->get(['name', 'duration_minutes', 'is_paid'])->toArray()], $actor, $type->label());
        });
    }
}
