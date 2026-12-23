<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['passport_no', 'office_id', 'group_id', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'passport_expires', 'is_active'])]
class Pilgrim extends Model
{
    protected $casts = ['is_active' => 'boolean', 'office_id' => 'integer'];

    /**
     * The group, and through it the flight and the arrival time.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
