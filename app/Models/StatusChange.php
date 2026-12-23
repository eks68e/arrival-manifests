<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['import_record_id', 'manifest_import_id', 'from_status', 'to_status', 'created_at'])]
class StatusChange extends Model
{
    protected $casts = [
        'from_status' => RecordStatus::class,
        'to_status' => RecordStatus::class,
        'created_at' => 'datetime',
    ];

    public $timestamps = false;
}
