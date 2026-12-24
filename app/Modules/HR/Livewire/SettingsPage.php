<?php

namespace App\Modules\HR\Livewire;

use App\Modules\HR\Actions\SaveHrSettings;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Services\HrSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SettingsPage extends Component
{
    use HandlesActions;

    /** @var array<string, string> */
    public array $values = [];

    public function mount(HrSettings $settings): void
    {
        abort_unless(auth()->user()->can('hr.settings.view'), 403);
        foreach (HrSettings::DEFINITIONS as $name => $d) {
            $this->values[$name] = (string) $settings->get($name);
        }
    }

    public function save(SaveHrSettings $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->values), 'values', 'HR settings saved.');
    }

    public function render(): View
    {
        return view('modules.hr.settings', ['definitions' => HrSettings::DEFINITIONS, 'canEdit' => auth()->user()->can('hr.settings.update')])->title('HR Settings');
    }
}
