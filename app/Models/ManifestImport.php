<?php

namespace App\Models;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManifestImport extends Model
{
    use BelongsToOffice;

    protected $guarded = [];

    protected $casts = [
        'is_current' => 'boolean',
        'stage' => ListStage::class,
        'skipped_lines' => 'array',
        'people_summary' => 'array',
    ];

    public function records(): HasMany
    {
        return $this->hasMany(ImportRecord::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class);
    }

    /** People whose problems are not settled yet. */
    public function openProblems(): HasMany
    {
        return $this->records()->where('status', RecordStatus::Waiting);
    }
}
