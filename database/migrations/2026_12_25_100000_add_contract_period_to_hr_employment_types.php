<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_employment_types', function (Blueprint $table) {
            $table->boolean('has_contract_period')->default(false)->after('description');
        });

        DB::table('hr_employment_types')->where('code', 'CONTRACT')->update(['has_contract_period' => true]);
    }

    public function down(): void
    {
        Schema::table('hr_employment_types', function (Blueprint $table) {
            $table->dropColumn('has_contract_period');
        });
    }
};
