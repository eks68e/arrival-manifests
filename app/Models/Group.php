<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    use BelongsToOffice;

    protected $guarded = [];

    /** Shown in addresses, such as /flights/NHO-G1. */
    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function airportName(): string
    {
        return match ($this->airport) {
            'JED' => __('Jeddah (JED)'),
            'MED' => __('Madinah (MED)'),
            default => $this->airport,
        };
    }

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
