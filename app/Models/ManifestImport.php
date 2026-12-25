<?php

namespace App\Models;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One uploaded file, which is an office's list. The stage is not fillable: only ListWorkflow moves a list. */
#[Fillable(['office_id', 'file_layout_id', 'filename', 'sha256', 'stored_path', 'declared_total', 'skipped_lines', 'people_summary', 'second_check', 'assigned_to'])]
class ManifestImport extends Model
{
    use BelongsToOffice;

    /** Every new list starts with the office. */
    protected $attributes = ['stage' => 'with_office'];

    protected $casts = [
        'is_current' => 'boolean',
        'withdrawn_at' => 'datetime',
        'stage' => ListStage::class,
        'skipped_lines' => 'array',
        'people_summary' => 'array',
        'second_check' => 'array',
    ];

    /** What happened to a file that is no longer the current list. */
    public function endedAs(): string
    {
        return $this->withdrawn_at ? __('Deleted') : __('Replaced');
    }

    /**
     * Every row of the file, including refused and repeated ones.
     *
     * @return HasMany<ImportRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(ImportRecord::class);
    }

    /**
     * How the columns of this file were read. Empty for the three offices with their own parser.
     *
     * @return BelongsTo<FileLayout, $this>
     */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(FileLayout::class, 'file_layout_id');
    }

    /**
     * The data entry person the supervisor gave the returned list to.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Changes data entry asked for: to an approved list, or to a person the system refused.
     *
     * @return HasMany<ChangeRequest, $this>
     */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(ChangeRequest::class);
    }

    /**
     * The flights of the people on this list, the earliest first.
     *
     * @return Collection<int, Group>
     */
    public function flights(): Collection
    {
        return Group::whereIn('id', $this->records()->whereNull('removed_reason')->whereNotNull('group_id')->select('group_id'))->orderBy('arrives_at_makkah')->get();
    }

    /**
     * People whose problems are not settled yet.
     *
     * @return HasMany<ImportRecord, $this>
     */
    public function openProblems(): HasMany
    {
        return $this->records()->where('status', RecordStatus::Waiting);
    }
}
