<?php

namespace App\Modules\HR\Livewire\Scheduling;

use App\Modules\HR\Actions\SaveShiftBreaks;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\ShiftType;
use App\Modules\HR\Support\ShiftMath;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Breaks and calculated durations of one shift type. */
class BreaksPanel extends Component
{
    use HandlesActions;

    #[Locked]
    public int $recordId;

    /** @var list<array<string, mixed>> */
    public array $breaks = [];

    public function mount(int $recordId): void
    {
        $this->recordId = $recordId;
        $this->load();
    }

    private function type(): ShiftType
    {
        $type = ShiftType::query()->findOrFail($this->recordId);
        $this->authorize('view', $type);

        return $type;
    }

    private function load(): void
    {
        $this->breaks = $this->type()->breaks()->get()->map(fn ($b) => [
            'name' => $b->name, 'sequence' => $b->sequence, 'duration_minutes' => $b->duration_minutes,
            'start_time' => $b->start_time ? substr($b->start_time, 0, 5) : '', 'end_time' => $b->end_time ? substr($b->end_time, 0, 5) : '',
            'is_paid' => $b->is_paid, 'is_active' => $b->is_active,
        ])->all();
    }

    public function add(): void
    {
        count($this->breaks) < 10 && $this->breaks[] = ['name' => '', 'sequence' => (int) collect($this->breaks)->max('sequence') + 1, 'duration_minutes' => '', 'start_time' => '', 'end_time' => '', 'is_paid' => true, 'is_active' => true];
    }

    public function remove(int $i): void
    {
        unset($this->breaks[$i]);
        $this->breaks = array_values($this->breaks);
    }

    public function save(SaveShiftBreaks $action): void
    {
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $this->type(), $this->breaks), '', 'Breaks saved.');
        $ok && $this->load();
    }

    public function render(): View
    {
        $type = $this->type();

        return view('modules.hr.scheduling.breaks', [
            'canUpdate' => auth()->user()->can('update', $type),
            'overnight' => $type->isOvernight(),
            'summary' => ShiftMath::summary($type->start_time, $type->end_time, $type->breaks()->where('is_active', true)->get()->toArray()),
        ]);
    }
}
