<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Current EPF registration (one row per employee). The membership number is a STRING ("001"); unique per company.
        Schema::create('hr_employee_epf', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->unique()->constrained('hr_employees')->restrictOnDelete();
            $table->string('status', 20); // registered | not_registered
            $table->string('membership_number', 40)->nullable();
            $table->date('effective_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'membership_number']);
        });

        // Append-only history of every change, including numbers no longer held.
        Schema::create('hr_employee_epf_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->string('status', 20);
            $table->string('membership_number', 40)->nullable();
            $table->date('effective_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'membership_number']);
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_epf_history');
        Schema::dropIfExists('hr_employee_epf');
    }
};
