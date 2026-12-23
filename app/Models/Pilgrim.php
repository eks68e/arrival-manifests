<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pilgrim extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'office_id' => 'integer'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
