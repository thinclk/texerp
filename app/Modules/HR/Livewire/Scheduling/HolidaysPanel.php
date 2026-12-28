<?php

namespace App\Modules\HR\Livewire\Scheduling;

use App\Modules\HR\Actions\AddHolidays;
use App\Modules\HR\Actions\CopyHolidayList;
use App\Modules\HR\Actions\GenerateWeeklyOffs;
use App\Modules\HR\Actions\RemoveHoliday;
use App\Modules\HR\Actions\SaveHoliday;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\HolidayList;
use App\Modules\HR\Models\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Entries of one holiday list, as a list or a month calendar. */
class HolidaysPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $recordId;

    public string $view = 'list';

    public string $month = '';

    public bool $showWeeklyOffs = false;

    public ?string $modal = null;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $recordId): void
    {
        $this->recordId = $recordId;
        $list = $this->list();
        $today = CarbonImmutable::today();
        $this->month = ($today->betweenIncluded($list->starts_on, $list->ends_on) ? $today : CarbonImmutable::parse($list->starts_on->toDateString()))->format('Y-m');
    }

    private function list(): HolidayList
    {
        $list = HolidayList::query()->findOrFail($this->recordId);
        $this->authorize('view', $list);

        return $list;
    }

    private function entry(int $id): Holiday
    {
        return $this->list()->holidays()->findOrFail($id);
    }

    public function step(int $months): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->addMonthsNoOverflow($months)->format('Y-m');
    }

    public function closeModal(): void
    {
        $this->reset('modal', 'form', 'editingId');
        $this->resetErrorBag();
    }

    public function openAdd(?string $date = null): void
    {
        $this->closeModal();
        $this->form = ['date' => $date ?? '', 'description' => '', 'type' => 'public', 'working_calendar_id' => '', 'reason' => ''];
        $this->modal = 'entry';
    }

    public function openEdit(int $id): void
    {
        $h = $this->entry($id);
        $this->closeModal();
        $this->editingId = $h->id;
        $this->form = ['date' => $h->date->toDateString(), 'description' => $h->description, 'type' => $h->type, 'working_calendar_id' => (string) ($h->working_calendar_id ?? ''), 'reason' => ''];
        $this->modal = 'entry';
    }

    public function openBulk(): void
    {
        $this->closeModal();
        $this->form = ['text' => ''];
        $this->modal = 'bulk';
    }

    public function openCopy(): void
    {
        $list = $this->list();
        $this->closeModal();
        $this->form = ['code' => '', 'name' => '', 'starts_on' => $list->ends_on->addDay()->toDateString(), 'ends_on' => $list->ends_on->addYearNoOverflow()->toDateString()];
        $this->modal = 'copy';
    }

    public function saveEntry(SaveHoliday $action): void
    {
        $holiday = $this->editingId ? $this->entry($this->editingId) : null;
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->list(), $this->form, $holiday), 'form', 'Holiday saved.');
        $ok && $this->closeModal();
    }

    public function remove(int $id, RemoveHoliday $action): void
    {
        $this->run(fn () => $action->execute(auth()->user(), $this->entry($id)), '', 'Holiday removed.');
    }

    public function saveBulk(AddHolidays $action): void
    {
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user(), $this->list(), (string) ($this->form['text'] ?? '')), 'form');
        if ($ok) {
            $this->toast('success', "{$count} holiday(s) added.");
            $this->closeModal();
        }
    }

    public function generate(GenerateWeeklyOffs $action): void
    {
        $calendar = WorkingCalendar::query()->where('is_default', true)->first();
        if (! $calendar) {
            $this->toast('error', 'There is no default working calendar yet.');

            return;
        }
        [$ok, $count] = $this->run(fn () => $action->execute(auth()->user(), $this->list(), $calendar));
        $ok && $this->toast('success', "{$count} weekly off(s) added.");
    }

    public function saveCopy(CopyHolidayList $action): void
    {
        [$ok, $list] = $this->run(fn () => $action->execute(auth()->user(), $this->list(), $this->form), 'form');
        if ($ok) {
            session()->flash('success', 'Holiday list created with its weekly offs. Add its holidays next.');
            $this->redirect(route('hr.holiday-lists.show', $list->id));
        }
    }

    public function render(): View
    {
        $list = $this->list();
        $user = auth()->user();
        $all = $list->holidays()->with('calendar')->get();
        $start = CarbonImmutable::parse($this->month.'-01');
        $days = [];
        for ($day = $start->startOfWeek(); $day <= $start->endOfMonth()->endOfWeek(); $day = $day->addDay()) {
            $days[] = $day;
        }

        return view('modules.hr.scheduling.holidays', [
            'list' => $list,
            'entries' => $this->showWeeklyOffs ? $all : $all->where('type', '!=', 'weekly_off'),
            'byDate' => $all->groupBy(fn ($h) => $h->date->toDateString()),
            'total' => $all->count(),
            'days' => $days,
            'monthStart' => $start,
            'canUpdate' => $user->can('update', $list) && $list->is_active,
            'canCopy' => $user->can('create', HolidayList::class),
            'calendars' => WorkingCalendar::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
