<?php

namespace App\Modules\Reporting\Livewire;

use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Support\PickLists;
use App\Modules\Reporting\Actions\ExportReport;
use App\Modules\Reporting\Support\Report;
use App\Modules\Reporting\Support\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportPage extends Component
{
    use HandlesActions, WithPagination;

    #[Locked]
    public string $report = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $division = '';

    #[Url]
    public string $department = '';

    #[Url]
    public string $employee = '';

    #[Url]
    public string $status = '';

    #[Url(as: 'q')]
    public string $search = '';

    public int $perPage = 50;

    public function mount(string $report = ''): void
    {
        $this->report = $report ?: (string) request()->route('report');
        $this->definition();
        $this->from = $this->date($this->from) ?? today()->startOfMonth()->toDateString();
        $this->to = $this->date($this->to) ?? today()->toDateString();
    }

    public function updated(string $property): void
    {
        $property !== 'paginators.page' && $this->resetPage();
    }

    /** The report, re-authorised on every request. */
    private function definition(): Report
    {
        $report = app(ReportRegistry::class)->get($this->report);
        abort_unless($report !== null, 404);
        abort_unless(auth()->user() && $report->allows(auth()->user()), 403);

        return $report;
    }

    private function date(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
    }

    /** @return array<string, mixed> only the filters the report declares; the period is bounded */
    private function filters(Report $report): array
    {
        $has = fn (string $f) => in_array($f, $report->filters, true);
        $from = CarbonImmutable::parse($this->date($this->from) ?? today()->toDateString());
        $to = CarbonImmutable::parse($this->date($this->to) ?? today()->toDateString());
        $to = $to->lt($from) ? $from : $to->min($from->addDays($report->maxDays - 1));

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'division_id' => $has('division') ? (int) $this->division ?: null : null,
            'department_id' => $has('department') ? (int) $this->department ?: null : null,
            'employee_id' => $has('employee') ? (int) $this->employee ?: null : null,
            'status' => $has('status') && isset($report->statuses[$this->status]) ? $this->status : null,
            'search' => $has('search') ? trim($this->search) : '',
        ];
    }

    public function export(ExportReport $action): ?StreamedResponse
    {
        $report = $this->definition();
        $filters = $this->filters($report);
        [$ok, $csv] = $this->run(fn () => $action->execute(auth()->user(), $report->key, $filters));

        return $ok ? response()->streamDownload(fn () => print ($csv), "{$report->key}-{$filters['from']}-{$filters['to']}.csv", ['Content-Type' => 'text/csv']) : null;
    }

    public function render(): View
    {
        $report = $this->definition();
        $user = auth()->user();
        $filters = $this->filters($report);
        $data = ($report->build)($user, $filters);
        $rows = new LengthAwarePaginator(array_slice($data['rows'], ($this->getPage() - 1) * $this->perPage, $this->perPage), count($data['rows']), $this->perPage, $this->getPage());

        return view('modules.reporting.report', [
            'definition' => $report, 'range' => $filters, 'headers' => $data['headers'], 'rows' => $rows,
            'totals' => $data['totals'] ?? [], 'legend' => $data['legend'] ?? null,
            'divisions' => in_array('division', $report->filters, true) ? PickLists::divisions($user) : [],
            'departments' => in_array('department', $report->filters, true) ? PickLists::departments($user) : [],
            'employees' => in_array('employee', $report->filters, true)
                ? Employee::query()->visibleTo($user)->orderBy('display_name')->limit(2000)->get(['id', 'display_name', 'employee_code'])->mapWithKeys(fn ($e) => [$e->id => $e->label()])->all() : [],
            'canExport' => $user->can($report->exportPermission),
            'breadcrumbs' => Breadcrumbs::for('reports-'.$report->category, [$report->name => null]),
        ])->title($report->name);
    }
}
