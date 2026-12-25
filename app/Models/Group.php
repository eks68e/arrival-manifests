<?php

namespace App\Models;

use App\Support\Phrase;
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

    /** A passport that ends sooner after arrival is refused, so that nobody is stuck in the country. */
    public const PASSPORT_MONTHS = 4;

    /** A passport that ends sooner after arrival is accepted with a warning. */
    public const PASSPORT_WARNING_MONTHS = 6;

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

    /** True until the plane lands, in Makkah time. */
    public function isAhead(): bool
    {
        return $this->arrives_at_makkah >= CarbonImmutable::now('Asia/Riyadh')->format('Y-m-d H:i:s');
    }

    /** Whole days on the calendar until the flight arrives: 0 is today. */
    public function daysLeft(): int
    {
        return (int) CarbonImmutable::now('Asia/Riyadh')->startOfDay()->diffInDays(CarbonImmutable::parse($this->arrivalDate(), 'Asia/Riyadh'));
    }

    /** The day of arrival in Makkah time. */
    public function arrivalDate(): string
    {
        return substr($this->arrives_at_makkah, 0, 10);
    }

    /** The first expiry date that is good enough, such as 2027-08-24 for an arrival on 2027-04-24. */
    public function passportValidUntil(): string
    {
        return CarbonImmutable::parse($this->arrivalDate())->addMonthsNoOverflow(self::PASSPORT_MONTHS)->toDateString();
    }

    /** The first expiry date that needs no warning. */
    public function passportSafeFrom(): string
    {
        return CarbonImmutable::parse($this->arrivalDate())->addMonthsNoOverflow(self::PASSPORT_WARNING_MONTHS)->toDateString();
    }

    /** What to tell about a passport that is accepted but ends soon. It is worked out from the date, so it never stops a list. */
    public function passportWarning(?string $expiry): ?string
    {
        return $expiry === null || $expiry < $this->passportValidUntil() || $expiry >= $this->passportSafeFrom() ? null
            : __('The passport expires on :expiry, less than :months months after arrival on :arrival. The person is accepted, but should renew it before travelling.', ['expiry' => Phrase::keepDateOrder($expiry), 'months' => self::PASSPORT_WARNING_MONTHS, 'arrival' => Phrase::keepDateOrder($this->arrivalDate())]);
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
