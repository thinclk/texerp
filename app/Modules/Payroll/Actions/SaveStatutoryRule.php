<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Payroll\Models\StatutoryRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Contribution and tax rules. Nothing is applied until someone activates it and records where the rate was checked. */
class SaveStatutoryRule
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $input */
    public function execute(User $actor, array $input, ?StatutoryRule $existing = null): StatutoryRule
    {
        Gate::forUser($actor)->authorize('payroll.settings.update');
        $input = array_map(fn ($v) => $v === '' ? null : $v, $input);
        $rate = ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,4'];
        $v = Validator::make($input, [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('hr_payroll_statutory_rules', 'code')->where('effective_from', $input['effective_from'] ?? null)->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(array_keys(StatutoryRule::KINDS))],
            'effective_from' => ['required', 'date'],
            'employee_rate' => $rate,
            'employer_rate' => $rate,
            'base_codes' => ['required', 'string', 'max:500'],
            'requires_epf_registration' => ['boolean'],
            'slabs' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'verification_note' => ['nullable', 'required_if_accepted:is_active', 'string', 'max:500'],
        ], ['verification_note.required_if_accepted' => 'Record where the rate was verified before activating it.'])->validate();

        // One slab per line: "150000 = 0" and finally "above = 6".
        $slabs = null;
        if ($v['kind'] === 'tax') {
            $slabs = [];
            $floor = 0.0;
            foreach (preg_split('/[\r\n;]+/', trim((string) ($v['slabs'] ?? ''))) as $line) {
                if (! preg_match('/^\s*(\d+(?:\.\d+)?|above)\s*=\s*(\d+(?:\.\d+)?)\s*$/i', $line, $m) || (float) $m[2] > 100) {
                    throw ValidationException::withMessages(['slabs' => 'Write one slab per line, for example "150000 = 0" and finally "above = 6".']);
                }
                $upto = strtolower($m[1]) === 'above' ? null : $m[1];
                if ($slabs && end($slabs)['upto'] === null || ($upto !== null && (float) $upto <= $floor)) {
                    throw ValidationException::withMessages(['slabs' => 'Slab limits must increase, and "above" comes last.']);
                }
                $floor = (float) ($upto ?? $floor);
                $slabs[] = ['upto' => $upto, 'rate' => $m[2]];
            }
            if (! $slabs || end($slabs)['upto'] !== null) {
                throw ValidationException::withMessages(['slabs' => 'The last slab must be "above = rate".']);
            }
        } elseif (($v['employee_rate'] ?? null) === null && ($v['employer_rate'] ?? null) === null) {
            throw ValidationException::withMessages(['employee_rate' => 'Give an employee rate, an employer rate or both.']);
        }

        $rule = $existing ?? new StatutoryRule;
        $rule->fill([
            'code' => $v['code'], 'name' => $v['name'], 'kind' => $v['kind'], 'effective_from' => $v['effective_from'], 'base_codes' => strtoupper($v['base_codes']),
            'employee_rate' => $v['kind'] === 'tax' ? null : ($v['employee_rate'] ?? null), 'employer_rate' => $v['kind'] === 'tax' ? null : ($v['employer_rate'] ?? null),
            'requires_epf_registration' => $v['requires_epf_registration'] ?? false, 'slabs' => $slabs, 'is_active' => $v['is_active'] ?? false,
            'verification_note' => $v['verification_note'] ?? null, 'updated_by' => $actor->id,
        ])->save();
        $this->audit->record($existing ? 'payroll.statutory.updated' : 'payroll.statutory.created', $rule, null,
            $rule->only(['code', 'employee_rate', 'employer_rate', 'is_active', 'verification_note']), $actor, $rule->name);

        return $rule;
    }
}
