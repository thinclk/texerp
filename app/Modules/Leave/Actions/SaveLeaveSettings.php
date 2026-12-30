<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Leave\Models\LeaveTransaction;
use App\Modules\Leave\Services\LeaveSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveLeaveSettings
{
    public function __construct(private readonly LeaveSettings $settings, private readonly AuditLogger $audit) {}

    /** @param  array{yearStart: string, selfApproval: bool}  $input */
    public function execute(User $actor, array $input): void
    {
        Gate::forUser($actor)->authorize('leave.settings.update');
        $v = Validator::make($input, ['yearStart' => ['required', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|1\d|2[0-8])$/'], 'selfApproval' => ['boolean']],
            ['yearStart.regex' => 'Use month and day, for example 01-01 or 04-01.'])->validate();
        if ($v['yearStart'] !== $this->settings->yearStart() && LeaveTransaction::query()->exists()) {
            throw ValidationException::withMessages(['yearStart' => 'Balances already exist; the leave year can no longer be moved.']);
        }
        $old = ['year_start' => $this->settings->yearStart(), 'self_approval' => $this->settings->allowsSelfApproval()];
        $this->settings->put(LeaveSettings::YEAR_START, $v['yearStart']);
        $this->settings->put(LeaveSettings::SELF_APPROVAL, $v['selfApproval'] ? '1' : '0');
        $this->audit->record('leave.settings.updated', null, $old, ['year_start' => $v['yearStart'], 'self_approval' => (bool) $v['selfApproval']], $actor, 'Leave settings');
    }
}
