<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every employee code ever assigned. A code is unique per company FOREVER (no reuse).
        Schema::create('hr_employee_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('series_key', 30)->nullable(); // temporary_employee | permanent_employee | null = entered manually outside a series
            $table->boolean('is_current')->default(true);
            $table->date('assigned_on');
            $table->date('ended_on')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['employee_id', 'is_current']);
        });

        Schema::create('hr_employee_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 80)->nullable();
            $table->string('phone', 30);
            $table->string('alternative_phone', 30)->nullable();
            $table->timestamps();
        });

        Schema::create('hr_attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable(); // notes
            $table->string('manufacturer', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable()->unique();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('operational_sections')->restrictOnDelete();
            $table->string('connection_type', 20);
            $table->string('host', 190)->nullable();
            $table->unsignedInteger('port')->nullable();
            $table->string('timezone', 64);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('connection_status', 30)->nullable(); // NULL = not verifiable / never verified
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Attendance readiness: device / biometric identifiers, independent of the employee code. Several per employee.
        Schema::create('hr_employee_device_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('attendance_device_id')->nullable()->constrained('hr_attendance_devices')->restrictOnDelete();
            $table->string('device_label', 60)->default('default'); // which device / system issued the identifier
            $table->string('identifier', 60);
            // = identifier while active, NULL once ended, so an ended identifier can be issued again.
            $table->string('active_identifier', 60)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->unique(['device_label', 'active_identifier'], 'hr_device_ids_active_unique');
            $table->index('identifier');
        });

        Schema::create('hr_employee_background_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('kind', 30); // internal | previous_employment | education | skill | certification
            $table->string('title', 200);
            $table->string('organisation', 200)->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->text('details')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_background_entries');
        Schema::dropIfExists('hr_employee_device_ids');
        Schema::dropIfExists('hr_attendance_devices');
        Schema::dropIfExists('hr_employee_emergency_contacts');
        Schema::dropIfExists('hr_employee_codes');
    }
};
