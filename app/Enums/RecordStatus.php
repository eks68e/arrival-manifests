<?php

namespace App\Enums;

enum RecordStatus: string
{
    case Accepted = 'accepted';
    case Fixed = 'fixed';
    case Waiting = 'waiting';
    case Refused = 'refused';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Accepted',
            self::Fixed => 'Fixed by the system',
            self::Waiting => 'Waiting for a person',
            self::Refused => 'Refused',
            self::Duplicate => 'Repeated row',
        };
    }

    /** Only confirmed records become pilgrims. */
    public function isConfirmed(): bool
    {
        return $this === self::Accepted || $this === self::Fixed;
    }
}
