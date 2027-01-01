<?php

namespace Database\Seeders;

use App\Modules\Leave\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * Common leave type names only. No entitlement, and no pay treatment except No-Pay: those are company decisions.
 * Creates what is missing and never changes an existing record.
 */
class LeaveSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'ANNUAL' => ['name' => 'Annual Leave'], 'CASUAL' => ['name' => 'Casual Leave'], 'SICK' => ['name' => 'Sick Leave'], 'MATERNITY' => ['name' => 'Maternity Leave'],
            'NOPAY' => ['name' => 'No-Pay Leave', 'pay_type' => 'unpaid', 'requires_balance' => false],
        ] as $code => $values) {
            $type = LeaveType::query()->firstOrCreate(['code' => $code], $values);
            if (! $type->versions()->exists()) {
                $type->versions()->create(['effective_from' => '1970-01-01', 'snapshot' => $type->refresh()->only(LeaveType::POLICY)]);
            }
        }
    }
}
