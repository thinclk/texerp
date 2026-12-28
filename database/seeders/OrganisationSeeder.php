<?php

namespace Database\Seeders;

use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\CostCentre;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\FinancialYear;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Initial Organisation data for Bluetex Private Limited.
 *
 * Idempotent and additive: a record is created only when its stable code does not exist yet;
 * existing records (including anything an administrator edited) are NEVER updated, reactivated
 * or deleted, and an existing company is never overwritten. No employees, transactions or
 * demonstration business data are created.
 *
 * CONFIRMED business information: company legal name / abbreviation / country / currency / time zone /
 * financial year (1 Apr - 31 Mar), the three business divisions, Main Factory, and the 2026/2027 year.
 * INITIAL EDITABLE DEFAULTS (proposals the business may change): the section, department, designation
 * and cost-centre structures and all codes. Registration number, tax references and contact details are
 * deliberately left blank.
 */
class OrganisationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $company = Company::query()->orderBy('id')->first() ?? Company::create([
                'code' => 'BPL',
                'name' => 'Bluetex Private Limited',
                'country' => 'Sri Lanka',
                'currency_code' => 'LKR',
                'timezone' => 'Asia/Colombo',
                'fy_start_month' => 4,
                'fy_start_day' => 1,
                'is_active' => true,
            ]);

            $this->locations($company);
            $divisions = $this->divisions($company);
            $this->sections($company, $divisions);
            $this->departments($company, $divisions);
            $this->designations();
            $this->costCentres($company, $divisions);
            $this->financialYears($company);
        });
    }

    private function locations(Company $company): void
    {
        Location::firstOrCreate(
            ['company_id' => $company->id, 'code' => 'MAIN'],
            ['name' => 'Main Factory', 'type' => 'factory', 'country' => 'Sri Lanka', 'is_active' => true],
        );
    }

    /** @return array<string, BusinessDivision> code => division */
    private function divisions(Company $company): array
    {
        $out = [];
        foreach ([
            ['KNIT', 'Socks (Knit)', 'manufacturing'],
            ['GARMENT', 'Garment', 'manufacturing'],
            ['SHARED', 'Shared Operations', 'shared'],
        ] as [$code, $name, $classification]) {
            $out[$code] = BusinessDivision::firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                ['name' => $name, 'classification' => $classification, 'is_active' => true],
            );
        }

        return $out;
    }

    private function sections(Company $company, array $divisions): void
    {
        $main = Location::query()->where('company_id', $company->id)->where('code', 'MAIN')->firstOrFail();

        // [code, name, division, parent code]
        foreach ([
            ['KNIT-MR', 'Machine Room (Knit)', 'KNIT', null],
            ['KNIT-PACK', 'Packing (Knit)', 'KNIT', null],
            ['KNIT-LINK', 'Linking', 'KNIT', 'KNIT-PACK'],
            ['GARMENT', 'Garment', 'GARMENT', null],
            ['ADMIN', 'Administration', 'SHARED', null],
        ] as [$code, $name, $division, $parent]) {
            OperationalSection::firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                [
                    'name' => $name, 'location_id' => $main->id, 'division_id' => $divisions[$division]->id, 'is_active' => true,
                    'parent_id' => $parent ? OperationalSection::query()->where('company_id', $company->id)->where('code', $parent)->value('id') : null,
                ],
            );
        }
    }

    private function departments(Company $company, array $divisions): void
    {
        // [code, name, parent code, division code]; null division = shared / functional department.
        foreach ([
            ['MGMT', 'Management', null, null],
            ['ADMIN', 'Administration', null, null],
            ['ACCOUNTS', 'Accounts', 'ADMIN', null],
            ['HR', 'Human Resources', 'ADMIN', null],
            ['OPS', 'Operations', null, null],
            ['PURCHASE', 'Purchase', 'OPS', null],
            ['DISPATCH', 'Dispatch', 'OPS', null],
            ['QM', 'Quality Management', 'OPS', null],
            ['PROD', 'Production', null, null],
            ['KNITTING', 'Knitting', 'PROD', 'KNIT'],
            ['MACHINE-ROOM', 'Machine Room', 'KNITTING', 'KNIT'],
            ['PACKING', 'Packing', 'KNITTING', 'KNIT'],
            ['LINKING', 'Linking', 'PACKING', 'KNIT'],
            ['GARMENT', 'Garment', 'PROD', 'GARMENT'],
            ['SALES-MKT', 'Sales & Marketing', null, null],
            ['SALES', 'Sales', 'SALES-MKT', null],
            ['MARKETING', 'Marketing', 'SALES-MKT', null],
        ] as [$code, $name, $parent, $division]) {
            Department::firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                [
                    'name' => $name, 'is_active' => true,
                    'parent_id' => $parent ? Department::query()->where('company_id', $company->id)->where('code', $parent)->value('id') : null,
                    'division_id' => $division ? $divisions[$division]->id : null,
                ],
            );
        }
    }

    private function designations(): void
    {
        foreach ([
            'Accountant', 'Administrative Assistant', 'Administrative Officer', 'Manager', 'Production Manager', 'Supervisor',
            'Machine Operator', 'Machine Technician', 'Linking Operator', 'Packer', 'Sewing Machine Operator', 'Cutter',
            'Helper', 'Quality Checker', 'Storekeeper', 'Sales Officer',
        ] as $name) {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $name));
            if (Designation::query()->where('code', $code)->orWhere('name', $name)->doesntExist()) {
                Designation::create(['code' => $code, 'name' => $name, 'is_active' => true]);
            }
        }
    }

    private function costCentres(Company $company, array $divisions): void
    {
        // [code, name, parent code, division code, is_group]
        foreach ([
            ['BPL-MAIN', 'Main - BPL', null, null, true],
            ['BPL-KNIT-PROD', 'Knitting Production', 'BPL-MAIN', 'KNIT', false],
            ['BPL-KNIT-PACK', 'Knitting Packing', 'BPL-MAIN', 'KNIT', false],
            ['BPL-GARMENT-PROD', 'Garment Production', 'BPL-MAIN', 'GARMENT', false],
            ['BPL-ADMIN', 'Administration', 'BPL-MAIN', 'SHARED', false],
            ['BPL-SHARED-OPS', 'Shared Factory Operations', 'BPL-MAIN', 'SHARED', false],
        ] as [$code, $name, $parent, $division, $group]) {
            CostCentre::firstOrCreate(
                ['company_id' => $company->id, 'code' => $code],
                [
                    'name' => $name, 'is_group' => $group, 'is_active' => true,
                    'parent_id' => $parent ? CostCentre::query()->where('company_id', $company->id)->where('code', $parent)->value('id') : null,
                    'division_id' => $division ? $divisions[$division]->id : null,
                ],
            );
        }
    }

    private function financialYears(Company $company): void
    {
        $exists = FinancialYear::query()->where('company_id', $company->id)->whereDate('start_date', '<=', '2027-03-31')->whereDate('end_date', '>=', '2026-04-01')->exists();
        if ($exists) {
            return;
        }
        FinancialYear::create([
            'company_id' => $company->id, 'name' => '2026/2027', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31',
            'is_current' => ! FinancialYear::query()->where('company_id', $company->id)->where('is_current', true)->exists(),
            'is_closed' => false,
        ]);
    }
}
