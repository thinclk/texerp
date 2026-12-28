<?php

namespace App\Modules\HR\Enums;

enum SeriesKey: string
{
    case TemporaryEmployee = 'temporary_employee';
    case PermanentEmployee = 'permanent_employee';
    case EpfNumber = 'epf_number';

    public function label(): string
    {
        return match ($this) {
            self::TemporaryEmployee => 'Temporary Employee ID',
            self::PermanentEmployee => 'Permanent Employee ID',
            self::EpfNumber => 'EPF Membership Number',
        };
    }

    /** @return array{prefix: string, digits: int} */
    public function defaults(): array
    {
        return match ($this) {
            self::TemporaryEmployee => ['prefix' => 'HR-EMP-T-', 'digits' => 5],
            self::PermanentEmployee => ['prefix' => 'HR-EMP-', 'digits' => 5],
            self::EpfNumber => ['prefix' => '', 'digits' => 3],
        };
    }
}
