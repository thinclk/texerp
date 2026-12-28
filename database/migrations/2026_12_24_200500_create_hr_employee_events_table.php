<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Business timeline of an employee (joined, confirmed, transferred, ...). Not the security audit log.
        Schema::create('hr_employee_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->string('event_type', 40);
            // Which permission is needed to see the entry: general | epf | compensation
            $table->string('visibility', 20)->default('general');
            $table->date('effective_date');
            $table->string('summary', 500);
            $table->json('details')->nullable(); // never holds amounts or numbers of a protected area
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['employee_id', 'effective_date']);
            $table->index('event_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_events');
    }
};
