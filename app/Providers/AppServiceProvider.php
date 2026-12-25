<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Permissions that are not about one list or record. The others are in app/Policies. */
    public function boot(): void
    {
        // A value we forgot to allow must fail loudly, never disappear. This also holds in production.
        Model::preventSilentlyDiscardingAttributes();
        // While developing, stop on repeated queries and misspelt fields.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());

        // A date that is counted from never changes itself, so one page cannot move a date for the next line.
        Date::use(CarbonImmutable::class);

        // migrate:fresh and the like would delete every pilgrim.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // ProtectPages gives each answer its own number. A page made outside a request has none.
        View::share('nonce', '');

        // Every list uses our own page links, also when a view forgets to name them.
        Paginator::defaultView('pagination');

        // Reading a file is heavy work, so one person can upload ten times a minute.
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id)
            ->response(fn (Request $request, array $headers) => back()->withErrors([
                'file' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $headers['Retry-After']]),
            ])));

        // Anyone on the internet can send this form, so one address gets five tries in ten minutes.
        RateLimiter::for('password-requests', fn (Request $request) => Limit::perMinutes(10, 5)->by((string) $request->ip())
            ->response(fn (Request $request, array $headers) => back()->withInput()->withErrors([
                'name' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => $headers['Retry-After']]),
            ])));

        Gate::define('manage-users', fn (User $user) => $user->hasRole(Role::Administrator));
        Gate::define('manage-offices', fn (User $user) => $user->hasRole(Role::Reviewer));
        Gate::define('manage-groups', fn (User $user) => $user->hasRole(Role::Reviewer));
        Gate::define('view-centers', fn (User $user) => $user->hasRole(Role::Reviewer));
        Gate::define('view-disputes', fn (User $user) => in_array($user->role, [Role::DataEntry, Role::Supervisor, Role::Reviewer], true));
        Gate::define('settle-disputes', fn (User $user) => $user->hasRole(Role::Reviewer));

        View::composer('layout', function ($view) {
            if ($user = auth()->user()) {
                $view->with('navigation', Navigation::for($user));
            }
        });
    }
}
