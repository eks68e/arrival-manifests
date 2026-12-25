<?php

namespace App\Enums;

enum DecisionAction: string
{
    case FileUploaded = 'file_uploaded';
    case FileDeleted = 'file_deleted';
    case RecordCorrected = 'record_corrected';
    case RecordAdded = 'record_added';
    case RecordRemoved = 'record_removed';
    case RecordRestored = 'record_restored';
    case ListSubmitted = 'list_submitted';
    case ListSent = 'list_sent';
    case ListReturnedBySupervisor = 'list_returned_by_supervisor';
    case ListReturnedByOperations = 'list_returned_by_operations';
    case ListApproved = 'list_approved';
    case ChangeRequested = 'change_requested';
    case ChangeForwarded = 'change_forwarded';
    case ChangeAgreed = 'change_agreed';
    case ChangeDeclined = 'change_declined';
    case DisputeSettled = 'dispute_settled';
    case UserCreated = 'user_created';
    case UserChanged = 'user_changed';
    case PasswordChanged = 'password_changed';
    case PasswordRequestDeclined = 'password_request_declined';

    case OfficeCreated = 'office_created';
    case GroupsAdded = 'groups_added';
    case ColumnsConfirmed = 'columns_confirmed';

    /** What administrators do. Only they see it. */
    public const ABOUT_USERS = [self::UserCreated, self::UserChanged, self::PasswordChanged, self::PasswordRequestDeclined];

    public function label(): string
    {
        return match ($this) {
            self::FileUploaded => __('Uploaded a file'),
            self::FileDeleted => __('Deleted a file'),
            self::RecordCorrected => __('Corrected a record'),
            self::RecordAdded => __('Added a pilgrim by hand'),
            self::RecordRemoved => __('Took a person off the list'),
            self::RecordRestored => __('Put a person back on the list'),
            self::ListSubmitted => __('Gave the list to the supervisor'),
            self::ListSent => __('Sent the list to operations'),
            self::ListReturnedBySupervisor => __('Supervisor returned the list'),
            self::ListReturnedByOperations => __('Operations returned the list'),
            self::ListApproved => __('Approved the list'),
            self::ChangeRequested => __('Asked for a change'),
            self::ChangeForwarded => __('Passed a change request to operations'),
            self::ChangeAgreed => __('Agreed to a change'),
            self::ChangeDeclined => __('Declined a change'),
            self::DisputeSettled => __('Settled a passport listed by two offices'),
            self::UserCreated => __('Created a user'),
            self::UserChanged => __('Changed a user'),
            self::PasswordChanged => __('Changed their own password'),
            self::OfficeCreated => __('Added an office'),
            self::GroupsAdded => __('Added groups'),
            self::ColumnsConfirmed => __('Confirmed the columns of a file'),
            self::PasswordRequestDeclined => __('Declined a password request'),
        };
    }
}
