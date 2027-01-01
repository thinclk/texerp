<?php

namespace App\Modules\Payroll\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Payroll\Services\PayrollSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SavePayrollSettings
{
    public function __construct(private readonly PayrollSettings $settings, private readonly AuditLogger $audit) {}

    /** @param  array<string, ?string>  $input */
    public function execute(User $actor, array $input): void
    {
        Gate::forUser($actor)->authorize('payroll.settings.update');
        $rules = [];
        foreach (PayrollSettings::FIELDS as $name => [, , $options]) {
            $rules[$name] = $options ? ['nullable', Rule::in(array_map(strval(...), array_keys($options)))] : ['nullable', 'numeric', 'gt:0', 'max:744'];
        }
        $rules['cycle_start_day'] = ['nullable', 'integer', 'min:1', 'max:28'];
        $rules['fixed_days'] = ['nullable', 'required_if:proration_basis,fixed_days', 'numeric', 'gt:0', 'max:31'];
        $rules['hours_per_day'] = ['nullable', 'numeric', 'gt:0', 'max:24'];
        $v = Validator::make(array_map(fn ($x) => $x === '' ? null : $x, $input), $rules)->validate();

        $old = $this->settings->all();
        foreach (array_keys(PayrollSettings::FIELDS) as $name) {
            $this->settings->put($name, isset($v[$name]) ? (string) $v[$name] : null);
        }
        $this->audit->record('payroll.settings.updated', null, $old, $this->settings->all(), $actor, 'Payroll settings');
    }
}
