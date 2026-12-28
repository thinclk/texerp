<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_working_time_rules', function (Blueprint $table) {
            // Off by default: an unrecorded break is not assumed to have been taken.
            $table->boolean('deduct_unpaid_breaks')->default(false)->after('hours_method');
        });
    }

    public function down(): void
    {
        Schema::table('hr_working_time_rules', fn (Blueprint $table) => $table->dropColumn('deduct_unpaid_breaks'));
    }
};
