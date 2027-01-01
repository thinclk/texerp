<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Effective-dated overtime rules, claims and their history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_overtime_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->string('category', 16); // before_shift | after_shift | rest_day | holiday
            $table->date('effective_from');
            $table->foreignId('division_id')->nullable()->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('employment_type_id')->nullable()->constrained('hr_employment_types')->restrictOnDelete();
            $table->unsignedSmallInteger('minimum_minutes')->nullable();
            $table->unsignedSmallInteger('grace_minutes')->nullable(); // ignored outright below this
            $table->unsignedSmallInteger('rounding_minutes')->nullable();
            $table->string('rounding_mode', 8)->default('down'); // down | nearest | up
            $table->unsignedSmallInteger('max_daily_minutes')->nullable();
            $table->decimal('multiplier', 5, 2)->nullable(); // NULL = not confirmed; payroll refuses to pay it
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['category', 'effective_from']);
        });
        Schema::create('hr_overtime_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');
            $table->string('category', 16);
            $table->foreignId('record_id')->constrained('hr_attendance_records')->restrictOnDelete();
            $table->unsignedInteger('record_revision');
            $table->foreignId('overtime_rule_id')->nullable()->constrained('hr_overtime_rules')->restrictOnDelete();
            $table->json('rule_snapshot')->nullable();
            $table->unsignedSmallInteger('detected_minutes');
            $table->unsignedSmallInteger('requested_minutes');
            $table->unsignedSmallInteger('approved_minutes')->nullable();
            $table->string('status', 10)->default('detected'); // detected|reviewed|submitted|approved|rejected|cancelled
            $table->boolean('needs_review')->default(false); // attendance changed afterwards
            $table->string('reason', 500)->nullable();
            $table->foreignId('division_id')->nullable()->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            // One claim per day and category: the same minutes cannot be claimed twice.
            $table->unique(['employee_id', 'date', 'category'], 'hr_overtime_claim_unique');
            $table->index(['status', 'date']);
        });
        Schema::create('hr_overtime_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('overtime_claim_id')->constrained('hr_overtime_claims')->restrictOnDelete();
            $table->string('event', 20);
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['hr_overtime_events', 'hr_overtime_claims', 'hr_overtime_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
