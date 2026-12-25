<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A large file on its way in. Small files are imported at once and never get here. */
#[Fillable(['office_id', 'user_id', 'filename', 'stored_path', 'replaces_work', 'layout', 'locale'])]
class Upload extends Model
{
    public const WAITING = 'waiting';

    public const WORKING = 'working';

    public const DONE = 'done';

    public const FAILED = 'failed';

    /** After this time a file that is still "working" was interrupted, for example because the server stopped. */
    public const LONGEST_MINUTES = 15;

    protected $attributes = ['status' => self::WAITING];

    protected $casts = ['replaces_work' => 'boolean', 'layout' => 'array', 'started_at' => 'datetime'];

    /** @return BelongsTo<Office, $this> */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ManifestImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    /** @param Builder<Upload> $query */
    public function scopeUnfinished(Builder $query): void
    {
        $query->whereIn('status', [self::WAITING, self::WORKING])->where('created_at', '>', now()->subMinutes(self::LONGEST_MINUTES));
    }

    public function wasInterrupted(): bool
    {
        return in_array($this->status, [self::WAITING, self::WORKING], true) && $this->created_at->lt(now()->subMinutes(self::LONGEST_MINUTES));
    }
}
