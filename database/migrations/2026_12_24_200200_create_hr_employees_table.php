<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id(); // immutable internal identity; never reused, never shown as the "code"
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

            // Identification (employee_code = CURRENT code; every code ever held is in hr_employee_codes)
            $table->string('employee_code', 40)->unique();
            $table->string('employee_number', 40)->nullable()->unique();
            $table->string('salutation', 20)->nullable();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('display_name', 255)->index();
            $table->string('preferred_name', 100)->nullable();
            $table->string('photo_path')->nullable(); // private disk
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('nic_number', 30)->nullable()->index();
            $table->string('passport_number', 30)->nullable();
            $table->string('nationality', 100)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('blood_group', 5)->nullable();

            // Contact
            $table->string('mobile', 30)->nullable();
            $table->string('alternative_phone', 30)->nullable();
            $table->string('personal_email', 150)->nullable();
            $table->string('company_email', 150)->nullable();
            $table->text('current_address')->nullable();
            $table->text('permanent_address')->nullable();

            // Home (permanent) assignment. Division and department are mandatory: business data always carries them.
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('division_id')->constrained('business_divisions')->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('operational_sections')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->restrictOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('hr_employee_grades')->restrictOnDelete();
            $table->string('employment_category', 20); // temporary | permanent
            $table->foreignId('employment_type_id')->constrained('hr_employment_types')->restrictOnDelete();
            $table->string('status', 20)->default('active'); // active | inactive | suspended | resigned | terminated | retired
            $table->boolean('epf_registered')->default(false); // denormalised flag; the protected detail is in hr_employee_epf
            $table->foreignId('reporting_manager_id')->nullable()->constrained('hr_employees')->restrictOnDelete();

            // Lifecycle
            $table->date('date_of_joining');
            $table->date('expected_confirmation_date')->nullable();
            $table->date('confirmation_date')->nullable();
            $table->unsignedSmallInteger('confirmation_extensions')->default(0);
            $table->date('contract_start_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->date('resignation_date')->nullable();
            $table->date('last_working_date')->nullable();
            $table->string('leaving_reason', 500)->nullable();

            // Optional one-to-one link to a login account (grants nothing by itself).
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['division_id', 'department_id']);
            $table->index(['employment_category', 'status']);
            $table->index('date_of_joining');
            $table->index('expected_confirmation_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employees');
    }
};
