<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    protected $guarded = [];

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
