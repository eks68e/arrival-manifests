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
    /** Administrators manage accounts and see no pilgrims. */
    public function viewAny(User $user): bool
    {
        return $user->role !== null && ! $user->hasRole(Role::Administrator);
    }

    /** Operations sees all lists, an office only its own. */
    public function view(User $user, ManifestImport $list): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($list->office_id) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Only data entry uploads, and never for another office. */
    public function upload(User $user): bool
    {
        return $user->hasRole(Role::DataEntry) && $user->office_id !== null;
    }

    /** Whoever uploads can also take a wrong file away again. */
    public function delete(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::DataEntry);
    }

    /** Data entry gives the list to the supervisor. */
    public function submit(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::DataEntry);
    }

    /** The supervisor sends the list to operations. */
    public function send(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::Supervisor);
    }

    /** The supervisor gives the list back. */
    public function returnToDataEntry(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::Supervisor);
    }

    /** After approval: data entry asks, the supervisor passes it on, operations answers. */
    public function requestChange(User $user, ManifestImport $list): Response
    {
        return $this->own($user, $list, Role::DataEntry);
    }

    /** Only operations approves. */
    public function approve(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }

    /** Only operations returns a list it received. */
    public function returnToOffice(User $user): bool
    {
        return $user->hasRole(Role::Reviewer);
    }

    /** The right role in the right office. The wrong office gives 404, the wrong role 403. */
    private function own(User $user, ManifestImport $list, Role $role): Response
    {
        $view = $this->view($user, $list);

        return $view->denied() ? $view : ($user->hasRole($role) && $user->worksFor($list->office_id) ? Response::allow() : Response::deny());
    }
}
