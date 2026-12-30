<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Configurable HR masters. Company-wide (not per division); codes are unique. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['hr_employment_types', 'hr_salary_calculation_types', 'hr_employee_grades', 'hr_document_types'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 150)->unique();
                $table->text('description')->nullable();
                if ($name === 'hr_employment_types') {
                    $table->boolean('has_contract_period')->default(false);
                }
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        Schema::create('hr_salary_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->string('classification', 20)->index(); // earning | deduction | employer | information
            // The base amount of a compensation assignment IS the basic salary; this flags its master record.
            $table->boolean('is_basic')->default(false);
            // Whether a fixed amount of this component is reduced for part periods.
            $table->boolean('prorate')->default(true);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hr_salary_components', 'hr_document_types', 'hr_employee_grades', 'hr_salary_calculation_types', 'hr_employment_types'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
