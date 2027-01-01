<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shift, working-time, calendar and holiday configuration. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_working_time_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('late_entry_grace_minutes')->default(0);
            $table->unsignedSmallInteger('early_exit_grace_minutes')->default(0);
            $table->unsignedSmallInteger('check_in_window_minutes')->default(0);
            $table->unsignedSmallInteger('check_out_window_minutes')->default(0);
            // NULL = not confirmed yet; nothing is assumed.
            $table->unsignedSmallInteger('expected_ordinary_minutes')->nullable();
            $table->unsignedSmallInteger('full_day_minutes')->nullable();
            $table->unsignedSmallInteger('half_day_minutes')->nullable();
            $table->unsignedSmallInteger('absent_below_minutes')->nullable();
            $table->string('punch_method', 30)->nullable();
            $table->string('hours_method', 30)->nullable();
            // Off by default: an unrecorded break is not assumed to have been taken.
            $table->boolean('deduct_unpaid_breaks')->default(false);
            $table->boolean('identify_early_overtime')->default(false);
            $table->boolean('identify_late_overtime')->default(false);
            $table->boolean('identify_holiday_overtime')->default(false);
            $table->boolean('overtime_requires_approval')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_shift_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->time('start_time');
            $table->time('end_time'); // at or before start_time = ends on the following day
            $table->foreignId('working_time_rule_id')->constrained('hr_working_time_rules')->restrictOnDelete();
            $table->unsignedSmallInteger('expected_ordinary_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_shift_type_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_type_id')->constrained('hr_shift_types')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sequence');
            $table->unsignedSmallInteger('duration_minutes');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['shift_type_id', 'sequence']);
        });

        // What a shift looked like from a date onwards (times, breaks, rule). Schedules are resolved from these.
        Schema::create('hr_shift_type_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_type_id')->constrained('hr_shift_types')->restrictOnDelete();
            $table->date('effective_from');
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['shift_type_id', 'effective_from']);
        });

        Schema::create('hr_working_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_working_calendar_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('working_calendar_id')->constrained('hr_working_calendars')->restrictOnDelete();
            $table->date('effective_from');
            $table->json('working_days'); // ISO weekdays 1 (Mon) .. 7 (Sun)
            $table->foreignId('default_shift_type_id')->nullable()->constrained('hr_shift_types')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['working_calendar_id', 'effective_from'], 'hr_cal_version_unique');
        });

        Schema::create('hr_holiday_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('holiday_list_id')->constrained('hr_holiday_lists')->restrictOnDelete();
            $table->date('date')->index();
            $table->string('description', 200);
            $table->string('type', 20); // public | company | weekly_off | working_day
            $table->foreignId('working_calendar_id')->nullable()->constrained('hr_working_calendars')->restrictOnDelete();
            $table->unsignedBigInteger('calendar_key')->default(0); // 0 = every calendar (NULLs would not collide)
            $table->timestamps();
            $table->unique(['holiday_list_id', 'date', 'calendar_key'], 'hr_holiday_unique');
        });
    }

    public function down(): void
    {
        foreach (['hr_holidays', 'hr_holiday_lists', 'hr_working_calendar_versions', 'hr_working_calendars', 'hr_shift_type_versions', 'hr_shift_type_breaks', 'hr_shift_types', 'hr_working_time_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
