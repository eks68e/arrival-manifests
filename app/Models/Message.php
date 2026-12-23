<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sender_id', 'recipient_id', 'body', 'created_at'])]
class Message extends Model
{
    protected $casts = ['read_at' => 'datetime', 'created_at' => 'datetime'];

    public $timestamps = false;

    /**
     * Who wrote it.
     *
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Who it is for.
     *
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Everything two people wrote to each other.
     *
     * @param  Builder<Message>  $query
     */
    public function scopeBetween(Builder $query, User $one, User $other): void
    {
        $query->where(fn ($q) => $q
            ->where(fn ($a) => $a->where('sender_id', $one->id)->where('recipient_id', $other->id))
            ->orWhere(fn ($b) => $b->where('sender_id', $other->id)->where('recipient_id', $one->id)));
    }
}
