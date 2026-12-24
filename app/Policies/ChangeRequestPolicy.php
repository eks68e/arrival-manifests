<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ChangeRequestPolicy
{
    /** The supervisor of the same office passes a request on, or answers it when it is about a refused person. */
    public function forward(User $user, ChangeRequest $request): Response
    {
        if (! $user->hasRole(Role::Reviewer) && ! $user->worksFor($request->office_id)) {
            return Response::denyAsNotFound();
        }

        return $user->hasRole(Role::Supervisor) ? Response::allow() : Response::deny();
    }

    /** The proof of an office: for that office, and for operations once the supervisor has passed it on. */
    public function readDocument(User $user, ChangeRequest $request): Response
    {
        $mayRead = $user->worksFor($request->office_id) || ($user->hasRole(Role::Reviewer) && $request->forwarded_at !== null);

        return $mayRead && $request->document_path ? Response::allow() : Response::denyAsNotFound();
    }

    /** Only operations agrees or declines at the end. */
    public function answer(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }
}
