<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** The two answers every policy gives in the same way. Another office gives 404, so nobody learns what exists. The wrong role gives 403. */
trait ChecksOfficeAccess
{
    /** Operations sees every office, an office only itself, an administrator none. */
    private function ofOffice(User $user, int $officeId): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($officeId) ? Response::allow() : Response::denyAsNotFound();
    }

    /** One role, in its own office. */
    private function ownRole(User $user, int $officeId, Role $role): Response
    {
        $view = $this->ofOffice($user, $officeId);

        return $view->denied() ? $view : ($user->hasRole($role) && $user->worksFor($officeId) ? Response::allow() : Response::deny());
    }
}
