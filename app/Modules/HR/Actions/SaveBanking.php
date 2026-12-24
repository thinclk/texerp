<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Enums\PaymentMethod;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeBanking;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\EmployeeRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Payment and statutory references (hr.banking.update). Secret fields are WRITE-ONLY from the UI's point of view:
 * a blank value keeps the stored one, `clear` lists fields to erase. Values are encrypted at rest and the audit
 * log records only WHICH fields changed.
 */
class SaveBanking
{
    public const SECRET = ['account_number', 'iban', 'etf_reference', 'tax_id'];

    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Employee $employee, array $input): EmployeeBanking
    {
        $this->access->ensure($actor, 'hr.banking.update', $employee);
        $data = EmployeeRules::normalise($input);
        if (isset($data['iban'])) {
            $data['iban'] = strtoupper(str_replace(' ', '', $data['iban']));
        }
        $v = Validator::make($data, [
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'account_holder_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \-]{4,40}$/'],
            'iban' => ['nullable', 'string', 'regex:/^[A-Z]{2}[0-9A-Z]{13,32}$/'],
            'etf_reference' => ['nullable', 'string', 'max:40'],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'clear' => ['nullable', 'array'],
            'clear.*' => [Rule::in(['payment_method', 'bank_name', 'bank_branch', 'account_holder_name', ...self::SECRET])],
        ])->validate();

        return DB::transaction(function () use ($actor, $employee, $v) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $row = EmployeeBanking::query()->where('employee_id', $employee->id)->first() ?? new EmployeeBanking(['employee_id' => $employee->id]);

            $changed = [];
            foreach (['payment_method', 'bank_name', 'bank_branch', 'account_holder_name', ...self::SECRET] as $field) {
                if (in_array($field, $v['clear'] ?? [], true)) {
                    if ($row->getRawOriginal($field) !== null || $row->$field !== null) {
                        $row->$field = null;
                        $changed[] = $field;
                    }
                } elseif (isset($v[$field])) {
                    $new = $v[$field];
                    $old = $row->$field;
                    if ((string) ($old instanceof \BackedEnum ? $old->value : $old) !== (string) $new) {
                        $row->$field = $new;
                        $changed[] = $field;
                    }
                }
            }
            if ($changed !== [] || ! $row->exists) {
                $row->save();
                $this->audit->record('hr.banking.updated', $row, null, ['fields_changed' => $changed], $actor, $employee->label());
            }

            return $row;
        });
    }
}
