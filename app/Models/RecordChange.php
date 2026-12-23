<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['field', 'old_value', 'new_value', 'kind', 'reason', 'decision_id'])]
class RecordChange extends Model
{
    /** The same value written in the standard way, such as "Male" to "M". */
    public const FORMAT = 'format';

    /** The value was wrong, misspelt or needed interpreting. */
    public const CORRECTION = 'correction';

    /** A person corrected it. The decision says who, when and why. */
    public const MANUAL = 'manual';

    public $timestamps = false;
}
