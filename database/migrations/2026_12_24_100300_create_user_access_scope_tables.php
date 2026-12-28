<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per user that has an explicit scope. No row = unrestricted ("all").
        // mode "restricted" with no rows in the pivot tables means access to NOTHING, never "everything".
        Schema::create('user_access_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('division_mode', 12)->default('all');
            $table->string('department_mode', 12)->default('all');
            $table->timestamps();
        });

        Schema::create('user_divisions', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('division_id')->constrained('business_divisions')->restrictOnDelete();
            $table->primary(['user_id', 'division_id']);
        });

        Schema::create('user_departments', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->primary(['user_id', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_departments');
        Schema::dropIfExists('user_divisions');
        Schema::dropIfExists('user_access_scopes');
    }
};
