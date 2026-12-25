<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Raw check-ins (never overwritten) and the CSV uploads they came from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->nullable()->constrained('hr_attendance_devices')->restrictOnDelete();
            $table->string('filename', 255);
            $table->char('file_sha256', 64)->index();
            $table->string('timezone', 64);
            $table->json('options');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('unmatched_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->string('status', 20)->default('processing'); // processing | completed | failed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('hr_attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 20); // csv | manual | device
            $table->foreignId('attendance_device_id')->nullable()->constrained('hr_attendance_devices')->restrictOnDelete();
            $table->string('external_event_id', 100)->nullable();
            $table->string('external_identifier', 60)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained('hr_employees')->restrictOnDelete();
            $table->string('original_timestamp', 100);
            $table->string('original_punch_type', 40)->nullable();
            $table->dateTime('occurred_at')->nullable(); // application time zone; NULL = unreadable
            $table->string('timezone', 64);
            $table->string('punch_type', 12)->default('unknown');
            $table->foreignId('import_id')->nullable()->constrained('hr_attendance_imports')->restrictOnDelete();
            $table->unsignedInteger('row_number')->nullable();
            $table->dateTime('received_at');
            $table->string('status', 20); // matched | unmatched | invalid | excluded
            $table->string('status_reason', 255)->nullable();
            $table->char('fingerprint', 64)->unique('hr_punch_fingerprint');
            $table->string('reason', 500)->nullable(); // manual entries
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('excluded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('excluded_at')->nullable();
            $table->string('exclusion_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'occurred_at']);
            $table->index(['status', 'occurred_at']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_punches');
        Schema::dropIfExists('hr_attendance_imports');
    }
};
