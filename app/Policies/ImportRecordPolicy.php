<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ImportRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImportRecordPolicy
{
    /** Operations sees everyone, an office only its own pilgrims, an administrator nobody. */
    public function view(User $user, ImportRecord $record): Response
    {
        return $user->hasRole(Role::Reviewer) || $user->worksFor($record->office_id) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Before approval: data entry corrects directly. RecordCorrector stops this for a refused person. */
    public function correct(User $user, ImportRecord $record): Response
    {
        return $this->own($user, $record, Role::DataEntry);
    }

    /** After approval, or for a refused person: data entry asks. See ChangeRequestPolicy for who answers. */
    public function requestChange(User $user, ImportRecord $record): Response
    {
        return $this->own($user, $record, Role::DataEntry);
    }

    /** The pilgrim is also on another office's list: data entry says why the person travels with this office. */
    public function claim(User $user, ImportRecord $record): Response
    {
        return $this->own($user, $record, Role::DataEntry);
    }

    /** The right role in the right office. The wrong office gives 404, the wrong role 403. */
    private function own(User $user, ImportRecord $record, Role $role): Response
    {
        $view = $this->view($user, $record);

        return $view->denied() ? $view : ($user->hasRole($role) && $user->worksFor($record->office_id) ? Response::allow() : Response::deny());
    }
}
