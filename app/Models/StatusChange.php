<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Model;

class StatusChange extends Model
{
    protected $guarded = [];

    protected $casts = [
        'from_status' => RecordStatus::class,
        'to_status' => RecordStatus::class,
        'created_at' => 'datetime',
    ];

    public $timestamps = false;
}
