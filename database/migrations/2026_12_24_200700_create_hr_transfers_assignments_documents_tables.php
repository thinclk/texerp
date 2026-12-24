<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employee_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('effective_date')->index();
            $table->string('status', 20)->default('pending')->index(); // pending | applied | cancelled
            foreach (['from', 'to'] as $side) {
                $table->foreignId("{$side}_location_id")->nullable()->constrained('locations')->restrictOnDelete();
                $table->foreignId("{$side}_division_id")->nullable()->constrained('business_divisions')->restrictOnDelete();
                $table->foreignId("{$side}_section_id")->nullable()->constrained('operational_sections')->restrictOnDelete();
                $table->foreignId("{$side}_department_id")->nullable()->constrained('departments')->restrictOnDelete();
                $table->foreignId("{$side}_designation_id")->nullable()->constrained('designations')->restrictOnDelete();
                $table->foreignId("{$side}_manager_id")->nullable()->constrained('hr_employees')->restrictOnDelete();
            }
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        // Short-term work elsewhere. Never touches the home assignment. division_id is the division the labour
        // belongs to for FUTURE labour-cost allocation (not implemented yet).
        Schema::create('hr_temporary_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('division_id')->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('operational_sections')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('active'); // active | cancelled (current / upcoming / ended is derived from the dates)
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'starts_at']);
        });

        Schema::create('hr_employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('document_type_id')->constrained('hr_document_types')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('file_path'); // private disk, never a public URL
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->text('notes')->nullable();
            $table->boolean('is_current')->default(true); // false once replaced; replaced files are kept
            $table->foreignId('replaces_id')->nullable()->constrained('hr_employee_documents')->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employee_documents');
        Schema::dropIfExists('hr_temporary_assignments');
        Schema::dropIfExists('hr_employee_transfers');
    }
};
