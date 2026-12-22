<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Office extends Model
{
    protected $guarded = [];

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    public function currentImport(): HasOne
    {
        return $this->hasOne(ManifestImport::class)->where('is_current', true);
    }
}
