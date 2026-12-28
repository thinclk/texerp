<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_numbering_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('series_key', 30); // temporary_employee | permanent_employee | epf_number
            $table->string('prefix', 20)->default('');
            $table->unsignedTinyInteger('digits')->default(5);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['company_id', 'series_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_numbering_series');
    }
};
