<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'office_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => true];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    public function receivedMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'recipient_id');
    }

    /** The name part of the username: "eyad" in sp-eyad-1. */
    public function handle(): string
    {
        return explode('-', (string) $this->username)[1] ?? '';
    }

    /** Active people this user may write to. Office staff reach their own office, operations and administrators. */
    public function scopeReachableBy(Builder $query, User $user): void
    {
        $query->where('is_active', true)->whereNotNull('role')->whereKeyNot($user->id)
            ->when($user->office_id, fn ($q, $office) => $q->where(fn ($w) => $w->whereNull('office_id')->orWhere('office_id', $office)));
    }

    /** True for staff of this office. Operations and administrators belong to none. */
    public function worksFor(int $officeId): bool
    {
        return $this->role?->belongsToOffice() === true && $this->office_id === $officeId;
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'role' => Role::class, 'is_active' => 'boolean', 'office_id' => 'integer'];
    }
}
