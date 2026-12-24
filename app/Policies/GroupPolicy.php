<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** A group is the people of one office on one flight. Administrators do not see pilgrims. */
class GroupPolicy
{
    /** Everyone but administrators has flights to look at. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::DataEntry, Role::Supervisor, Role::Reviewer], true);
    }

    /** An office sees only its own groups. Others look as if they do not exist. */
    public function view(User $user, Group $group): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($group->office_id) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Data entry asks for more places for its own group. ChangeRequestPolicy says who passes it on and who answers. */
    public function requestPlaces(User $user, Group $group): Response
    {
        return $this->ownDataEntry($user, $group);
    }

    /** Data entry adds a person to its own group. On an approved list this becomes a request. */
    public function addPeople(User $user, Group $group): Response
    {
        return $this->ownDataEntry($user, $group);
    }

    /** Another office gives 404, the wrong role 403. */
    private function ownDataEntry(User $user, Group $group): Response
    {
        $view = $this->view($user, $group);

        return $view->denied() ? $view : ($user->hasRole(Role::DataEntry) && $user->worksFor($group->office_id) ? Response::allow() : Response::deny());
    }
}
