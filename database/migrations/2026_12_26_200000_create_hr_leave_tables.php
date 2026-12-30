<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Leave types with dated policy versions, requests, the days they cover and the balance ledger. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->string('pay_type', 10)->nullable(); // paid | unpaid | partial; NULL = not confirmed
            $table->unsignedTinyInteger('paid_percent')->nullable(); // for partial
            $table->boolean('allows_half_day')->default(true);
            $table->boolean('requires_document')->default(false);
            $table->boolean('requires_balance')->default(true);
            $table->boolean('allow_negative')->default(false);
            $table->boolean('counts_off_days')->default(false); // weekly offs and holidays consume leave
            $table->string('employment_category', 20)->nullable(); // NULL = any
            $table->foreignId('employment_type_id')->nullable()->constrained('hr_employment_types')->restrictOnDelete();
            $table->unsignedSmallInteger('min_service_months')->nullable();
            $table->decimal('annual_entitlement', 6, 2)->nullable(); // NULL = not confirmed
            $table->string('accrual_method', 10)->default('annual'); // annual | monthly
            $table->decimal('carry_forward_max', 6, 2)->nullable(); // NULL = nothing carries forward
            $table->unsignedSmallInteger('carry_forward_expiry_months')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('hr_leave_type_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
            $table->date('effective_from');
            $table->json('snapshot');
            $table->timestamps();
            $table->unique(['leave_type_id', 'effective_from'], 'hr_leave_version_unique');
        });
        Schema::create('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('half', 6)->nullable(); // first | second
            $table->decimal('days', 6, 2);
            $table->string('status', 12)->default('draft'); // draft|submitted|approved|rejected|withdrawn|cancelled
            $table->string('reason', 500);
            $table->string('document_path', 255)->nullable();
            $table->string('document_name', 255)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'from_date']);
            $table->index(['status', 'from_date']);
        });
        Schema::create('hr_leave_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('hr_leave_requests')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->date('date');
            $table->decimal('portion', 3, 2);
            $table->string('half', 6)->nullable();
            $table->decimal('paid_share', 4, 3)->nullable(); // NULL = pay treatment not confirmed
            $table->timestamps();
            $table->unique(['leave_request_id', 'date']);
            $table->index(['employee_id', 'date']);
        });
        Schema::create('hr_leave_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('hr_leave_types')->restrictOnDelete();
            $table->unsignedSmallInteger('leave_year'); // calendar year in which the leave year starts
            $table->string('entry_type', 16); // opening|allocation|adjustment|consumption|restoration|carry_forward|expiry
            $table->decimal('days', 7, 2); // signed
            $table->foreignId('leave_request_id')->nullable()->constrained('hr_leave_requests')->restrictOnDelete();
            $table->date('effective_date');
            $table->string('note', 255)->nullable();
            $table->string('dedupe_key', 120)->nullable()->unique(); // makes grants, consumption and carry-forward happen once
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'leave_type_id', 'leave_year'], 'hr_leave_balance_index');
        });
    }

    public function down(): void
    {
        foreach (['hr_leave_transactions', 'hr_leave_days', 'hr_leave_requests', 'hr_leave_type_versions', 'hr_leave_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
