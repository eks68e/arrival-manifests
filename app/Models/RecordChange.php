<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecordChange extends Model
{
    /** The same value written in the standard way, such as "Male" to "M". */
    public const FORMAT = 'format';

    /** The value was wrong, misspelt or needed interpreting. */
    public const CORRECTION = 'correction';

    protected $guarded = [];

    public $timestamps = false;
}
