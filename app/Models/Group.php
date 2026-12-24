<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of one office on one flight, from groups.csv.
 *
 * @property int $confirmed counted by OfficeSummary
 * @property int $waiting counted by OfficeSummary
 */
#[Fillable(['office_id', 'code', 'capacity', 'flight_no', 'arrives_at_makkah', 'airport'])]
class Group extends Model
{
    use BelongsToOffice;

    /** So that nobody is stuck in the country with a passport that ends just after arrival. */
    public const PASSPORT_MONTHS = 6;

    /** An approved list can be changed until this long before the flight arrives. */
    public const CHANGES_CLOSE_HOURS = 24;

    /** Shown in addresses, such as /flights/NHO-G1. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** The airport as people know it. A new airport shows its code. */
    public function airportName(): string
    {
        return match ($this->airport) {
            'JED' => __('Jeddah (JED)'),
            'MED' => __('Madinah (MED)'),
            default => $this->airport,
        };
    }

    /** The day of arrival in Makkah time. */
    public function arrivalDate(): string
    {
        return substr($this->arrives_at_makkah, 0, 10);
    }

    /** The first expiry date that is good enough, such as 2027-10-24 for an arrival on 2027-04-24. */
    public function passportValidUntil(): string
    {
        return CarbonImmutable::parse($this->arrivalDate())->addMonthsNoOverflow(self::PASSPORT_MONTHS)->toDateString();
    }

    /** The last moment for a change to an approved list. We know when a flight arrives, not when it leaves. */
    public function changesCloseAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->arrives_at_makkah, 'Asia/Riyadh')->subHours(self::CHANGES_CLOSE_HOURS);
    }

    /** The same moment for use inside a sentence. The invisible marks stop Arabic text from turning the date around. */
    public function closingTime(): string
    {
        return "\u{2066}".$this->changesCloseAt()->format('Y-m-d H:i')."\u{2069}";
    }

    public function changesAreClosed(): bool
    {
        return $this->changesCloseAt()->isPast();
    }

    /** Makkah time as "2027-04-24 14:20". */
    public function arrival(): string
    {
        return substr($this->arrives_at_makkah, 0, 16);
    }
}
