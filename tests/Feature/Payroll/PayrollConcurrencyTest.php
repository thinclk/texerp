<?php

namespace Tests\Feature\Payroll;

use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Actions\GeneratePayroll;
use App\Modules\Payroll\Actions\ManageLoan;
use App\Modules\Payroll\Actions\ManagePayrollInput;
use App\Modules\Payroll\Actions\SavePayrollSettings;
use App\Modules\Payroll\Models\Loan;
use App\Modules\Payroll\Models\LoanEntry;
use App\Modules\Payroll\Models\Slip;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * Two real processes finalising at the same moment. The data is committed (no wrapping transaction) so the other
 * processes can see it; the database is rebuilt for the tests that follow.
 */
class PayrollConcurrencyTest extends PayrollTestCase
{
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        // Nothing was rolled back, so empty the database here rather than rely on whoever runs next.
        $this->artisan('migrate:fresh')->run();
        parent::tearDown();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_the_same_run_cannot_be_finalised_twice(): void
    {
        $march = $this->pieceRun('2027-03');

        $results = $this->together([$march, $march]);

        $this->assertSame(1, count(array_filter($results, fn ($r) => $r === 'finalised')), implode(' | ', $results));
        $this->assertSame(1, LoanEntry::query()->count());
        $this->assertSame('1000.00', Loan::query()->sole()->balance());
    }

    public function test_two_periods_finalised_together_never_recover_more_than_the_loan(): void
    {
        $march = $this->pieceRun('2027-03');
        $april = $this->pieceRun('2027-04');

        $results = $this->together([$march, $april]);

        // The second one sees the first one's recovery and is told to generate again.
        $this->assertSame(1, count(array_filter($results, fn ($r) => $r === 'finalised')), implode(' | ', $results));
        $this->assertStringContainsString('Data changed since the draft', implode(' ', $results));
        $this->assertSame('1000.00', Loan::query()->sole()->balance());
    }

    /** A blocker-free draft for one month of piece work, sharing one 5,000 advance recovered 4,000 at a time. */
    private function pieceRun(string $month): int
    {
        $this->travelToDate('2027-05-02 09:00:00');
        if (! Loan::query()->exists()) {
            $this->compensate($this->employee, 'PIECE_RATE', '100');
            app(SavePayrollSettings::class)->execute($this->officer, self::SETTINGS + ['statutory_contributions' => 'not_applicable', 'income_tax' => 'not_applicable']);
            app(ManageLoan::class)->issue($this->officer, ['employee_id' => $this->employee->id, 'type' => 'advance', 'principal' => '5000',
                'installment' => '4000', 'issue_date' => '2027-03-01', 'deduct_from' => '2027-03-01']);
        }
        $item = app(ManagePayrollInput::class)->save($this->officer, ['employee_id' => $this->employee->id, 'date' => "{$month}-10", 'kind' => 'piece', 'quantity' => '100', 'note' => 'x']);
        app(ManagePayrollInput::class)->approve($this->payrollUser(), $item);
        $run = app(GeneratePayroll::class)->execute($this->officer, $month)['run'];
        $this->assertSame([], $this->slipOf($run->id)->blockers);

        return $run->id;
    }

    private function slipOf(int $run)
    {
        return Slip::query()->where('run_id', $run)->sole();
    }

    /**
     * Holds the employee row so both processes are inside their transactions, then lets them go together.
     *
     * @param  list<int>  $runs
     * @return list<string>
     */
    private function together(array $runs): array
    {
        $processes = [];
        DB::transaction(function () use ($runs, &$processes) {
            Employee::query()->lockForUpdate()->findOrFail($this->employee->id);
            foreach ($runs as $run) {
                $process = proc_open([PHP_BINARY, base_path('tests/Support/finalise_payroll.php'), (string) $this->officer->id, (string) $run, '2027-05-02 09:00:00'],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $processes[] = [$process, $pipes];
            }
            sleep(6); // both processes have started and are waiting for a lock
        });

        return array_map(function (array $p) {
            [$process, $pipes] = $p;
            $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
            proc_close($process);

            return $output;
        }, $processes);
    }
}
