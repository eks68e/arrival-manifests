<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManifestImport extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_current' => 'boolean',
        'skipped_lines' => 'array',
        'people_summary' => 'array',
    ];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(ImportRecord::class);
    }
}
