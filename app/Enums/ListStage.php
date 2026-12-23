<?php

namespace App\Enums;

/** Where an office's list is on its way from upload to approval. */
enum ListStage: string
{
    case WithOffice = 'with_office';
    case Returned = 'returned';
    case ReturnedToSupervisor = 'returned_to_supervisor';
    case SupervisorReview = 'supervisor_review';
    case OperationsReview = 'operations_review';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::WithOffice => __('Being prepared by the office'),
            self::Returned => __('Returned for correction'),
            self::ReturnedToSupervisor => __('Returned to the supervisor'),
            self::SupervisorReview => __('With the office supervisor'),
            self::OperationsReview => __('With operations'),
            self::Approved => __('Approved and locked'),
        };
    }

    /** The only stages in which a file can be uploaded or a record corrected. */
    public function isEditable(): bool
    {
        return $this === self::WithOffice || $this === self::Returned;
    }

    /** With data entry or the supervisor: operations has nothing to do with it yet. */
    public function isInOffice(): bool
    {
        return $this !== self::OperationsReview && $this !== self::Approved;
    }
}
