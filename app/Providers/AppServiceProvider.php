<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Permissions that are not about one list or record. The others are in app/Policies. */
    public function boot(): void
    {
        Gate::define('manage-users', fn (User $user) => $user->hasRole(Role::Administrator));
        Gate::define('settle-disputes', fn (User $user) => $user->hasRole(Role::Reviewer));
        Gate::define('answer-change-requests', fn (User $user) => $user->hasRole(Role::Reviewer));
    }
}
