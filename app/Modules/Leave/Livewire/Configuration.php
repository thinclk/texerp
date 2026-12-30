<?php

namespace App\Modules\Leave\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\Leave\Actions\SaveLeaveSettings;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Configuration extends Component
{
    use HandlesActions;

    public string $yearStart = '';

    public bool $selfApproval = false;

    public function mount(LeaveSettings $settings): void
    {
        abort_unless((bool) auth()->user()?->can('leave.settings.view'), 403);
        $this->yearStart = $settings->yearStart();
        $this->selfApproval = $settings->allowsSelfApproval();
    }

    public function save(SaveLeaveSettings $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), ['yearStart' => $this->yearStart, 'selfApproval' => $this->selfApproval]), '', 'Leave settings saved.');
    }

    public function render(): View
    {
        abort_unless((bool) auth()->user()?->can('leave.settings.view'), 403);

        return view('modules.leave.configuration', [
            'types' => auth()->user()->can('leave.types.view') ? LeaveType::query()->orderBy('name')->get() : null,
            'canUpdate' => auth()->user()->can('leave.settings.update'),
            'breadcrumbs' => Breadcrumbs::for('hr-leave', ['Leave Configuration' => null]),
        ])->title('Leave Configuration');
    }
}
