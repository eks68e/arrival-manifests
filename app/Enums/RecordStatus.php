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

    /** Somebody still has to look at these. */
    public const OPEN = [self::Waiting, self::Refused];

    /** Only these become pilgrims. */
    public const CONFIRMED = [self::Accepted, self::Fixed];

    /** Kept, but not people of the list. */
    public const NOT_COUNTED = [self::Duplicate, self::Removed];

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
        return in_array($this, self::CONFIRMED, true);
    }
}
