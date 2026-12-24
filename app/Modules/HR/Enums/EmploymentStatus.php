<?php

namespace App\Modules\HR\Enums;

enum EmploymentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';
    case Resigned = 'resigned';
    case Terminated = 'terminated';
    case Retired = 'retired';

    public function label(): string
    {
        return $this->name;
    }

    public function badge(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'warning',
            self::Inactive => 'neutral',
            default => 'danger',
        };
    }

    /** Statuses that mean the person has left. */
    public function isLeaver(): bool
    {
        return in_array($this, [self::Resigned, self::Terminated, self::Retired], true);
    }
}
