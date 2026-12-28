<?php

namespace App\Modules\HR\Livewire;

use App\Modules\HR\Actions\SaveNumberingSeries;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class NumberingSeriesPage extends Component
{
    use HandlesActions;

    /** @var array<string, array{prefix: string, digits: string, next_number: string}> */
    public array $series = [];

    public function mount(NumberingService $numbering, CompanySettings $companies): void
    {
        abort_unless(auth()->user()->can('hr.numbering.view'), 403);
        $company = $companies->requireCurrent();
        foreach (SeriesKey::cases() as $key) {
            $s = $numbering->series($company, $key);
            $this->series[$key->value] = ['prefix' => $s->prefix, 'digits' => (string) $s->digits, 'next_number' => (string) $s->next_number];
        }
    }

    public function save(string $key, SaveNumberingSeries $action): void
    {
        $enum = SeriesKey::tryFrom($key) ?? abort(404);
        [$ok, $s] = $this->run(fn () => $action->execute(auth()->user(), $enum, $this->series[$key]), "series.{$key}", $enum->label().' saved.');
        $ok && $this->series[$key] = ['prefix' => $s->prefix, 'digits' => (string) $s->digits, 'next_number' => (string) $s->next_number];
    }

    public function render(NumberingService $numbering, CompanySettings $companies): View
    {
        $company = $companies->requireCurrent();
        $rows = [];
        foreach (SeriesKey::cases() as $key) {
            $s = $numbering->series($company, $key);
            $rows[$key->value] = ['key' => $key, 'next' => $numbering->peek($company, $key), 'example' => $s->format($s->next_number)];
        }

        return view('modules.hr.numbering', ['rows' => $rows, 'canEdit' => auth()->user()->can('hr.numbering.update')])->title('Numbering Series');
    }
}
