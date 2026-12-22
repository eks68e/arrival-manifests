<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'email', 'password', 'role', 'office_id', 'is_active'])]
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
