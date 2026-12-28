<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Actions\SaveNumberingSeries;
use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\EmployeeCode;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\HR\Services\NumberingService;
use App\Modules\Organisation\Services\CompanySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class NumberingTest extends HrTestCase
{
    private function company()
    {
        return app(CompanySettings::class)->requireCurrent();
    }

    public function test_default_series_formats(): void
    {
        $n = app(NumberingService::class);
        $this->assertSame('HR-EMP-T-00001', $n->peek($this->company(), SeriesKey::TemporaryEmployee));
        $this->assertSame('HR-EMP-00001', $n->peek($this->company(), SeriesKey::PermanentEmployee));
        $this->assertSame('001', $n->peek($this->company(), SeriesKey::EpfNumber));
    }

    public function test_numbers_are_issued_sequentially_with_leading_zeros(): void
    {
        $n = app(NumberingService::class);
        $this->assertSame('001', $n->next($this->company(), SeriesKey::EpfNumber));
        $this->assertSame('002', $n->next($this->company(), SeriesKey::EpfNumber));
        $this->assertIsString($n->next($this->company(), SeriesKey::EpfNumber));
    }

    public function test_series_prefix_digits_and_counter_are_configurable(): void
    {
        $admin = $this->hrUser();
        app(SaveNumberingSeries::class)->execute($admin, SeriesKey::PermanentEmployee, ['prefix' => 'BT-', 'digits' => '4', 'next_number' => '120']);
        $this->assertSame('BT-0120', app(NumberingService::class)->next($this->company(), SeriesKey::PermanentEmployee));
        $this->assertSame('BT-0121', app(NumberingService::class)->peek($this->company(), SeriesKey::PermanentEmployee));
    }

    public function test_configuring_a_series_needs_the_permission_and_valid_values(): void
    {
        $this->expectException(AuthorizationException::class);
        app(SaveNumberingSeries::class)->execute($this->hrUser('hr.numbering.update'), SeriesKey::EpfNumber, ['prefix' => '', 'digits' => 3, 'next_number' => 5]);
    }

    public function test_invalid_series_values_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        app(SaveNumberingSeries::class)->execute($this->hrUser(), SeriesKey::EpfNumber, ['prefix' => 'a b', 'digits' => 0, 'next_number' => 0]);
    }

    public function test_a_stale_counter_cannot_issue_a_code_that_was_ever_used(): void
    {
        $admin = $this->hrUser();
        $employee = $this->makeEmployee($admin);
        // Simulate another request / manual entry that left the counter behind the codes in use.
        NumberingSeries::query()->where('series_key', 'temporary_employee')->update(['next_number' => 1]);

        $next = app(NumberingService::class)->next($this->company(), SeriesKey::TemporaryEmployee);

        $this->assertNotSame($employee->employee_code, $next);
        $this->assertSame('HR-EMP-T-00002', $next);
    }

    public function test_the_database_refuses_a_duplicate_code_as_a_last_line_of_defence(): void
    {
        $employee = $this->makeEmployee();
        $this->expectException(UniqueConstraintViolationException::class);
        EmployeeCode::query()->create(['company_id' => $employee->company_id, 'employee_id' => $employee->id, 'code' => $employee->employee_code, 'is_current' => false, 'assigned_on' => today()]);
    }

    public function test_manual_entry_moves_the_counter_past_a_code_of_the_same_series_only(): void
    {
        $n = app(NumberingService::class);
        $n->register($this->company(), SeriesKey::EpfNumber, '031');
        $this->assertSame('032', $n->peek($this->company(), SeriesKey::EpfNumber));

        $n->register($this->company(), SeriesKey::EpfNumber, '005'); // lower: counter must not move back
        $this->assertSame('032', $n->peek($this->company(), SeriesKey::EpfNumber));

        $n->registerEmployeeCode($this->company(), 'HR-EMP-T-00007'); // temporary code does not touch the permanent series
        $this->assertSame('HR-EMP-T-00008', $n->peek($this->company(), SeriesKey::TemporaryEmployee));
        $this->assertSame('HR-EMP-00001', $n->peek($this->company(), SeriesKey::PermanentEmployee));
    }

    public function test_generation_is_serialised_with_a_row_lock(): void
    {
        // The real guarantee comes from lockForUpdate() on the series row inside a transaction; assert that is how it runs.
        $queries = [];
        \DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        app(NumberingService::class)->next($this->company(), SeriesKey::EpfNumber);
        $this->assertTrue(collect($queries)->contains(fn ($sql) => str_contains($sql, 'hr_numbering_series') && str_contains($sql, 'for update')));
    }
}
