<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\EndDeviceMapping;
use App\Modules\Attendance\Actions\SaveDeviceMapping;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Device;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** Employee identifiers of one device (shown under the device record). Only employees in the viewer's scope appear. */
class DeviceMappingsPanel extends Component
{
    use AttendancePage, WithPagination;

    #[Locked]
    public int $recordId;

    /** @var array<string, mixed> */
    public array $form = ['employee_id' => '', 'identifier' => '', 'effective_from' => ''];

    public function mount(int $recordId): void
    {
        $this->recordId = $recordId;
        $this->device();
    }

    private function device(): Device
    {
        $device = Device::query()->findOrFail($this->recordId);
        $this->authorize('view', $device);

        return $device;
    }

    public function add(SaveDeviceMapping $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->device(), $this->form), 'form', 'Identifier mapped.');
        $ok && $this->reset('form');
    }

    public function end(int $id, EndDeviceMapping $action): void
    {
        $device = $this->device();
        $this->run(fn () => $action->execute(auth()->user(), $device, $device->mappings()->findOrFail($id)), '', 'Mapping ended.');
    }

    public function render(): View
    {
        $device = $this->device();
        $user = auth()->user();
        $canMap = $user->can('map', $device);

        return view('modules.attendance.device-mappings', [
            'page' => $device->mappings()->with('employee:id,display_name,employee_code')
                ->whereIn('employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'))
                ->orderByDesc('is_active')->orderBy('identifier')->paginate(15, pageName: 'mappings'),
            'canMap' => $canMap,
            'employees' => $canMap ? PickLists::managers($user) : [],
        ]);
    }
}
