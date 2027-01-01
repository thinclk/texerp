<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Models\EmployeeGrade;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\EmployeeRules;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enters many existing employees from spreadsheet rows. Every row goes through CreateEmployee (same rules,
 * permissions, numbering and audit). All or nothing: one bad row and nothing is saved.
 */
class ImportEmployees
{
    public const MAX_ROWS = 1000;

    /** Column heading => example of what goes in it. */
    public const COLUMNS = [
        'employee_code' => 'existing code; blank = next in series', 'employee_number' => '', 'salutation' => 'Mr', 'first_name' => 'required', 'middle_name' => '', 'last_name' => '',
        'category' => 'required: permanent or temporary', 'status' => 'blank = active', 'date_of_joining' => 'required: 2025-03-31', 'confirmation_date' => 'permanent only',
        'division' => 'required: code or name', 'department' => 'required: code or name', 'section' => '', 'location' => '', 'designation' => '', 'grade' => '',
        'employment_type' => 'required: code or name', 'gender' => 'male / female / other', 'date_of_birth' => '', 'nic_number' => '', 'passport_number' => '', 'nationality' => '',
        'religion' => 'Buddhism / Hinduism / Islam / Roman Catholic / Christianity / Other', 'marital_status' => '', 'blood_group' => '', 'mobile' => '', 'personal_email' => '', 'company_email' => '', 'current_address' => '', 'permanent_address' => '',
        'emergency_name' => '', 'emergency_phone' => '', 'emergency_relationship' => '', 'epf_status' => 'registered / not_registered / blank', 'epf_number' => '', 'device_id' => 'attendance machine ID',
    ];

    private const DATES = ['date_of_joining', 'confirmation_date', 'date_of_birth'];

    public function __construct(private readonly EmployeeAccess $access, private readonly CreateEmployee $create) {}

    /**
     * @param  array<int, list<string>>  $rows  row number => cells; the first row holds the column headings
     * @return array{total: int, errors: list<string>, saved: int}
     */
    public function execute(User $actor, array $rows, bool $checkOnly = false): array
    {
        $this->access->ensure($actor, 'hr.employees.create');
        $this->access->ensure($actor, 'hr.employees.enter-existing');

        $headings = array_map(fn ($h) => trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($h)), '_'), $rows === [] ? [] : $rows[array_key_first($rows)]);
        unset($rows[array_key_first($rows) ?? 0]); // not array_shift: the keys are the spreadsheet's row numbers
        if ($unknown = array_diff(array_filter($headings), array_keys(self::COLUMNS))) {
            $this->refuse('Unknown column(s): '.implode(', ', $unknown).'. Use the headings of the template.');
        }
        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            $this->refuse($rows === [] ? 'The file has no employee rows.' : 'At most '.self::MAX_ROWS.' employees per file.');
        }
        (int) ini_get('max_execution_time') > 0 && @set_time_limit(300);

        $errors = [];
        DB::beginTransaction();
        try {
            foreach ($rows as $number => $cells) {
                $row = [];
                foreach ($headings as $i => $heading) {
                    $row[$heading] = $cells[$i] ?? '';
                }
                try {
                    $this->create->execute($actor, $this->input($actor, $row));
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $messages) {
                        $errors[] = "Row {$number}: {$messages[0]}";
                    }
                } catch (DomainException $e) {
                    $errors[] = "Row {$number}: {$e->getMessage()}";
                }
            }
            $errors === [] && ! $checkOnly ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['total' => count($rows), 'errors' => $errors, 'saved' => $errors === [] && ! $checkOnly ? count($rows) : 0];
    }

    /** One spreadsheet row as CreateEmployee input. */
    private function input(User $actor, array $row): array
    {
        $row = array_filter($row, fn ($v) => $v !== '');
        foreach (self::DATES as $field) {
            if (isset($row[$field])) {
                $row[$field] = $this->date($field, $row[$field]);
            }
        }
        foreach (['gender' => EmployeeRules::GENDERS, 'marital_status' => EmployeeRules::MARITAL, 'religion' => EmployeeRules::RELIGIONS] as $field => $choices) {
            if (isset($row[$field])) {
                foreach ($choices as $value => $label) {
                    if (in_array(mb_strtolower($row[$field]), [$value, mb_strtolower($label)], true)) {
                        $row[$field] = $value;
                    }
                }
            }
        }
        foreach (['category', 'status', 'epf_status'] as $field) {
            if (isset($row[$field])) {
                $row[$field] = str_replace(' ', '_', mb_strtolower($row[$field]));
            }
        }
        $lookups = [
            'division' => [BusinessDivision::class, 'division_id'], 'department' => [Department::class, 'department_id'],
            'section' => [OperationalSection::class, 'section_id'], 'location' => [Location::class, 'location_id'],
            'designation' => [Designation::class, 'designation_id'], 'grade' => [EmployeeGrade::class, 'grade_id'],
            'employment_type' => [EmploymentType::class, 'employment_type_id'],
        ];
        foreach ($lookups as $column => [$model, $key]) {
            if (isset($row[$column])) {
                $matches = $model::query()->where(fn ($q) => $q->where('code', $row[$column])->orWhere('name', $row[$column]))->limit(2)->pluck('id');
                if ($matches->count() !== 1) {
                    $this->refuse(($matches->isEmpty() ? 'No ' : 'More than one ').str_replace('_', ' ', $column)." matches \"{$row[$column]}\".");
                }
                $row[$key] = $matches->first();
            }
        }

        $input = array_diff_key($row, $lookups + array_flip(['category', 'emergency_name', 'emergency_phone', 'emergency_relationship', 'epf_number', 'device_id']));
        $input += ['mode' => 'existing', 'employment_category' => $row['category'] ?? null];
        if (isset($row['epf_number'])) {
            $input['epf_membership_number'] = $row['epf_number'];
        }
        if (isset($row['emergency_name']) || isset($row['emergency_phone'])) {
            $input['emergency_contacts'] = [['name' => $row['emergency_name'] ?? null, 'phone' => $row['emergency_phone'] ?? null, 'relationship' => $row['emergency_relationship'] ?? null]];
        }
        if (isset($row['device_id'])) {
            $input['device_ids'] = [['device_label' => 'default', 'identifier' => $row['device_id']]];
        }

        return $input;
    }

    /** Accepts 2025-03-31, 31/03/2025 and the day number Excel stores for a date cell. */
    private function date(string $field, string $value): string
    {
        if (preg_match('/^\d{4,5}(\.\d+)?$/', $value) && (float) $value > 1000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && \DateTimeImmutable::getLastErrors() === false) {
                return $date->format('Y-m-d');
            }
        }
        $this->refuse(str_replace('_', ' ', $field)." \"{$value}\" is not a date. Use 2025-03-31 or 31/03/2025.");
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
