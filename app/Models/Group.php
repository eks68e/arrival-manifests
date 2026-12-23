<?php

namespace App\Models;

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

    /** Makkah time as "2027-04-24 14:20". */
    public function arrival(): string
    {
        return substr($this->arrives_at_makkah, 0, 16);
    }
}
