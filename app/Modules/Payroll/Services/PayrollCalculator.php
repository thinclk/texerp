<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Models\Record;
use App\Modules\HR\Models\CompensationAssignment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\ScheduleResolver;
use App\Modules\Overtime\Models\OvertimeClaim;
use App\Modules\Overtime\Models\OvertimeRule;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Models\PayrollInput;
use App\Modules\Payroll\Models\SalaryStructure;
use App\Modules\Payroll\Models\StatutoryRule;
use App\Modules\Payroll\Support\Formula;
use App\Modules\Payroll\Support\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Works out one salary slip. It never fills a gap with a guess: a missing policy, rate or unverified day becomes a
 * blocker, and a slip with blockers cannot be finalised. It authorises nothing and writes nothing.
 */
class PayrollCalculator
{
    public const SUPPORTED = ['MONTHLY', 'DAILY', 'HOURLY', 'PIECE_RATE', 'COMMISSION', 'FIXED_CONTRACT', 'MIXED'];

    private const SALARIED = ['MONTHLY', 'FIXED_CONTRACT', 'MIXED'];

    private const ATTENDANCE_BASED = ['MONTHLY', 'FIXED_CONTRACT', 'MIXED', 'DAILY', 'HOURLY'];

    /** @var list<array{code: string, name: string, category: string, amount: string, calculation: string}> */
    private array $lines = [];

    /** @var list<string> */
    private array $blockers = [];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(private readonly PayrollSettings $settings, private readonly ScheduleResolver $schedules) {}

    /**
     * @return array{lines: list<array>, basic: string, overtime: string, gross: string, deductions: string, net: string, employer: string, cost: string,
     *     blockers: list<string>, warnings: list<string>, snapshot: array, salary_type: ?string, currency: string, loans: array<int, string>, inputs: list<int>, fingerprint: string}
     */
    public function calculate(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $this->lines = $this->blockers = $this->warnings = [];
        $settings = $this->settings->all();
        $from = $start->toDateString();
        $to = $end->toDateString();
        $periodDays = (int) $start->diffInDays($end) + 1;
        $joined = CarbonImmutable::parse($employee->date_of_joining->toDateString());
        $left = $employee->last_working_date ? CarbonImmutable::parse($employee->last_working_date->toDateString()) : null;
        $employedFrom = $joined->max($start);
        $employedTo = $left ? $left->min($end) : $end;
        $employedDays = $employedFrom->gt($employedTo) ? 0 : (int) $employedFrom->diffInDays($employedTo) + 1;
        if ($end->gte(CarbonImmutable::today())) {
            $this->blockers[] = 'The period has not ended yet.';
        }

        $assignments = CompensationAssignment::query()->with(['calculationType', 'components.component'])->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $employedTo->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $employedFrom->toDateString()))->orderBy('effective_from')->get();
        $assignment = $assignments->last();
        $type = $assignment?->calculationType->code;
        if (! $assignment) {
            $this->blockers[] = 'No compensation is recorded for this period.';
        } elseif ($assignments->count() > 1) {
            $this->blockers[] = 'The rate changes inside the period. Automatic proration of a rate change is not supported: date the change at the start of a period.';
        } elseif (! in_array($type, self::SUPPORTED, true)) {
            $this->blockers[] = "Salary calculation type {$type} is not supported.";
        }

        $facts = $this->attendance($employee, $employedFrom, $employedTo, in_array($type, self::ATTENDANCE_BASED, true));
        $inputs = PayrollInput::query()->with('component')->where('employee_id', $employee->id)->where('status', 'approved')->whereNull('slip_id')
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('id')->get();
        $pendingInputs = PayrollInput::query()->where('employee_id', $employee->id)->where('status', 'pending')->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->count();
        // Finalising locks the period, so an undecided item could never be paid afterwards.
        $pendingInputs && $this->blockers[] = "{$pendingInputs} manual item(s) are waiting for a decision. Approve or cancel them.";

        $loans = [];
        if ($assignment && $employedDays > 0) {
            $base = Money::of($assignment->getRawOriginal('base_rate'));
            $perDay = $this->dayRate($base, $type, $settings, $periodDays, $employedDays < $periodDays || $facts['unpaid'] > 0 || $facts['absent'] > 0);
            $hourly = $this->hourlyRate($base, $type, $settings);
            $this->basic($type, $base, $perDay, $hourly, $settings, $facts, $inputs, $periodDays, $employedDays);
            $overtime = $this->overtime($employee, $from, $to, $hourly);
            $this->components($assignment, $base, $facts, $overtime['hours'], $periodDays, $employedDays, $end);
            foreach ($overtime['lines'] as $line) {
                $this->lines[] = $line;
            }
            $this->manual($inputs);
            $this->lateness($hourly, $settings, $facts);
            $this->statutory($employee, $end, $settings);
            $loans = $this->loans($employee, $to);
        } elseif ($employedDays === 0) {
            $this->blockers[] = 'The employee was not employed in this period.';
        }

        $sum = fn (string ...$categories) => Money::round(Money::add(...array_values(array_map(fn ($l) => $l['amount'], array_filter($this->lines, fn ($l) => in_array($l['category'], $categories, true))))));
        $of = fn (string ...$codes) => Money::round(Money::add(...array_values(array_map(fn ($l) => $l['amount'], array_filter($this->lines, fn ($l) => in_array($l['code'], $codes, true))))));
        $gross = $sum('earning');
        $deductions = $sum('deduction');
        $net = Money::sub($gross, $deductions);
        if ($step = $settings['net_rounding']) {
            $difference = Money::sub(Money::roundTo($net, $step), $net);
            if (! Money::isZero($difference)) {
                // A positive difference pays a little more, so it is an earning; a negative one a deduction.
                $up = Money::cmp($difference, '0') > 0;
                $this->line('ROUNDING', 'Net pay rounding', $up ? 'earning' : 'deduction', $up ? $difference : Money::sub('0', $difference), "Net rounded to {$step}");
                $gross = $sum('earning');
                $deductions = $sum('deduction');
                $net = Money::sub($gross, $deductions);
            }
        }
        $net = Money::round($net);
        Money::cmp($net, '0') < 0 && $this->blockers[] = 'Net pay would be negative.';
        $employer = $sum('employer');
        // Money not earned (no-pay, lateness) lowers the cost; recoveries and contributions withheld do not.
        $cost = Money::round(Money::add(Money::sub($gross, $of('NOPAY', 'LATE')), $employer));

        $result = [
            'lines' => $this->lines, 'basic' => $of('BASIC'), 'overtime' => $of(...array_map(fn ($c) => 'OT_'.strtoupper($c), array_keys(OvertimeRule::CATEGORIES))),
            'gross' => $gross, 'deductions' => $deductions, 'net' => $net, 'employer' => $employer, 'cost' => $cost,
            'blockers' => array_values(array_unique($this->blockers)), 'warnings' => array_values(array_unique($this->warnings)),
            'salary_type' => $type, 'currency' => $assignment?->currency_code ?? config('tex.currency.code', 'LKR'), 'loans' => $loans, 'inputs' => $inputs->pluck('id')->all(),
        ];
        $result['fingerprint'] = hash('sha256', json_encode([$result['lines'], $result['net'], $result['blockers']]));
        $result['snapshot'] = [
            'employee' => ['code' => $employee->employee_code, 'name' => $employee->display_name, 'division' => $employee->division?->name, 'department' => $employee->department?->name,
                'designation' => $employee->designation?->name, 'joined' => $joined->toDateString()],
            'assignment' => $assignment ? ['id' => $assignment->id, 'type' => $type, 'base_rate' => (string) $assignment->getRawOriginal('base_rate'), 'structure_id' => $assignment->salary_structure_id] : null,
            'attendance' => $facts + ['period_days' => $periodDays, 'employed_days' => $employedDays],
            'settings' => $settings,
        ];

        return $result;
    }

    /** @return array{worked: float, paid_leave: float, unpaid: float, absent: float, payable_minutes: int, late_minutes: int, early_minutes: int, holidays: int, temporary_days: int} */
    private function attendance(Employee $employee, CarbonImmutable $from, CarbonImmutable $to, bool $required): array
    {
        $facts = ['worked' => 0.0, 'paid_leave' => 0.0, 'unpaid' => 0.0, 'absent' => 0.0, 'payable_minutes' => 0, 'late_minutes' => 0, 'early_minutes' => 0, 'holidays' => 0, 'temporary_days' => 0];
        if ($from->gt($to)) {
            return $facts;
        }
        $records = Record::query()->where('employee_id', $employee->id)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->keyBy(fn (Record $r) => $r->date->toDateString());
        if ($required) {
            $missing = [];
            foreach ($this->schedules->resolveRange(collect([$employee]), $from->toDateString(), $to->toDateString())[$employee->id] as $date => $s) {
                if ($s->status === 'working' && ! $records->has($date)) {
                    $missing[] = $date;
                }
            }
            $missing && $this->blockers[] = count($missing).' working day(s) have no attendance record, first '.min($missing).'.';
        }
        $unready = [];
        foreach ($records as $date => $r) {
            $offWithoutWork = $r->first_in === null && in_array($r->classification, ['rest_day', 'weekly_off', 'public_holiday', 'company_holiday'], true);
            if ($required && ! $offWithoutWork && ($why = $r->payrollBlocker())) {
                $unready[$why][] = $date;
            }
            $facts['worked'] += (float) $r->worked_days;
            $facts['paid_leave'] += (float) $r->paid_leave_days;
            $facts['unpaid'] += (float) $r->leave_days - (float) $r->paid_leave_days;
            $facts['absent'] += (float) $r->absent_days;
            $facts['payable_minutes'] += (int) $r->payable_minutes;
            $facts['late_minutes'] += $r->is_late ? (int) $r->late_minutes : 0;
            $facts['early_minutes'] += $r->is_early ? (int) $r->early_minutes : 0;
            $facts['holidays'] += in_array($r->classification, ['public_holiday', 'company_holiday'], true) ? 1 : 0;
            $facts['temporary_days'] += $r->work_division_id && $r->work_division_id !== $r->division_id ? 1 : 0;
        }
        foreach ($unready as $why => $dates) {
            $this->blockers[] = count($dates)." attendance day(s) {$why}, first ".min($dates).'.';
        }
        $facts['temporary_days'] && $this->warnings[] = "{$facts['temporary_days']} day(s) were worked in another division. Cost stays with the home division unless it is allocated by hand.";

        return $facts;
    }

    private function dayRate(string $base, ?string $type, array $s, int $periodDays, bool $needed): ?string
    {
        if (! in_array($type, self::SALARIED, true)) {
            return null;
        }
        $basis = match ($s['proration_basis']) {
            'calendar_days' => (string) $periodDays,
            'fixed_days' => (float) $s['fixed_days'] > 0 ? (string) $s['fixed_days'] : null,
            default => null,
        };
        if ($basis === null) {
            $needed && $this->blockers[] = 'Payroll setting missing: how one day of a monthly salary is valued.';

            return null;
        }

        return Money::div($base, $basis);
    }

    private function hourlyRate(string $base, ?string $type, array $s): ?string
    {
        $divisor = match (true) {
            $type === 'HOURLY' => '1',
            $type === 'DAILY' => $s['hours_per_day'],
            in_array($type, self::SALARIED, true) => $s['ot_divisor_hours'],
            default => null,
        };

        return $divisor !== null && (float) $divisor > 0 ? Money::div($base, (string) $divisor) : null;
    }

    private function basic(?string $type, string $base, ?string $perDay, ?string $hourly, array $s, array $facts, $inputs, int $periodDays, int $employedDays): void
    {
        $n = fn (float|int $v) => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';

        if (in_array($type, self::SALARIED, true)) {
            $amount = $base;
            $text = 'Monthly rate';
            if ($employedDays < $periodDays && $perDay !== null) {
                $amount = Money::max('0', Money::sub($base, Money::mul($perDay, (string) ($periodDays - $employedDays))));
                $text = "Part period: {$employedDays} of {$periodDays} days employed";
            }
            $this->line('BASIC', 'Basic salary', 'earning', $amount, $text);
            $days = $facts['absent'] + $facts['unpaid'];
            if ($days > 0 && $perDay !== null) {
                $this->line('NOPAY', 'No-pay', 'deduction', Money::min(Money::mul($perDay, $n($days)), $amount), "{$n($facts['absent'])} absent + {$n($facts['unpaid'])} unpaid leave day(s)");
            }

            return;
        }
        if ($type === 'DAILY') {
            $holidays = 0;
            if ($facts['holidays'] > 0) {
                if ($s['daily_paid_holidays'] === null) {
                    $this->blockers[] = 'Payroll setting missing: whether holidays are paid to daily-rated employees.';
                }
                $holidays = $s['daily_paid_holidays'] === 'yes' ? $facts['holidays'] : 0;
            }
            $days = $facts['worked'] + $facts['paid_leave'] + $holidays;
            $this->line('BASIC', 'Basic pay', 'earning', Money::mul($base, $n($days)), "{$n($days)} paid day(s) × daily rate");

            return;
        }
        if ($type === 'HOURLY') {
            $minutes = $facts['payable_minutes'];
            if ($facts['paid_leave'] > 0) {
                if ((float) $s['hours_per_day'] <= 0) {
                    $this->blockers[] = 'Payroll setting missing: paid hours in a day, needed to pay leave of hourly workers.';
                } else {
                    $minutes += (int) round($facts['paid_leave'] * (float) $s['hours_per_day'] * 60);
                }
            }
            $this->line('BASIC', 'Basic pay', 'earning', Money::div(Money::mul($base, (string) $minutes), '60'), "{$minutes} paid minutes at the hourly rate");

            return;
        }
        if ($type === 'PIECE_RATE') {
            $quantity = Money::add(...$inputs->where('kind', 'piece')->map(fn ($i) => Money::of($i->getRawOriginal('quantity')))->values()->all());
            Money::isZero($quantity) && $this->blockers[] = 'No approved piece quantity for this period.';
            $this->line('BASIC', 'Piece earnings', 'earning', Money::mul($base, $quantity), rtrim(rtrim($quantity, '0'), '.').' piece(s) × piece rate');

            return;
        }
        if ($type === 'COMMISSION') {
            $inputs->where('kind', 'commission')->isEmpty() && $this->blockers[] = 'No approved commission for this period.';
            Money::isZero($base) || $this->line('BASIC', 'Retainer', 'earning', $base, 'Fixed amount of the commission arrangement');
        }
    }

    /** @return array{lines: list<array>, hours: string} */
    private function overtime(Employee $employee, string $from, string $to, ?string $hourly): array
    {
        $claims = OvertimeClaim::query()->where('employee_id', $employee->id)->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderBy('date')->get();
        $waiting = $claims->whereIn('status', ['detected', 'reviewed', 'submitted'])->count();
        $waiting && $this->blockers[] = "{$waiting} overtime claim(s) are waiting for a decision. Approve or reject them.";
        $approved = $claims->where('status', 'approved');
        $approved->contains->needs_review && $this->blockers[] = 'Attendance changed after overtime was approved. Review the claim.';
        $lines = [];
        $minutesTotal = 0;
        foreach ($approved->where('needs_review', false)->groupBy(fn ($c) => $c->category.'|'.($c->rule_snapshot['multiplier'] ?? '')) as $key => $group) {
            [$category, $multiplier] = explode('|', $key);
            $minutes = (int) $group->sum('approved_minutes');
            $minutesTotal += $minutes;
            if ($multiplier === '') {
                $this->blockers[] = 'Approved overtime has no confirmed rate multiplier ('.OvertimeRule::CATEGORIES[$category].').';

                continue;
            }
            if ($hourly === null) {
                $this->blockers[] = 'Approved overtime cannot be valued: no hourly basis (overtime divisor or paid hours in a day).';

                continue;
            }
            $amount = Money::round(Money::div(Money::mul($hourly, Money::of($multiplier), (string) $minutes), '60'));
            $lines[] = ['code' => 'OT_'.strtoupper($category), 'name' => 'Overtime: '.strtolower(OvertimeRule::CATEGORIES[$category]), 'category' => 'earning', 'amount' => $amount,
                'calculation' => "{$minutes} min × hourly ".Money::round($hourly)." × {$multiplier}"];
        }

        return ['lines' => $lines, 'hours' => Money::div((string) $minutesTotal, '60')];
    }

    private function components(CompensationAssignment $assignment, string $base, array $facts, string $otHours, int $periodDays, int $employedDays, CarbonImmutable $end): void
    {
        $structure = $assignment->salary_structure_id ? SalaryStructure::query()->with('lines.component')->find($assignment->salary_structure_id) : null;
        if ($structure && (! $structure->is_active || $structure->effective_from->gt($end) || ($structure->effective_to && $structure->effective_to->lt($end)))) {
            $this->blockers[] = "Salary structure {$structure->name} is not in force for this period.";
            $structure = null;
        }
        $own = $assignment->components->keyBy('salary_component_id');
        $values = ['BASE' => $base, 'PERIOD_DAYS' => (string) $periodDays, 'EMPLOYED_DAYS' => (string) $employedDays, 'WORKED_DAYS' => (string) $facts['worked'],
            'ABSENT_DAYS' => (string) $facts['absent'], 'UNPAID_DAYS' => (string) $facts['unpaid'], 'PAID_LEAVE_DAYS' => (string) $facts['paid_leave'],
            'PAYABLE_HOURS' => Money::div((string) $facts['payable_minutes'], '60'), 'OT_HOURS' => $otHours];
        foreach ($this->lines as $line) {
            $values[$line['code']] = $line['amount'];
        }
        $prorate = fn (string $amount, bool $applies) => $applies && $employedDays < $periodDays ? Money::div(Money::mul($amount, (string) $employedDays), (string) $periodDays) : $amount;

        foreach ($structure?->lines ?? [] as $l) {
            $component = $l->component;
            $code = $component->code;
            if ($l->max_absent_days !== null && (float) $l->max_absent_days < $facts['absent'] + $facts['unpaid']) {
                $this->line($code, $component->name, 'information', '0', "Not paid: absence above {$l->max_absent_days} day(s)");
                $values[$code] = '0';

                continue;
            }
            try {
                if ($override = $own->pull($component->id)) {
                    [$amount, $text] = [$prorate(Money::of($override->getRawOriginal('amount')), (bool) $component->prorate), 'Employee amount'];
                } elseif ($l->method === 'fixed') {
                    [$amount, $text] = [$prorate(Money::of($l->value), (bool) $component->prorate), 'Fixed by structure'];
                } elseif ($l->method === 'percent') {
                    $codes = array_filter(array_map(trim(...), explode(',', (string) $l->base_codes)));
                    $of = Money::add(...array_values(array_map(fn ($c) => $values[$c] ?? throw new InvalidArgumentException("{$c} is not calculated before {$code}."), $codes)));
                    [$amount, $text] = [Money::div(Money::mul($of, Money::of($l->value)), '100'), (float) $l->value.'% of '.implode(' + ', $codes)];
                } else {
                    [$amount, $text] = [Formula::evaluate((string) $l->formula, $values), $l->formula];
                }
            } catch (InvalidArgumentException $e) {
                $this->blockers[] = "Component {$code}: {$e->getMessage()}";

                continue;
            }
            if (Money::cmp($amount, '0') < 0) {
                $this->blockers[] = "Component {$code} works out negative.";

                continue;
            }
            $this->line($code, $component->name, $component->classification, $amount, $text);
            $values[$code] = Money::round($amount);
        }
        foreach ($own as $extra) {
            $component = $extra->component;
            $this->line($component->code, $component->name, $component->classification, $prorate(Money::of($extra->getRawOriginal('amount')), (bool) $component->prorate), 'Employee amount');
        }
    }

    private function manual($inputs): void
    {
        foreach ($inputs->whereIn('kind', ['earning', 'deduction', 'commission']) as $i) {
            $code = $i->component?->code ?? strtoupper($i->kind);
            $this->line($code, $i->component?->name ?? PayrollInput::KINDS[$i->kind], $i->kind === 'deduction' ? 'deduction' : 'earning', Money::of($i->getRawOriginal('amount')), $i->note);
        }
    }

    private function lateness(?string $hourly, array $s, array $facts): void
    {
        $minutes = $facts['late_minutes'] + $facts['early_minutes'];
        if ($minutes === 0) {
            return;
        }
        if ($s['late_deduction'] === 'per_minute') {
            if ($hourly === null) {
                $this->blockers[] = 'Late deductions need an hourly basis (overtime divisor or paid hours in a day).';

                return;
            }
            $this->line('LATE', 'Late / early deduction', 'deduction', Money::div(Money::mul($hourly, (string) $minutes), '60'), "{$minutes} minute(s) at the hourly rate");
        } elseif ($s['late_deduction'] === null) {
            $this->blockers[] = "Payroll setting missing: whether {$minutes} late or early minute(s) are deducted.";
        }
    }

    /** "Not applicable" is a recorded decision; an empty setting is not, and blocks. */
    private function statutory(Employee $employee, CarbonImmutable $end, array $settings): void
    {
        $rules = StatutoryRule::query()->where('is_active', true)->whereDate('effective_from', '<=', $end)->orderBy('effective_from')->get()->keyBy('code');
        foreach (['statutory_contributions' => ['contribution', 'statutory contributions'], 'income_tax' => ['tax', 'income tax']] as $setting => [$kind, $label]) {
            $active = $rules->where('kind', $kind)->isNotEmpty();
            if ($settings[$setting] === null) {
                $this->blockers[] = "Payroll decision missing: whether {$label} apply.";
            } elseif ($settings[$setting] === 'apply' && ! $active) {
                $this->blockers[] = "The company applies {$label}, but no active rule covers this period.";
            } elseif ($settings[$setting] === 'not_applicable' && $active) {
                $this->blockers[] = "An active rule for {$label} contradicts the decision that none apply.";
            }
        }
        $earned = array_values($this->lines);
        foreach ($rules as $rule) {
            $codes = $rule->baseCodes();
            $base = '0';
            foreach ($earned as $l) {
                if ($l['category'] === 'earning' && in_array($l['code'], $codes, true)) {
                    $base = Money::add($base, $l['amount']);
                } elseif (in_array($l['code'], ['NOPAY', 'LATE'], true) && in_array('BASIC', $codes, true)) {
                    $base = Money::sub($base, $l['amount']);
                }
            }
            $base = Money::max('0', $base);
            if ($rule->requires_epf_registration) {
                $state = $employee->epfState();
                if ($state === 'not_recorded') {
                    $this->blockers[] = "EPF registration is not recorded, so {$rule->name} cannot be decided.";

                    continue;
                }
                if ($state !== 'registered') {
                    continue;
                }
            }
            $shown = Money::round($base);
            if ($rule->kind === 'tax') {
                $this->line($rule->code, $rule->name, 'deduction', $this->tax($base, $rule->slabs ?? []), "Slab rates on {$shown}");

                continue;
            }
            if ($rule->employee_rate !== null) {
                $this->line($rule->code.'_EE', "{$rule->name} (employee)", 'deduction', Money::div(Money::mul($base, Money::of($rule->employee_rate)), '100'), (float) $rule->employee_rate."% of {$shown}");
            }
            if ($rule->employer_rate !== null) {
                $this->line($rule->code.'_ER', "{$rule->name} (employer)", 'employer', Money::div(Money::mul($base, Money::of($rule->employer_rate)), '100'), (float) $rule->employer_rate."% of {$shown}");
            }
        }
    }

    /** Progressive: each rate applies to the part of the base inside its slab. @param  list<array{upto: ?string, rate: string}>  $slabs */
    private function tax(string $base, array $slabs): string
    {
        $tax = $floor = '0';
        foreach ($slabs as $slab) {
            $top = ($slab['upto'] ?? null) !== null ? Money::of($slab['upto']) : $base;
            $part = Money::max('0', Money::sub(Money::min($base, $top), $floor));
            $tax = Money::add($tax, Money::div(Money::mul($part, Money::of($slab['rate'])), '100'));
            $floor = $top;
        }

        return $tax;
    }

    /** @return array<int, string> loan id => amount recovered by this slip */
    private function loans(Employee $employee, string $to): array
    {
        $out = [];
        foreach (Loan::query()->where('employee_id', $employee->id)->where('status', 'active')->whereDate('deduct_from', '<=', $to)->orderBy('id')->get() as $loan) {
            $amount = Money::round(Money::min(Money::of($loan->installment), $loan->balance()));
            if (Money::cmp($amount, '0') <= 0) {
                continue;
            }
            $this->line($loan->type === 'advance' ? 'ADVANCE' : 'LOAN', Loan::TYPES[$loan->type].' recovery', 'deduction', $amount, "Instalment of #{$loan->id}");
            $out[$loan->id] = $amount;
        }

        return $out;
    }

    private function line(string $code, string $name, string $category, string $amount, string $calculation): void
    {
        $this->lines[] = ['code' => $code, 'name' => $name, 'category' => $category, 'amount' => Money::round($amount), 'calculation' => mb_substr($calculation, 0, 500)];
    }
}
