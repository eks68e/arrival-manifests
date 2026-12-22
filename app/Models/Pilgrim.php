<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pilgrim extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'office_id' => 'integer'];
}
