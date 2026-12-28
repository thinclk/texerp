<?php

namespace Database\Seeders;

use App\Modules\HR\Enums\SeriesKey;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Models\NumberingSeries;
use App\Modules\HR\Models\SalaryCalculationType;
use App\Modules\HR\Models\SalaryComponent;
use App\Modules\Organisation\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Approved HR configuration only: employment types, salary calculation types, salary components, document types and
 * the three numbering series (counters start at 1; set the real starting numbers before entering existing staff).
 * Idempotent and additive: a record is created only if its code does not exist; existing records (including edits)
 * are never changed. No grades are invented and NO employee, pay, EPF, bank or personal data is seeded.
 */
class HrSeeder extends Seeder
{
    private const EMPLOYMENT_TYPES = [
        'FULL_TIME' => 'Full-time', 'PART_TIME' => 'Part-time', 'CONTRACT' => 'Contract', 'PROBATION' => 'Probation', 'TEMPORARY' => 'Temporary',
        'APPRENTICE' => 'Apprentice', 'INTERN' => 'Intern', 'PIECEWORK' => 'Piecework', 'COMMISSION' => 'Commission',
    ];

    private const SALARY_TYPES = [
        'MONTHLY' => 'Monthly Salary', 'DAILY' => 'Daily Rate', 'HOURLY' => 'Hourly Rate', 'PIECE_RATE' => 'Piece Rate',
        'COMMISSION' => 'Commission', 'FIXED_CONTRACT' => 'Fixed Contract Amount', 'MIXED' => 'Mixed',
    ];

    private const COMPONENTS = [
        'BASIC' => ['Basic Salary', true], 'PRODUCTION_ALLOWANCE' => ['Production Allowance', false], 'TRAVEL_ALLOWANCE' => ['Travelling Allowance', false],
        'INCENTIVE' => ['Incentive', false], 'ATTENDANCE_ALLOWANCE' => ['Attendance Allowance', false],
    ];

    private const DOCUMENT_TYPES = [
        'NIC' => 'NIC', 'PASSPORT' => 'Passport', 'EMPLOYMENT_CONTRACT' => 'Employment Contract', 'APPOINTMENT_LETTER' => 'Appointment Letter',
        'CONFIRMATION_LETTER' => 'Confirmation Letter', 'EDUCATIONAL_CERTIFICATE' => 'Educational Certificate',
        'EXPERIENCE_CERTIFICATE' => 'Experience Certificate', 'MEDICAL_CERTIFICATE' => 'Medical Certificate', 'OTHER' => 'Other',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::EMPLOYMENT_TYPES as $code => $name) {
                EmploymentType::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true, 'has_contract_period' => $code === 'CONTRACT']);
            }
            foreach (self::SALARY_TYPES as $code => $name) {
                SalaryCalculationType::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            }
            foreach (self::COMPONENTS as $code => [$name, $basic]) {
                $component = SalaryComponent::firstOrCreate(['code' => $code], ['name' => $name, 'classification' => SalaryComponent::EARNING, 'is_active' => true]);
                if ($component->wasRecentlyCreated && $basic) {
                    $component->forceFill(['is_basic' => true])->save();
                }
            }
            foreach (self::DOCUMENT_TYPES as $code => $name) {
                DocumentType::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            }

            $company = Company::query()->where('is_active', true)->orderBy('id')->first();
            if ($company) {
                foreach (SeriesKey::cases() as $key) {
                    NumberingSeries::firstOrCreate(['company_id' => $company->id, 'series_key' => $key->value], $key->defaults() + ['next_number' => 1]);
                }
            }
        });
    }
}
