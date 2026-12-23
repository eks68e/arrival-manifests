<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['passport_no', 'office_id', 'travels'])]
class PassportRuling extends Model
{
    protected $casts = ['travels' => 'boolean'];
}
