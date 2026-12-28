<?php

namespace App\Modules\HR\Enums;

/** Whether an employee has been confirmed. Independent of EPF registration, employment type and pay basis. */
enum EmploymentCategory: string
{
    case Temporary = 'temporary';
    case Permanent = 'permanent';

    public function label(): string
    {
        return $this->name;
    }

    public function badge(): string
    {
        return $this === self::Permanent ? 'success' : 'warning';
    }
}
