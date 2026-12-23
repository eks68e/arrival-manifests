<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** A group is the people of one office on one flight. Administrators do not see pilgrims. */
class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::DataEntry, Role::Supervisor, Role::Reviewer], true);
    }

    public function view(User $user, Group $group): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($group->office_id) ? Response::allow() : Response::denyAsNotFound();
    }
}
