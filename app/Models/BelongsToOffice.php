<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shared by everything that holds pilgrims of one office. */
trait BelongsToOffice
{
    /**
     * The office these pilgrims belong to.
     *
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * Every list of rows starts here. Only operations sees more than one office.
     *
     * @param  Builder<covariant Model>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            Role::Reviewer => null,
            Role::DataEntry, Role::Supervisor => $query->where($this->qualifyColumn('office_id'), $user->office_id),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
