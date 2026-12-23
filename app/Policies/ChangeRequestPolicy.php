<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ChangeRequestPolicy
{
    /** The supervisor of the same office passes a request on or declines it. */
    public function forward(User $user, ChangeRequest $request): Response
    {
        if (! $user->hasRole(Role::Reviewer) && ! $user->worksFor($request->office_id)) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole(Role::Supervisor) ? Response::allow() : Response::deny();
    }

    public function answer(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }
}
