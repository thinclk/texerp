<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Salary structure lines, statutory rules, manual inputs, advances and loans, payroll runs and salary slips. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_salary_structure_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('structure_id')->constrained('hr_salary_structures')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('hr_salary_components')->restrictOnDelete();
            $table->string('method', 8); // fixed | percent | formula
            $table->decimal('value', 18, 4)->nullable(); // fixed amount or percentage
            $table->string('base_codes', 255)->nullable(); // for percent: comma separated codes
            $table->string('formula', 500)->nullable();
            $table->decimal('max_absent_days', 5, 2)->nullable(); // paid only while absence stays within this
            $table->unsignedSmallInteger('sequence')->default(10);
            $table->timestamps();
            $table->unique(['structure_id', 'salary_component_id'], 'hr_structure_line_unique');
        });
        Schema::create('hr_payroll_statutory_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('kind', 12); // contribution | tax
            $table->date('effective_from');
            $table->decimal('employee_rate', 7, 4)->nullable();
            $table->decimal('employer_rate', 7, 4)->nullable();
            $table->string('base_codes', 500);
            $table->boolean('requires_epf_registration')->default(false);
            $table->json('slabs')->nullable(); // tax: [{upto, rate}] on the monthly base
            $table->boolean('is_active')->default(false);
            $table->string('verification_note', 500)->nullable(); // where the rate was checked; required to activate
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['code', 'effective_from']);
        });
        Schema::create('hr_payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('division_id')->nullable()->constrained('business_divisions')->restrictOnDelete(); // NULL = every division in scope
            $table->string('status', 10)->default('draft'); // draft | finalised | reversed
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finalised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalised_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['period_start', 'status']);
        });
        Schema::create('hr_payroll_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('hr_payroll_runs')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('division_id')->nullable()->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('salary_type', 40)->nullable();
            $table->char('currency_code', 3);
            foreach (['basic', 'overtime', 'gross', 'deductions', 'net', 'employer', 'cost'] as $column) {
                $table->decimal($column, 18, 2)->default(0);
            }
            $table->json('snapshot'); // employee, assignment, attendance and settings as used
            $table->json('blockers');
            $table->json('warnings');
            $table->string('fingerprint', 64);
            $table->string('status', 10)->default('draft'); // draft | finalised | reversed
            $table->string('active_key', 40)->nullable()->unique(); // one live regular slip per employee and period
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_reference', 150)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'period_start']);
        });
        Schema::create('hr_payroll_slip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slip_id')->constrained('hr_payroll_slips')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('category', 12); // earning | deduction | employer | information
            $table->decimal('amount', 18, 2);
            $table->string('calculation', 500)->nullable();
        });
        Schema::create('hr_payroll_slip_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slip_id')->constrained('hr_payroll_slips')->cascadeOnDelete();
            $table->foreignId('division_id')->constrained('business_divisions')->restrictOnDelete();
            $table->decimal('percent', 5, 2);
            $table->decimal('amount', 18, 2);
            $table->string('basis', 8)->default('home'); // home | manual
        });
        Schema::create('hr_payroll_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date'); // picks the payroll period
            $table->string('kind', 12); // earning | deduction | piece | commission
            $table->foreignId('salary_component_id')->nullable()->constrained('hr_salary_components')->restrictOnDelete();
            $table->decimal('quantity', 12, 3)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('note', 255);
            $table->string('status', 10)->default('pending'); // pending | approved | cancelled
            $table->foreignId('slip_id')->nullable()->constrained('hr_payroll_slips')->nullOnDelete(); // set when finalised
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'date']);
        });
        Schema::create('hr_payroll_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->string('type', 8); // advance | loan
            $table->decimal('principal', 18, 2);
            $table->decimal('installment', 18, 2);
            $table->date('issue_date');
            $table->date('deduct_from');
            $table->string('status', 10)->default('active'); // active | settled | cancelled
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });
        Schema::create('hr_payroll_loan_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained('hr_payroll_loans')->restrictOnDelete();
            $table->foreignId('slip_id')->nullable()->constrained('hr_payroll_slips')->restrictOnDelete();
            $table->decimal('amount', 18, 2); // positive reduces the balance
            $table->date('entry_date');
            $table->string('kind', 12); // payroll | reversal | adjustment
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hr_payroll_loan_entries', 'hr_payroll_loans', 'hr_payroll_inputs', 'hr_payroll_slip_allocations', 'hr_payroll_slip_lines', 'hr_payroll_slips', 'hr_payroll_runs', 'hr_payroll_statutory_rules'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::dropIfExists('hr_salary_structure_lines');
    }
};
