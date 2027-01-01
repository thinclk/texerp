<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Payroll\Models\SalaryStructure;
use App\Modules\Payroll\Models\StructureLine;
use App\Modules\Payroll\Support\Formula;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** A structure and its component lines. Formulas and percentage bases are checked here, before payroll ever uses them. */
class SaveSalaryStructure
{
    public const VARIABLES = ['BASE', 'PERIOD_DAYS', 'EMPLOYED_DAYS', 'WORKED_DAYS', 'ABSENT_DAYS', 'UNPAID_DAYS', 'PAID_LEAVE_DAYS', 'PAYABLE_HOURS', 'OT_HOURS', 'BASIC'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $input */
    public function execute(User $actor, array $input, ?SalaryStructure $existing = null): SalaryStructure
    {
        Gate::forUser($actor)->authorize('payroll.structures.update');
        $blank = fn ($v) => $v === '' ? null : $v;
        $input = array_map($blank, $input);
        $input['lines'] = array_values(array_map(fn ($l) => array_map($blank, $l), $input['lines'] ?? []));
        $v = Validator::make($input, [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('hr_salary_structures', 'code')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150', Rule::unique('hr_salary_structures', 'name')->ignore($existing?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['boolean'],
            'lines' => ['array', 'max:40'],
            'lines.*.salary_component_id' => ['required', 'integer', 'distinct', Rule::exists('hr_salary_components', 'id')],
            'lines.*.method' => ['required', Rule::in(array_keys(StructureLine::METHODS))],
            'lines.*.value' => ['nullable', 'required_unless:lines.*.method,formula', 'numeric', 'min:0', 'decimal:0,4'],
            'lines.*.base_codes' => ['nullable', 'required_if:lines.*.method,percent', 'string', 'max:255'],
            'lines.*.formula' => ['nullable', 'required_if:lines.*.method,formula', 'string', 'max:500'],
            'lines.*.max_absent_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'lines.*.sequence' => ['nullable', 'integer', 'min:0', 'max:999'],
        ])->validate();

        // Each line may use the named values and the codes of lines that are calculated before it.
        $lines = collect($v['lines'] ?? [])->map(fn ($l, $i) => $l + ['sequence' => ($i + 1) * 10, 'index' => $i])->sortBy([['sequence', 'asc'], ['index', 'asc']])->values();
        $names = self::VARIABLES;
        foreach ($lines as $l) {
            $component = SalaryComponent::query()->findOrFail($l['salary_component_id']);
            if ($component->is_basic) {
                throw ValidationException::withMessages(["lines.{$l['index']}.salary_component_id" => 'Basic salary is the base amount of the employee, not a structure line.']);
            }
            try {
                if ($l['method'] === 'formula') {
                    Formula::validate($l['formula'], $names);
                } elseif ($l['method'] === 'percent') {
                    foreach (array_filter(array_map(trim(...), explode(',', strtoupper($l['base_codes'])))) as $code) {
                        in_array($code, $names, true) || throw new InvalidArgumentException("{$code} is not calculated before {$component->code}.");
                    }
                }
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(["lines.{$l['index']}.".($l['method'] === 'formula' ? 'formula' : 'base_codes') => $e->getMessage()]);
            }
            $names[] = $component->code;
        }

        return DB::transaction(function () use ($actor, $v, $lines, $existing) {
            $structure = $existing ?? new SalaryStructure;
            $structure->fill(collect($v)->only(['code', 'name', 'description', 'effective_from', 'effective_to'])->all() + ['is_active' => $v['is_active'] ?? true])->save();
            $structure->lines()->delete();
            foreach ($lines as $l) {
                $structure->lines()->create([
                    'salary_component_id' => $l['salary_component_id'], 'method' => $l['method'], 'sequence' => $l['sequence'], 'max_absent_days' => $l['max_absent_days'] ?? null,
                    'value' => $l['method'] === 'formula' ? null : $l['value'],
                    'base_codes' => $l['method'] === 'percent' ? strtoupper($l['base_codes']) : null,
                    'formula' => $l['method'] === 'formula' ? strtoupper($l['formula']) : null,
                ]);
            }
            $this->audit->record($existing ? 'payroll.structure.updated' : 'payroll.structure.created', $structure, null, ['code' => $structure->code, 'lines' => $lines->count()], $actor, $structure->name);

            return $structure;
        });
    }
}
