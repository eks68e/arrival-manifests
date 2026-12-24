<?php

namespace App\Models;

use App\Enums\ChangeKind;
use App\Enums\ListStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['office_id', 'import_record_id', 'group_id', 'kind', 'changes', 'reason', 'status', 'requested_by', 'document_path', 'document_name'])]
class ChangeRequest extends Model
{
    use BelongsToOffice;

    public const WITH_SUPERVISOR = 'with_supervisor';

    /** The supervisor passed it on, and operations has to answer. */
    public const OPEN = 'open';

    public const AGREED = 'agreed';

    public const DECLINED = 'declined';

    public const UNANSWERED = [self::WITH_SUPERVISOR, self::OPEN];

    protected $casts = ['kind' => ChangeKind::class, 'changes' => 'array', 'answered_at' => 'datetime'];

    /**
     * The list the request is about.
     *
     * @return BelongsTo<ManifestImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    /**
     * The person it is about. Empty when it is about the whole list.
     *
     * @return BelongsTo<ImportRecord, $this>
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ImportRecord::class, 'import_record_id');
    }

    /**
     * The group that needs more places. Empty for every other request.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * Requests that change the list itself. One for more places, or about a pilgrim of two offices, stays valid when
     * the office sends a new file, and does not hold the list back.
     *
     * @param  Builder<ChangeRequest>  $query
     */
    public function scopeAboutTheList(Builder $query): void
    {
        $query->whereNotIn('kind', [ChangeKind::Places, ChangeKind::Claim]);
    }

    /**
     * The data entry person who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * The supervisor who passed it on to operations.
     *
     * @return BelongsTo<User, $this>
     */
    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_by');
    }

    /**
     * Who agreed or declined.
     *
     * @return BelongsTo<User, $this>
     */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /** Places and pilgrims of two offices belong to operations, and so does an approved list. A refused person on an open list is settled in the office. */
    public function needsOperations(): bool
    {
        return in_array($this->kind, [ChangeKind::Places, ChangeKind::Claim], true) || $this->import->stage === ListStage::Approved;
    }

    /** Who has to act now, in the language of the reader. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::WITH_SUPERVISOR => __('Waiting for the supervisor'),
            self::AGREED => __('Agreed'),
            self::DECLINED => __('Declined'),
            default => __('Waiting for operations'),
        };
    }
}
