<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Services\AttendanceDashboard;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Dashboard extends Component
{
    use AttendancePage;

    #[Url]
    public string $date = '';

    #[Url]
    public string $division = '';

    #[Url]
    public string $department = '';

    public function mount(): void
    {
        $this->allow('attendance.dashboard.view');
        $this->date = $this->isDate($this->date) ? $this->date : today()->toDateString();
    }

    public function render(AttendanceDashboard $dashboard): View
    {
        $this->allow('attendance.dashboard.view');
        $user = auth()->user();
        $date = $this->isDate($this->date) ? $this->date : today()->toDateString();

        return view('modules.attendance.dashboard', [
            'f' => $dashboard->figures($user, $date, (int) $this->division ?: null, (int) $this->department ?: null),
            'day' => $date,
            'divisions' => PickLists::divisions($user),
            'departments' => PickLists::departments($user),
            'breadcrumbs' => $this->breadcrumbs('Attendance Dashboard'),
        ])->title('Attendance Dashboard');
    }
}
