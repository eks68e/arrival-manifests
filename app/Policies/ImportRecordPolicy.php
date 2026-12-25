<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ImportRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImportRecordPolicy
{
    use ChecksOfficeAccess;

    /** Operations sees everyone, an office only its own pilgrims, an administrator nobody. */
    public function view(User $user, ImportRecord $record): Response
    {
        return $this->ofOffice($user, $record->office_id);
    }

    /** Before approval: data entry corrects directly. RecordCorrector stops this for a refused person. */
    public function correct(User $user, ImportRecord $record): Response
    {
        return $this->ownRole($user, $record->office_id, Role::DataEntry);
    }

    /** After approval, or for a refused person: data entry asks. See ChangeRequestPolicy for who answers. */
    public function requestChange(User $user, ImportRecord $record): Response
    {
        return $this->ownRole($user, $record->office_id, Role::DataEntry);
    }

    /** The pilgrim is also on another office's list: data entry says why the person travels with this office. */
    public function claim(User $user, ImportRecord $record): Response
    {
        return $this->ownRole($user, $record->office_id, Role::DataEntry);
    }
}
