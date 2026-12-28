<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Services\HrSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SaveHrSettings
{
    public function __construct(private readonly AuditLogger $audit, private readonly HrSettings $settings, private readonly EmployeeAccess $access) {}

    /** @param  array<string, int|string>  $input name => value */
    public function execute(User $actor, array $input): void
    {
        $this->access->ensure($actor, 'hr.settings.update');
        $rules = [];
        foreach (HrSettings::DEFINITIONS as $name => $d) {
            $rules[$name] = ['required', 'integer', "between:{$d['min']},{$d['max']}"];
        }
        $v = Validator::make($input, $rules)->validate();

        DB::transaction(function () use ($actor, $v) {
            $old = $new = [];
            foreach ($v as $name => $value) {
                if ($this->settings->get($name) !== (int) $value) {
                    $old[$name] = $this->settings->get($name);
                    $new[$name] = (int) $value;
                }
                $this->settings->put($name, (int) $value);
            }
            if ($new !== []) {
                $this->audit->record('hr.settings.updated', null, $old, $new, $actor, 'HR settings');
            }
        });
    }
}
