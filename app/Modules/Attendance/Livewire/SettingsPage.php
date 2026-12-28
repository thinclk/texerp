<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\SaveAttendanceSettings;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Services\AttendanceSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class SettingsPage extends Component
{
    use AttendancePage;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(AttendanceSettings $settings): void
    {
        $this->allow('attendance.settings.view');
        $this->form = [
            'allow_self_approval' => $settings->allowsSelfApproval(),
            'data_complete_through' => (string) $settings->dataCompleteThrough(),
            'duplicate_window_seconds' => (string) $settings->duplicateSeconds(),
        ];
    }

    public function save(SaveAttendanceSettings $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->form), 'form', 'Settings saved.');
    }

    public function render(): View
    {
        $this->allow('attendance.settings.view');

        return view('modules.attendance.settings', [
            'canUpdate' => auth()->user()->can('attendance.settings.update'),
            'breadcrumbs' => $this->breadcrumbs('Attendance Settings', 'hr-config'),
        ])->title('Attendance Settings');
    }
}
