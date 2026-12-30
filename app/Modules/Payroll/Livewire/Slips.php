<?php

namespace App\Modules\Payroll\Livewire;

use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\Slip;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;

class Slips extends PayrollPage
{
    protected const PERMISSION = 'payroll.slips.view';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $month = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $term = trim($this->search);
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : null;

        return view('modules.payroll.slips', [
            'page' => Slip::query()->visibleTo(auth()->user())->with('employee:id,display_name,employee_code')
                ->when($term !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->search($term)->select('hr_employees.id')))
                ->when($month, fn ($q) => $q->whereYear('period_end', substr($month, 0, 4))->whereMonth('period_end', substr($month, 5, 2)))
                ->orderByDesc('period_start')->orderBy('employee_id')->paginate(25),
            'breadcrumbs' => $this->crumbs(['Salary Slips' => null]),
        ])->title('Salary Slips');
    }
}
