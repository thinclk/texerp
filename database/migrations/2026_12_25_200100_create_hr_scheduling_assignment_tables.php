<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who works what: calendar assignments, default shift assignments and dated roster entries. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_calendar_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_calendar_id')->constrained('hr_working_calendars')->restrictOnDelete();
            $table->string('scope_type', 20); // division | department | employee
            $table->foreignId('division_id')->nullable()->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('hr_employees')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['scope_type', 'effective_from']);
        });

        Schema::create('hr_shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('shift_type_id')->constrained('hr_shift_types')->restrictOnDelete();
            $table->foreignId('working_calendar_id')->nullable()->constrained('hr_working_calendars')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('active'); // active | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status', 'effective_from'], 'hr_shift_assign_lookup');
        });

        Schema::create('hr_roster_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');
            $table->date('active_date')->nullable(); // = date while active: one live entry per employee and date
            $table->string('kind', 10); // shift | rest
            $table->foreignId('shift_type_id')->nullable()->constrained('hr_shift_types')->restrictOnDelete();
            $table->boolean('is_holiday_work')->default(false);
            $table->string('reason', 500)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('active'); // active | superseded | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'active_date'], 'hr_roster_one_active');
            $table->index(['employee_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        foreach (['hr_roster_entries', 'hr_shift_assignments', 'hr_calendar_assignments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
