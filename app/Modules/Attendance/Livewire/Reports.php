<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ExportAttendanceReport;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Services\AttendanceReports;
use App\Modules\HR\Support\PickLists;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Reports extends Component
{
    use AttendancePage;

    private const ON_SCREEN = 500;

    #[Url]
    public string $type = 'daily';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $division = '';

    #[Url]
    public string $department = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $this->allow('attendance.reports.view');
        $this->from = $this->isDate($this->from) ? $this->from : today()->startOfMonth()->toDateString();
        $this->to = $this->isDate($this->to) ? $this->to : today()->toDateString();
    }

    /** @return array<string, string> at most 92 days, so a report stays bounded */
    private function filters(): array
    {
        $from = CarbonImmutable::parse($this->isDate($this->from) ? $this->from : today()->toDateString());
        $to = CarbonImmutable::parse($this->isDate($this->to) ? $this->to : today()->toDateString());
        $to = $to->lt($from) ? $from : $to->min($from->addDays($this->type === 'matrix' ? 30 : 91));

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'division_id' => $this->division, 'department_id' => $this->department, 'search' => $this->search];
    }

    public function export(ExportAttendanceReport $action): ?StreamedResponse
    {
        $filters = $this->filters();
        $type = $this->type;
        [$ok, $csv] = $this->run(fn () => $action->execute(auth()->user(), $type, $filters));

        return $ok ? response()->streamDownload(fn () => print ($csv), "attendance-{$type}-{$filters['from']}-{$filters['to']}.csv", ['Content-Type' => 'text/csv']) : null;
    }

    public function render(AttendanceReports $reports): View
    {
        $this->allow('attendance.reports.view');
        $user = auth()->user();
        $type = isset(AttendanceReports::TYPES[$this->type]) ? $this->type : 'daily';
        $filters = $this->filters();
        $report = $reports->build($user, $type, $filters);

        return view('modules.attendance.reports', [
            'types' => AttendanceReports::TYPES,
            'headers' => $report['headers'],
            'rows' => array_slice($report['rows'], 0, self::ON_SCREEN),
            'total' => count($report['rows']),
            'legend' => $type === 'matrix' ? AttendanceReports::MATRIX_LEGEND : null,
            'range' => $filters,
            'divisions' => PickLists::divisions($user),
            'departments' => PickLists::departments($user),
            'canExport' => $user->can('attendance.reports.export'),
            'breadcrumbs' => $this->breadcrumbs('Attendance Reports'),
        ])->title('Attendance Reports');
    }
}
