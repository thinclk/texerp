<?php

namespace App\Modules\HR\Enums;

enum EpfStatus: string
{
    case Registered = 'registered';
    case NotRegistered = 'not_registered';

    public function label(): string
    {
        return $this === self::Registered ? 'EPF Registered' : 'Not Registered';
    }
}
