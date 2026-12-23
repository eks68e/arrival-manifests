<?php

namespace App\Approval;

use App\Enums\Role;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Collection;

/** Tells people what happened. Called inside the same transaction as the step itself. */
class Notifier
{
    /**
     * @param  Collection<int, User>  $people
     * @param  array<string, string>  $params
     */
    public function tell(Collection $people, string $title, array $params, string $url, ?string $body = null): void
    {
        foreach ($people->unique('id') as $person) {
            Notice::create(['user_id' => $person->id, 'title' => $title, 'params' => $params, 'body' => $body, 'url' => $url, 'created_at' => now()]);
        }
    }

    /** @return Collection<int, User> */
    public function office(int $officeId, Role ...$roles): Collection
    {
        return User::where('is_active', true)->where('office_id', $officeId)->whereIn('role', $roles ?: [Role::Supervisor, Role::DataEntry])->get();
    }

    /** @return Collection<int, User> */
    public function everyone(Role $role): Collection
    {
        return User::where('is_active', true)->where('role', $role)->get();
    }
}
