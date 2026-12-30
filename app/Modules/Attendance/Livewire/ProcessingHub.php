<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\AttendanceException;
use App\Modules\Attendance\Models\Correction;
use App\Modules\Attendance\Models\ProcessingRun;
use App\Modules\Attendance\Models\Record;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\AttendanceSettings;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Attendance Processing: one page, one tab per step. Every tab keeps its own permission. */
class ProcessingHub extends Component
{
    use AttendancePage, WithPagination;

    /** key => [label, permissions of which one is needed] */
    public const TABS = [
        'overview' => ['Overview', ['attendance.records.view', 'attendance.records.process']],
        'process' => ['Process Attendance', ['attendance.records.process']],
        'exceptions' => ['Exceptions', ['attendance.exceptions.view']],
        'corrections' => ['Corrections', ['attendance.corrections.view']],
        'verification' => ['Verification', ['attendance.verification.verify']],
        'history' => ['Processing History', ['attendance.records.process', 'attendance.records.history']],
    ];

    #[Url]
    public string $tab = '';

    /** @return array<string, string> the tabs this user may open */
    private function tabs(): array
    {
        return array_map(fn (array $t) => $t[0], array_filter(self::TABS, fn (array $t) => auth()->user()->canAny($t[1])));
    }

    public function render(AttendanceSettings $settings, AttendanceAccess $access): View
    {
        $this->allow('attendance.processing.access');
        $user = auth()->user();
        $tabs = $this->tabs();
        $tab = isset($tabs[$this->tab]) ? $this->tab : (string) array_key_first($tabs);
        $runs = fn () => ProcessingRun::query()->with('creator:id,name')
            // Run totals cover the runner's scope, so restricted users only see their own runs.
            ->when(! app(AccessScope::class)->isUnrestricted($user), fn ($q) => $q->where('created_by', $user->id))->latest('id');

        $figures = [];
        if ($tab === 'overview') {
            $records = fn () => Record::query()->visibleTo($user);
            $figures = array_filter([
                'Records awaiting verification' => $user->can('attendance.records.view') ? $records()->where('review_status', '!=', 'verified')->count() : null,
                'Pending records' => $user->can('attendance.records.view') ? $records()->where('classification', 'pending')->count() : null,
                'Open exceptions' => $user->can('attendance.exceptions.view') ? AttendanceException::query()->visibleTo($user)->whereIn('status', AttendanceException::UNRESOLVED)->count() : null,
                'Corrections awaiting approval' => $user->can('attendance.corrections.view') ? Correction::query()->visibleTo($user)->where('status', 'submitted')->count() : null,
                'Source data complete through' => $settings->dataCompleteThrough() ?? 'Not confirmed',
                'Last processing run' => $runs()->first()?->created_at->format('j M Y H:i') ?? 'Never',
            ], fn ($v) => $v !== null);
        }

        return view('modules.attendance.hub', [
            'tabs' => $tabs, 'active' => $tab, 'figures' => $figures,
            'history' => $tab === 'history' ? $runs()->paginate(15) : null,
            'breadcrumbs' => $this->breadcrumbs('Attendance Processing'),
        ])->title('Attendance Processing');
    }
}
