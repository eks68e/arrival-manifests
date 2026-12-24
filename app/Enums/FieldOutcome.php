<?php

namespace App\Enums;

/** What happened to one value between the office's file and our result. */
enum FieldOutcome: string
{
    case Problem = 'problem';
    case Fixed = 'fixed';
    case Manual = 'manual';
    case Format = 'format';
    case Unchanged = 'unchanged';
    case NotGiven = 'not_given';

    /** The values differ and nothing says why. This must never happen, and a test checks it. */
    case Unexplained = 'unexplained';

    /** Corrected, or a person has to look at it. The audit page opens with these; the record's own page and the Excel file show every value. */
    public function needsReading(): bool
    {
        return in_array($this, [self::Problem, self::Fixed, self::Manual, self::Unexplained], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Problem => __('Needs attention'),
            self::Fixed => __('Fixed'),
            self::Manual => __('Corrected by a person'),
            self::Format => __('Format only'),
            self::Unchanged => __('Unchanged'),
            self::NotGiven => __('Not given'),
            self::Unexplained => __('Changed without a recorded reason'),
        };
    }
}
