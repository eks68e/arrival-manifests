<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A passport that two offices list and operations has not decided about. Kept up to date by DisputeWatch. */
#[Fillable(['passport_no', 'opened_at'])]
class OpenDispute extends Model
{
    protected $primaryKey = 'passport_no';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;
}
