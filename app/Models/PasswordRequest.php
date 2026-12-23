<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Somebody who cannot log in asks for a new password. Everything in it was typed by a stranger until an administrator checks it. */
#[Fillable(['name', 'role', 'office_number', 'created_at'])]
class PasswordRequest extends Model
{
    public const OPEN = 'open';

    public const DONE = 'done';

    public const DECLINED = 'declined';

    public $timestamps = false;

    protected $attributes = ['status' => self::OPEN];

    protected $casts = ['role' => Role::class, 'office_number' => 'integer', 'handled_at' => 'datetime', 'created_at' => 'datetime'];

    /**
     * The center with the number that was typed. Empty when there is none.
     *
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'office_number', 'number');
    }

    /**
     * The account that got a new password.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The administrator who answered.
     *
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * Active accounts with the same role and center. The name is only a hint, because people spell it differently.
     *
     * @return Builder<User>
     */
    public function accounts(): Builder
    {
        return User::where('is_active', true)->where('role', $this->role)
            ->when($this->role->belongsToOffice(), fn (Builder $query) => $query->whereRelation('office', 'number', $this->office_number))
            ->orderBy('username');
    }

    /** True when the typed name fits this account, so the page can choose it first. */
    public function looksLike(User $user): bool
    {
        $typed = mb_strtolower(trim($this->name));

        return in_array($typed, [mb_strtolower($user->name), $user->handle(), $user->username], true);
    }

    /** The state in the language of the reader. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::DONE => __('New password set'),
            self::DECLINED => __('Declined'),
            default => __('Waiting for an administrator'),
        };
    }
}
