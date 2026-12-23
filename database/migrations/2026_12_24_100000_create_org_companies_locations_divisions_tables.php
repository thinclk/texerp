<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // abbreviation, e.g. BPL
            $table->string('name', 150);
            $table->string('registration_number', 100)->nullable();
            $table->text('tax_references')->nullable();
            $table->string('logo_path')->nullable(); // private disk
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('country', 100)->nullable();
            $table->char('currency_code', 3);
            $table->string('timezone', 64);
            $table->unsignedTinyInteger('fy_start_month')->default(4);
            $table->unsignedTinyInteger('fy_start_day')->default(1);
            $table->boolean('is_active')->default(true)->index();
            // Set by the accounting module on first posting; freezes currency / FY rule changes.
            $table->timestamp('accounting_locked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('type', 30)->default('factory');
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('country', 100)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('business_divisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('classification', 30)->default('manufacturing');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_divisions');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('companies');
    }
};
