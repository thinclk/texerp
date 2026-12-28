<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Actions\Settings\UpdateSystemSettings;
use App\Modules\Core\Livewire\Concerns\InteractsWithActions;
use App\Modules\Core\Services\Settings;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Editable application settings (the `settings` table: id, name, value) plus a read-only
 * overview that says where every other value comes from.
 */
#[Title('System Settings')]
class Index extends Component
{
    use InteractsWithActions;

    /** @var array<string, int|string> */
    public array $values = [];

    public function mount(Settings $settings): void
    {
        abort_unless(auth()->user()->can('core.settings.view'), 403);
        foreach (array_keys(Settings::DEFINITIONS) as $name) {
            $this->values[$name] = $settings->get($name);
        }
    }

    public function save(UpdateSystemSettings $action, Settings $settings): void
    {
        $this->resetErrorBag();
        try {
            [$ok, $changed] = $this->attempt(fn () => $action->execute(auth()->user(), $this->values));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $name => $messages) {
                $this->addError('values.'.$name, $messages[0]);
            }
            $this->warnInvalid($e->errors());

            return;
        }
        if ($ok) {
            $this->toast('success', $changed === [] ? 'Nothing changed.' : 'Settings saved.');
        }
    }

    public function render(Settings $settings): View
    {
        $company = app(CompanySettings::class);
        $fy = $company->financialYearRule();
        $start = $fy->yearFor(now());

        $editable = [];
        foreach (Settings::DEFINITIONS as $name => $d) {
            $editable[$name] = $d + ['customised' => $settings->isCustomised($name), 'default' => (int) config($d['config'])];
        }

        return view('modules.core.settings.index', [
            'editable' => $editable,
            'canUpdate' => auth()->user()->can('core.settings.update'),
            // [label, value, where it comes from]
            'rows' => [
                ['Company', $company->name(), 'Company record (Organisation › Company)'],
                ['Abbreviation', $company->abbreviation(), 'Company record'],
                ['Base currency', $company->currency(), 'Company record'],
                ['Financial-year rule', $fy->startOf($start)->format('j F').' – '.$fy->endOf($start)->format('j F'), 'Company record'],
                ['Time zone (company)', $company->timezone(), 'Company record'],
                ['Time zone (application)', config('app.timezone'), 'Environment file (APP_TIMEZONE)'],
                ['Default language', config('app.locale'), 'Environment file (APP_LOCALE)'],
                ['Application version', config('tex.version'), 'Configuration file (config/tex.php)'],
                ['Email password recovery', config('tex.auth.email_recovery') ? 'Enabled' : 'Disabled (administrator-assisted reset)', 'Environment file (TEX_EMAIL_RECOVERY); stays off until mail is verified'],
            ],
        ]);
    }
}
