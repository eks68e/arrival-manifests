<?php

namespace App\Models;

use App\Enums\RecordStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row of a file. The status is not fillable: only ListReconciler decides it.
 *
 * @property-read int $corrections_count counted by ListReconciler
 */
#[Fillable([
    'manifest_import_id', 'office_id', 'position', 'source_ref', 'raw', 'passport_no', 'passport_expires', 'name', 'name_ar',
    'sex', 'birth_date', 'nationality', 'mobile', 'group_id', 'removed_reason', 'is_added', 'passport_confirmed',
])]
class ImportRecord extends Model
{
    use BelongsToOffice;

    protected $casts = ['raw' => 'array', 'status' => RecordStatus::class, 'is_added' => 'boolean', 'passport_confirmed' => 'boolean'];

    /**
     * The people whose name or passport holds these letters.
     *
     * @param  Builder<ImportRecord>  $query
     * @param  bool  $withPlace  also look in the line of the file, such as "Line 38"
     */
    public function scopeSearch(Builder $query, string $text, bool $withPlace = false): void
    {
        $query->where(fn (Builder $any) => $any->whereLike('name', "%{$text}%")->orWhereLike('name_ar', "%{$text}%")->orWhereLike('passport_no', "%{$text}%")
            ->when($withPlace, fn (Builder $place) => $place->orWhereLike('source_ref', "%{$text}%")));
    }

    /**
     * The file this row arrived in.
     *
     * @return BelongsTo<ManifestImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    /**
     * The group from groups.csv. Empty while the group is not known.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The row we kept, when this one is a repeat.
     *
     * @return BelongsTo<self, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /**
     * The repeats of this row.
     *
     * @return HasMany<self, $this>
     */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    /**
     * Every value that was changed: what it was, what it became and why.
     *
     * @return HasMany<RecordChange, $this>
     */
    public function changes(): HasMany
    {
        return $this->hasMany(RecordChange::class);
    }

    /**
     * The problems that keep this person from being accepted.
     *
     * @return HasMany<RecordIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(RecordIssue::class);
    }

    /** Only for confirmed people. The others have a problem that comes first. */
    public function passportWarning(): ?string
    {
        return $this->status->isConfirmed() ? $this->group?->passportWarning($this->passport_expires) : null;
    }

    /**
     * How the state of this row changed over time.
     *
     * @return HasMany<StatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(StatusChange::class);
    }
}
