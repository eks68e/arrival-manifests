<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportRecord extends Model
{
    protected $guarded = [];

    protected $casts = ['raw' => 'array', 'status' => RecordStatus::class];

    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(RecordChange::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(RecordIssue::class);
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(StatusChange::class);
    }
}
