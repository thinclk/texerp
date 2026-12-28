<?php

namespace App\Modules\Core\Actions\Settings;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class UpdateSystemSettings
{
    public function __construct(private readonly Settings $settings, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, int|string>  $values  setting name => new value
     * @return array<string, int> the values that actually changed
     */
    public function execute(User $actor, array $values): array
    {
        if (! $actor->can('core.settings.update')) {
            throw new AuthorizationException('You are not allowed to change system settings.');
        }

        $rules = [];
        foreach (Settings::DEFINITIONS as $name => $d) {
            $rules[$name] = ['sometimes', 'required', 'integer', "min:{$d['min']}", "max:{$d['max']}"];
        }
        $clean = Validator::make(array_intersect_key($values, Settings::DEFINITIONS), $rules)->validate();

        return DB::transaction(function () use ($actor, $clean) {
            $old = $new = [];
            foreach ($clean as $name => $value) {
                $before = $this->settings->get($name);
                if ($before !== (int) $value) {
                    $this->settings->put($name, (int) $value);
                    $old[$name] = $before;
                    $new[$name] = (int) $value;
                }
            }
            if ($new !== []) {
                $this->audit->record('settings.updated', null, $old, $new, $actor, 'System settings');
            }

            return $new;
        });
    }
}
