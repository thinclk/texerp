<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Support\FinancialYear;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Read-only view of the application defaults (config/tex.php). Editable,
 * database-backed settings arrive with the settings store (see DECISIONS D-007);
 * until then there is nothing to update, so no `core.settings.update` permission exists.
 */
#[Title('System Settings')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()->can('core.settings.view'), 403);
    }

    public function render(): View
    {
        $fy = FinancialYear::fromConfig();
        $start = $fy->yearFor(now());

        return view('modules.core.settings.index', [
            'rows' => [
                'Company' => config('tex.company.name'),
                'Abbreviation' => config('tex.company.abbreviation'),
                'Currency' => config('tex.currency.code'),
                'Current financial year' => $fy->label($start).' ('.$fy->startOf($start)->format('j M Y').' – '.$fy->endOf($start)->format('j M Y').')',
                'Time zone' => config('app.timezone'),
                'Default locale' => config('app.locale'),
                'Application version' => config('tex.version'),
                'Email password recovery' => config('tex.auth.email_recovery') ? 'Enabled' : 'Disabled (administrator-assisted reset)',
                'Sign-in attempts before lockout' => config('tex.auth.max_login_attempts').' per '.config('tex.auth.lockout_seconds').' seconds',
            ],
        ]);
    }
}
