<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Attendance devices, and device-specific / dated employee identifier mappings on the existing table. */
return new class extends Migration
{
    public function up(): void
    {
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

        Schema::table('hr_employee_device_ids', function (Blueprint $table) {
            $table->foreignId('attendance_device_id')->nullable()->after('employee_id')->constrained('hr_attendance_devices')->restrictOnDelete();
            $table->boolean('is_active')->default(true)->after('is_primary');
            $table->date('effective_from')->nullable()->after('is_active');
            $table->date('effective_to')->nullable()->after('effective_from');
            // = identifier while active, NULL once ended, so an ended identifier can be issued again.
            $table->string('active_identifier', 60)->nullable()->after('identifier');
        });
        DB::table('hr_employee_device_ids')->update(['active_identifier' => DB::raw('identifier')]);
        Schema::table('hr_employee_device_ids', function (Blueprint $table) {
            $table->dropUnique(['device_label', 'identifier']);
            $table->unique(['device_label', 'active_identifier'], 'hr_device_ids_active_unique');
            $table->index('identifier');
        });
    }

    public function down(): void
    {
        Schema::table('hr_employee_device_ids', function (Blueprint $table) {
            $table->dropUnique('hr_device_ids_active_unique');
            $table->dropIndex(['identifier']);
            $table->dropConstrainedForeignId('attendance_device_id');
            $table->dropColumn(['is_active', 'effective_from', 'effective_to', 'active_identifier']);
            $table->unique(['device_label', 'identifier']);
        });
        Schema::dropIfExists('hr_attendance_devices');
    }
};
