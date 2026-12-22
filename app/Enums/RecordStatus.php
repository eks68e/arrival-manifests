<?php

namespace App\Enums;

enum RecordStatus: string
{
    case Accepted = 'accepted';
    case Fixed = 'fixed';
    case Waiting = 'waiting';
    case Refused = 'refused';
    case Duplicate = 'duplicate';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => __('Accepted'),
            self::Fixed => __('Fixed by the system'),
            self::Waiting => __('Waiting for a person'),
            self::Refused => __('Refused'),
            self::Duplicate => __('Repeated row'),
            self::Removed => __('Taken off the list'),
        };
    }

    /** Only confirmed records become pilgrims. */
    public function isConfirmed(): bool
    {
        return $this === self::Accepted || $this === self::Fixed;
    }
}
