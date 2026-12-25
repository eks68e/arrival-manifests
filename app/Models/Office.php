<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['code', 'name', 'dial_code'])]
class Office extends Model
{
    /**
     * The offices whose people this person may see: an office only itself, operations all of them.
     *
     * @param  Builder<Office>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when($user->role?->belongsToOffice(), fn ($own) => $own->whereKey($user->office_id))->orderBy('number');
    }

    /**
     * The groups operations gave this office, from groups.csv.
     *
     * @return HasMany<Group, $this>
     */
    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    /**
     * The people of this office who can log in.
     *
     * @return HasMany<User, $this>
     */
    public function staff(): HasMany
    {
        return $this->hasMany(User::class)->where('is_active', true);
    }

    /**
     * The one list that counts now. Older files are kept as history.
     *
     * @return HasOne<ManifestImport, $this>
     */
    public function currentImport(): HasOne
    {
        return $this->hasOne(ManifestImport::class)->where('is_current', true);
    }
}
