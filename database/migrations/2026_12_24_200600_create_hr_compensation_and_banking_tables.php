<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_salary_structures', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_compensation_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('salary_calculation_type_id')->constrained('hr_salary_calculation_types')->restrictOnDelete();
            $table->foreignId('salary_structure_id')->nullable()->constrained('hr_salary_structures')->restrictOnDelete();
            $table->char('currency_code', 3);
            // Basic salary, or the base rate for daily / hourly / piece-rate workers. (Old ERP "CTC" = basic salary.)
            $table->decimal('base_rate', 18, 4)->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable(); // null = open ended
            $table->string('revision_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from']);
        });

        Schema::create('hr_compensation_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('hr_compensation_assignments')->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained('hr_salary_components')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->unique(['assignment_id', 'salary_component_id'], 'hr_comp_components_unique');
        });

        // Payment and statutory references. Sensitive values are encrypted at rest (Eloquent "encrypted" cast).
        Schema::create('hr_employee_banking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('hr_employees')->restrictOnDelete();
            $table->string('payment_method', 20)->nullable(); // bank_transfer | cash | cheque
            $table->string('bank_name', 150)->nullable();
            $table->string('bank_branch', 150)->nullable();
            $table->string('account_holder_name', 150)->nullable();
            $table->text('account_number')->nullable(); // encrypted
            $table->text('iban')->nullable(); // encrypted
            $table->text('etf_reference')->nullable(); // encrypted
            $table->text('tax_id')->nullable(); // encrypted
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_banking');
        Schema::dropIfExists('hr_compensation_components');
        Schema::dropIfExists('hr_compensation_assignments');
        Schema::dropIfExists('hr_salary_structures');
    }
};
