<?php

namespace App\Modules\Overtime\Actions;

use App\Models\User;
use App\Modules\Attendance\Models\Record;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Overtime\Models\OvertimeRule;
use App\Modules\Overtime\Services\OvertimeRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Turns processed attendance into claims. Running it again changes only claims nobody has acted on. */
class DetectOvertime
{
    public function __construct(private readonly OvertimeRules $rules, private readonly AuditLogger $audit) {}

    /** @return array{created: int, updated: int} */
    public function execute(User $actor, string $from, string $to): array
    {
        Gate::forUser($actor)->authorize('overtime.claims.detect');
        Validator::make(compact('from', 'to'), ['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']])->validate();
        if (strtotime($to) - strtotime($from) > 62 * 86400) {
            throw ValidationException::withMessages(['to' => 'Detect at most two months at a time.']);
        }
        $rules = OvertimeRule::query()->where('is_active', true)->get();
        $counts = ['created' => 0, 'updated' => 0];

        Record::query()->visibleTo($actor)->with('employee:id,employment_type_id')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->chunkById(500, function ($records) use ($rules, &$counts) {
                DB::transaction(function () use ($records, $rules, &$counts) {
                    $existing = OvertimeClaim::query()->whereIn('record_id', $records->pluck('id'))->lockForUpdate()->get()->groupBy('record_id');
                    foreach ($records as $record) {
                        $found = $this->rules->detected($record);
                        foreach ($found as $category => $minutes) {
                            $claim = $existing->get($record->id)?->firstWhere('category', $category);
                            if ($claim && $claim->status !== 'detected') {
                                continue;
                            }
                            $rule = $this->rules->ruleFor($rules, $record, $category);
                            $claimable = $rule ? $rule->claimable($minutes) : $minutes;
                            if ($claimable === 0) {
                                continue;
                            }
                            $claim ??= new OvertimeClaim(['employee_id' => $record->employee_id, 'date' => $record->date, 'category' => $category, 'status' => 'detected']);
                            $claim->fill(['record_id' => $record->id, 'record_revision' => $record->revision, 'overtime_rule_id' => $rule?->id,
                                'rule_snapshot' => $rule?->only(['code', ...OvertimeRule::POLICY]), 'detected_minutes' => $minutes, 'requested_minutes' => $claimable,
                                'division_id' => $record->division_id, 'department_id' => $record->department_id, 'needs_review' => false]);
                            if (! $claim->exists) {
                                $claim->save();
                                $claim->events()->create(['event' => 'detected', 'minutes' => $minutes]);
                                $counts['created']++;
                            } elseif ($claim->isDirty()) {
                                $claim->save();
                                $counts['updated']++;
                            }
                        }
                        // A claim nobody acted on disappears from the queue when the time is no longer there.
                        foreach ($existing->get($record->id, []) as $claim) {
                            if ($claim->status === 'detected' && ! isset($found[$claim->category])) {
                                $claim->update(['status' => 'cancelled', 'reason' => 'No longer detected after reprocessing']);
                                $claim->events()->create(['event' => 'cancelled', 'note' => $claim->reason]);
                                $counts['updated']++;
                            }
                        }
                    }
                });
            });
        $this->audit->record('overtime.detected', null, null, ['from' => $from, 'to' => $to] + $counts, $actor, 'Overtime detection');

        return $counts;
    }
}
