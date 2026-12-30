<?php

namespace App\Modules\Leave\Masters;

use App\Modules\HR\Masters\HrMaster;
use App\Modules\HR\Models\EmploymentType;
use App\Modules\Leave\Actions\SaveLeaveType;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Organisation\Models\OrgModel;

class LeaveTypeMaster extends HrMaster
{
    public static function workspace(): array
    {
        return ['Leave & Overtime', 'hr-leave'];
    }

    public static function key(): string
    {
        return 'leave-types';
    }

    public static function routePrefix(): string
    {
        return 'leave';
    }

    public static function model(): string
    {
        return LeaveType::class;
    }

    public static function title(): string
    {
        return 'Leave Types';
    }

    public static function noun(): string
    {
        return 'leave type';
    }

    public static function permission(): string
    {
        return 'leave.types';
    }

    public static function saveAction(): string
    {
        return SaveLeaveType::class;
    }

    public static function columns(): array
    {
        return ['code' => ['label' => 'Code', 'sort' => 'code'], 'name' => ['label' => 'Name', 'sort' => 'name'], 'pay_type' => ['label' => 'Pay'], 'annual_entitlement' => ['label' => 'Days a year']];
    }

    public static function cell(OrgModel $record, string $column): string
    {
        return match ($column) {
            'pay_type' => LeaveType::PAY_TYPES[$record->pay_type] ?? 'Not confirmed',
            'annual_entitlement' => $record->annual_entitlement === null ? 'Not confirmed' : (string) (float) $record->annual_entitlement,
            default => parent::cell($record, $column),
        };
    }

    public static function defaults(): array
    {
        return ['allows_half_day' => true, 'requires_balance' => true, 'accrual_method' => 'annual'];
    }

    public static function fields(): array
    {
        $check = fn (string $name, string $label) => ['name' => $name, 'label' => $label, 'type' => 'checkbox'];
        $number = fn (string $name, string $label, ?string $hint = null) => ['name' => $name, 'label' => $label, 'type' => 'number', 'hint' => $hint];
        [$code, $name, $description] = parent::fields();

        return [
            $code, $name,
            ['name' => 'pay_type', 'label' => 'Pay treatment', 'type' => 'select', 'hint' => 'Leave cannot be approved until this is decided.'],
            $number('paid_percent', 'Paid percentage (partly paid only)'),
            $number('annual_entitlement', 'Days a year (optional)', 'Leave empty until the entitlement is confirmed.'),
            ['name' => 'accrual_method', 'label' => 'How the entitlement is given', 'type' => 'select', 'required' => true],
            $number('carry_forward_max', 'Most days carried forward (optional)'),
            $number('carry_forward_expiry_months', 'Carried days expire after months (optional)'),
            ['name' => 'employment_category', 'label' => 'Only for category (optional)', 'type' => 'select'],
            ['name' => 'employment_type_id', 'label' => 'Only for employment type (optional)', 'type' => 'select'],
            $number('min_service_months', 'Months of service needed (optional)'),
            $check('allows_half_day', 'Half days allowed'),
            $check('requires_balance', 'Needs an available balance'),
            $check('allow_negative', 'Balance may go below zero'),
            $check('requires_document', 'Supporting document required'),
            $check('counts_off_days', 'Weekly offs and holidays count as leave'),
            $description,
        ];
    }

    public static function options(string $field, ?OrgModel $record = null): array
    {
        return match ($field) {
            'pay_type' => LeaveType::PAY_TYPES,
            'accrual_method' => LeaveType::ACCRUALS,
            'employment_category' => ['temporary' => 'Temporary', 'permanent' => 'Permanent'],
            'employment_type_id' => EmploymentType::query()->orderBy('name')->pluck('name', 'id')->all(),
            default => [],
        };
    }
}
