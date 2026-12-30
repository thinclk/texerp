<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Processed daily attendance, its revisions, exceptions, correction requests and processing runs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');

            // Where the employee belonged (home) and actually worked on that date.
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('division_id')->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('work_division_id')->nullable()->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('work_department_id')->nullable()->constrained('departments')->restrictOnDelete();

            // Schedule snapshot
            $table->string('schedule_status', 20);
            $table->foreignId('shift_type_id')->nullable()->constrained('hr_shift_types')->restrictOnDelete();
            $table->string('shift_name', 150)->nullable();
            $table->foreignId('working_calendar_id')->nullable()->constrained('hr_working_calendars')->restrictOnDelete();
            $table->string('holiday_type', 20)->nullable();
            $table->string('holiday_name', 200)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();

            // Results
            $table->dateTime('first_in')->nullable();
            $table->dateTime('last_out')->nullable();
            foreach (['elapsed_minutes', 'worked_minutes', 'break_minutes', 'paid_break_minutes', 'unpaid_break_minutes', 'adjusted_minutes', 'late_minutes', 'early_minutes'] as $column) {
                $table->unsignedInteger($column)->nullable();
            }
            // Payable regular time and the day fractions that leave and payroll consume.
            $table->unsignedInteger('payable_minutes')->nullable();
            $table->decimal('worked_days', 4, 2)->default(0);
            $table->decimal('leave_days', 4, 2)->default(0);
            $table->decimal('paid_leave_days', 4, 2)->default(0);
            $table->decimal('absent_days', 4, 2)->default(0);
            $table->boolean('is_late')->default(false);
            $table->boolean('is_early')->default(false);
            foreach (['ot_before_minutes', 'ot_after_minutes', 'ot_holiday_minutes', 'ot_other_minutes'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->string('classification', 24);
            $table->string('processing_status', 20); // processed | pending | needs_config
            $table->string('review_status', 20)->default('unreviewed'); // unreviewed | needs_review | verified
            $table->json('exception_codes');
            $table->json('snapshot'); // rules, breaks, punches used, holiday segments
            $table->unsignedInteger('revision')->default(1);
            $table->char('result_hash', 64);
            $table->dateTime('processed_at');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->string('override_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'date'], 'hr_att_record_unique');
            $table->index(['date', 'classification']);
            $table->index(['division_id', 'date']);
            $table->index(['review_status', 'date']);
        });

        Schema::create('hr_attendance_record_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('hr_attendance_records')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('event', 20); // processed | reprocessed | verified | reopened
            $table->string('note', 500)->nullable();
            $table->json('data');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['attendance_record_id', 'id'], 'hr_att_revision_lookup');
        });

        Schema::create('hr_attendance_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 191)->unique('hr_att_exception_unique');
            $table->foreignId('employee_id')->nullable()->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');
            $table->foreignId('attendance_record_id')->nullable()->constrained('hr_attendance_records')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('severity', 10); // critical | warning
            $table->string('message', 500);
            $table->string('status', 20)->default('open'); // open | under_review | resolved | dismissed
            $table->string('note', 500)->nullable();
            $table->char('signature', 64);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'date']);
            $table->index(['employee_id', 'date']);
        });

        Schema::create('hr_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');
            $table->foreignId('attendance_record_id')->nullable()->constrained('hr_attendance_records')->restrictOnDelete();
            $table->string('type', 20); // times | classification
            $table->dateTime('proposed_in')->nullable();
            $table->dateTime('proposed_out')->nullable();
            $table->string('proposed_classification', 24)->nullable();
            $table->string('reason', 500);
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft | submitted | approved | rejected | cancelled
            $table->json('original'); // attendance as it was when requested
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'date', 'status']);
            $table->index(['status', 'date']);
        });

        Schema::create('hr_attendance_processing_runs', function (Blueprint $table) {
            $table->id();
            $table->date('from_date');
            $table->date('to_date');
            $table->json('filters');
            $table->json('counts');
            $table->json('errors');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['hr_attendance_processing_runs', 'hr_attendance_corrections', 'hr_attendance_exceptions', 'hr_attendance_record_revisions', 'hr_attendance_records'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
