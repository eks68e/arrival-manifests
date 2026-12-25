<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Group;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** A group is the people of one office on one flight. Administrators do not see pilgrims. */
class GroupPolicy
{
    use ChecksOfficeAccess;

    /** Everyone but administrators has flights to look at. */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [Role::DataEntry, Role::Supervisor, Role::Reviewer], true);
    }

    /** An office sees only its own groups. Others look as if they do not exist. */
    public function view(User $user, Group $group): Response
    {
        return $this->ofOffice($user, $group->office_id);
    }

    /** Data entry asks for more places for its own group. ChangeRequestPolicy says who passes it on and who answers. */
    public function requestPlaces(User $user, Group $group): Response
    {
        return $this->ownRole($user, $group->office_id, Role::DataEntry);
    }

    /** Data entry adds a person to its own group. On an approved list this becomes a request. */
    public function addPeople(User $user, Group $group): Response
    {
        return $this->ownRole($user, $group->office_id, Role::DataEntry);
    }
}
