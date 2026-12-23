<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a list. Whether it is possible at this stage is checked in ListWorkflow.
 *
 * Another office's list gives "not found" rather than "forbidden", so nobody learns that it exists.
 */
class ManifestImportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role !== null && ! $user->hasRole(Role::Administrator);
    }

    public function view(User $user, ManifestImport $list): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($list->office_id) ? Response::allow() : Response::denyAsNotFound();
    }

    public function upload(User $user): bool
    {
        return $user->hasRole(Role::DataEntry) && $user->office_id !== null;
    }

    public function submit(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::DataEntry);
    }

    public function send(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::Supervisor);
    }

    public function returnToDataEntry(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::Supervisor);
    }

    /** After approval: data entry asks, the supervisor passes it on, operations answers. */
    public function requestChange(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::DataEntry);
    }

    public function approve(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }

    public function returnToOffice(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }

    private function own(User $user, ManifestImport $list, Role $role): Response
    {
        $view = $this->view($user, $list);

        return $view->denied() ? $view : ($user->hasRole($role) && $user->worksFor($list->office_id) ? Response::allow() : Response::deny());
    }
}
