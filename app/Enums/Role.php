<?php

namespace App\Enums;

enum Role: string
{
    case DataEntry = 'data_entry';
    case Supervisor = 'supervisor';
    case Reviewer = 'reviewer';
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::DataEntry => __('Office data entry'),
            self::Supervisor => __('Office supervisor'),
            self::Reviewer => __('Operations reviewer'),
            self::Administrator => __('Administrator'),
        };
    }

    public function belongsToOffice(): bool
    {
        return $this === self::DataEntry || $this === self::Supervisor;
    }
}
