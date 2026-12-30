<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Models\PayrollInput;
use App\Modules\Payroll\Models\Slip;
use App\Modules\Payroll\Models\SlipLine;
use App\Modules\Payroll\Models\StatutoryRule;
use App\Modules\Payroll\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Payroll workspace. Amounts need payroll.slips.view, progress and readiness payroll.runs.view, loans
 * payroll.loans.view; everything is limited to the viewer's scope. The period shown is the latest one with a
 * slip, and draft figures are always labelled as draft.
 */
class PayrollDashboard
{
    private const TREND_PERIODS = 6;

    /** Settings without which some slips are blocked. */
    private const DECISIONS = ['proration_basis', 'ot_divisor_hours', 'hours_per_day', 'late_deduction', 'statutory_contributions', 'income_tax'];

    public function __construct(private readonly PayrollSettings $settings) {}

    /** @return list<array<string, mixed>> */
    public function stats(User $user): array
    {
        if (! $user->can('payroll.slips.view')) {
            return [];
        }
        $slips = $this->periodSlips($user);
        $final = $slips->where('status', 'finalised');
        $draft = $slips->where('status', 'draft');
        $label = $slips->isEmpty() ? null : $slips->first()->period_end->format('M Y');

        return collect(['gross' => 'Gross salary', 'deductions' => 'Employee deductions', 'net' => 'Net salary', 'employer' => 'Employer contributions',
            'cost' => 'Total employer labour cost', 'overtime' => 'Overtime earnings'])->map(function (string $title, string $column) use ($slips, $final, $draft, $label) {
                [$value, $hint] = match (true) {
                    $slips->isEmpty() => ['—', 'No payroll generated yet'],
                    $draft->isEmpty() => [$this->sum($final, $column), "{$label} · finalised"],
                    $final->isEmpty() => [$this->sum($draft, $column), "{$label} · DRAFT, not finalised"],
                    default => [$this->sum($final, $column), "{$label} · finalised. Draft not included: ".$this->money($this->sum($draft, $column))],
                };

                return ['label' => $title, 'value' => $value === '—' ? $value : $this->money($value), 'hint' => $hint, 'route' => 'payroll.slips.index'];
            })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function charts(User $user): array
    {
        return [...$this->amountCharts($user), ...$this->progress($user), ...$this->issues($user), ...$this->loans($user)];
    }

    /** @return list<array<string, mixed>> */
    public function readiness(User $user): array
    {
        if (! $user->can('payroll.settings.view')) {
            return [];
        }
        $missing = $this->undecided();
        $rules = StatutoryRule::query()->where('is_active', true)->count();

        return [['type' => 'list', 'title' => 'Setup readiness', 'items' => [
            ['label' => 'Payroll calculation decisions', 'route' => 'payroll.configuration', 'tone' => $missing ? 'warning' : 'success',
                'value' => $missing ? count($missing).' undecided' : 'Ready'],
            ['label' => 'Active statutory contribution and tax rules', 'route' => 'payroll.configuration', 'tone' => 'context', 'value' => $rules],
        ]]];
    }

    /** @return list<array<string, mixed>> */
    private function amountCharts(User $user): array
    {
        if (! $user->can('payroll.slips.view')) {
            return [];
        }
        $slips = $this->periodSlips($user);
        $state = $slips->contains('status', 'draft') ? 'includes DRAFT figures' : 'finalised';
        $title = fn (string $name) => $slips->isEmpty() ? $name : "{$name} · {$slips->first()->period_end->format('M Y')}, {$state}";
        $names = BusinessDivision::query()->pluck('name', 'id');

        $divisions = $slips->flatMap->allocations->groupBy('division_id')->map(function (Collection $parts, $id) use ($names) {
            $amount = $this->sum($parts, 'amount');

            return ['label' => $names[$id] ?? '—', 'value' => (float) $amount, 'display' => $this->money($amount)];
        })->sortBy('label')->values()->all();

        $components = SlipLine::query()->whereIn('slip_id', $slips->pluck('id'))->where('category', '!=', 'information')->get()
            ->groupBy(fn (SlipLine $l) => $l->category.'|'.$l->code)->sortKeys()
            ->map(fn (Collection $g) => [$g->first()->name, ucfirst($g->first()->category), $this->money($this->sum($g, 'amount'))])->values()->all();

        $trend = $this->slips($user)->where('status', 'finalised')->whereDate('period_end', '>=', today()->startOfMonth()->subMonths(self::TREND_PERIODS))
            ->orderBy('period_end')->get(['id', 'period_end', 'gross', 'net', 'cost'])->groupBy(fn (Slip $s) => $s->period_end->format('Y-m'))
            ->map(fn (Collection $g) => ['label' => $g->first()->period_end->format('M y'),
                'values' => [(float) $this->sum($g, 'gross'), (float) $this->sum($g, 'net'), (float) $this->sum($g, 'cost')]])->values()->all();

        return [
            ['type' => 'bars', 'title' => $title('Payroll cost by division'), 'items' => $divisions, 'empty' => 'No payroll generated yet.'],
            ['type' => 'line', 'title' => 'Monthly payroll trend, finalised only', 'points' => $trend, 'empty' => 'No payroll has been finalised yet.',
                'series' => [['name' => 'Gross', 'tone' => 'series-1'], ['name' => 'Net', 'tone' => 'series-2'], ['name' => 'Employer cost', 'tone' => 'series-3']]],
            ['type' => 'table', 'title' => $title('Component breakdown'), 'columns' => ['Component', 'Type', 'Amount'], 'rows' => $components, 'empty' => 'No payroll generated yet.'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function progress(User $user): array
    {
        if (! $user->can('payroll.runs.view')) {
            return [];
        }
        [$start, $end] = $this->period($user);
        $slips = $this->slips($user)->whereDate('period_start', $start)->get(['id', 'employee_id', 'status', 'blockers', 'paid_at']);
        $payable = $this->payable($user, $start, $end)->count();
        $missing = max(0, $payable - $slips->count());
        $blocked = $slips->where('status', 'draft')->filter(fn (Slip $s) => $s->blockers)->count();
        $row = fn (string $label, int $value, string $tone) => ['label' => $label, 'value' => $value, 'tone' => $tone, 'route' => 'payroll.runs.index'];

        return [['type' => 'list', 'title' => 'Processing progress · '.$end->format('M Y'), 'items' => [
            $row('Employees to pay', $payable, 'context'),
            $row('Without a slip', $missing, $missing ? 'warning' : 'success'),
            $row('Draft slips ready to finalise', $slips->where('status', 'draft')->count() - $blocked, 'context'),
            $row('Draft slips blocked', $blocked, $blocked ? 'danger' : 'success'),
            $row('Finalised slips', $slips->where('status', 'finalised')->count(), 'success'),
            $row('Paid', $slips->whereNotNull('paid_at')->count(), 'success'),
        ]]];
    }

    /** @return list<array<string, mixed>> */
    private function issues(User $user): array
    {
        if (! $user->can('payroll.runs.view')) {
            return [];
        }
        [$start, $end] = $this->period($user);
        $ids = $this->payable($user, $start, $end)->pluck('hr_employees.id');
        $items = [];
        $item = function (string $label, int $count, ?string $route) use (&$items) {
            $items[] = ['label' => $label, 'value' => $count, 'route' => $route, 'tone' => $count ? 'warning' : 'success'];
        };

        $item('Employees without a salary assignment', $ids->diff(CompensationAssignment::query()->whereIn('employee_id', $ids)
            ->whereDate('effective_from', '<=', $end)->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start))->pluck('employee_id'))->count(),
            $user->can('hr.employees.view') ? 'hr.employees.index' : null);
        $item('EPF status not recorded', Employee::query()->whereIn('id', $ids)->whereDoesntHave('epf')->count(), $user->can('hr.employees.view') ? 'hr.employees.index' : null);
        $item('Attendance days not verified in the period', Record::query()->visibleTo($user)->whereIn('employee_id', $ids)->where('review_status', '!=', 'verified')
            ->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->count(), $user->can('attendance.records.view') ? 'attendance.records.index' : null);
        $item('Overtime waiting for a decision', OvertimeClaim::query()->visibleTo($user)->whereIn('status', ['detected', 'reviewed', 'submitted'])
            ->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->count(), $user->can('overtime.claims.view') ? 'overtime.claims.index' : null);
        $item('Manual earnings or deductions waiting', PayrollInput::query()->whereIn('employee_id', $ids)->where('status', 'pending')
            ->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->count(), 'payroll.runs.index');
        // Left out of generation altogether, so no slip would show the problem.
        $item('Left out: not active and no last working date', Employee::query()->visibleTo($user)->where('status', '!=', EmploymentStatus::Active->value)
            ->whereNull('last_working_date')->whereDate('date_of_joining', '<=', $end)->count(), $user->can('hr.employees.view') ? 'hr.employees.index' : null);
        $item('Payroll decisions not made', count($this->undecided()), $user->can('payroll.settings.view') ? 'payroll.configuration' : null);

        return [['type' => 'list', 'title' => 'Payroll readiness · '.$end->format('M Y'), 'items' => $items]];
    }

    /** @return list<array<string, mixed>> */
    private function loans(User $user): array
    {
        if (! $user->can('payroll.loans.view')) {
            return [];
        }
        $rows = Loan::query()->where('status', 'active')->whereIn('employee_id', Employee::query()->visibleTo($user)->select('hr_employees.id'))
            ->withSum('entries', 'amount')->get()->groupBy('type')->map(function (Collection $loans, string $type) {
                $balance = Money::add(...$loans->map(fn (Loan $l) => Money::sub(Money::of($l->principal), Money::of((string) ($l->entries_sum_amount ?? '0'))))->values()->all());

                return [Loan::TYPES[$type], $loans->count(), $this->money(Money::round($balance))];
            })->values()->all();

        return [['type' => 'table', 'title' => 'Outstanding advances and loans', 'columns' => ['Type', 'Open', 'Balance'], 'rows' => $rows, 'empty' => 'Nothing outstanding.']];
    }

    /** @return list<string> */
    private function undecided(): array
    {
        $settings = $this->settings->all();

        return array_values(array_filter(self::DECISIONS, fn (string $name) => $settings[$name] === null));
    }

    /** The period of the latest live slip, else last month. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(User $user): array
    {
        $latest = $this->slips($user)->orderByDesc('period_end')->first(['id', 'period_start', 'period_end']);

        return $latest
            ? [CarbonImmutable::parse($latest->period_start->toDateString()), CarbonImmutable::parse($latest->period_end->toDateString())]
            : $this->settings->period(today()->subMonthNoOverflow()->format('Y-m'));
    }

    /** Who payroll generation would pick up for the period. */
    private function payable(User $user, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Employee::query()->visibleTo($user)->whereDate('date_of_joining', '<=', $end)
            ->where(fn ($q) => $q->whereNull('last_working_date')->orWhereDate('last_working_date', '>=', $start))
            ->where(fn ($q) => $q->where('status', EmploymentStatus::Active->value)->orWhereNotNull('last_working_date'));
    }

    private function slips(User $user): Builder
    {
        return Slip::query()->visibleTo($user)->whereIn('status', ['draft', 'finalised']);
    }

    /** Live slips of the latest period. */
    private function periodSlips(User $user): Collection
    {
        [$start] = $this->period($user);

        return $this->slips($user)->whereDate('period_start', $start)->with('allocations')->get();
    }

    private function sum(Collection $items, string $column): string
    {
        return Money::round(Money::add(...$items->map(fn ($s) => Money::of($s->getRawOriginal($column)))->values()->all()));
    }

    /** Thousands separators without going through a float. */
    private function money(string $value): string
    {
        [$whole, $cents] = explode('.', $value) + [1 => '00'];
        $sign = str_starts_with($whole, '-') ? '-' : '';

        return $sign.strrev(implode(',', str_split(strrev(ltrim($whole, '-')), 3))).'.'.$cents;
    }
}
