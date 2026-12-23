<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Application-wide, administrator-editable settings. A name with no row falls back to config/tex.php.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('value')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
