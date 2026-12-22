<?php

namespace App\Enums;

enum IssueCode: string
{
    case UnreadableRow = 'unreadable_row';
    case MissingPassport = 'missing_passport';
    case PassportFormat = 'passport_format';
    case SeveralPassports = 'several_passports';
    case MissingExpiry = 'missing_expiry';
    case PassportExpired = 'passport_expired';
    case MissingName = 'missing_name';
    case MissingSex = 'missing_sex';
    case MissingBirthDate = 'missing_birth_date';
    case ImpossibleBirthDate = 'impossible_birth_date';
    case UnclearDate = 'unclear_date';
    case UnknownNationality = 'unknown_nationality';
    case UnknownGroup = 'unknown_group';
    case TwoGroups = 'two_groups';
    case PassportShared = 'passport_shared';
    case RepeatedDetailsDiffer = 'repeated_details_differ';
    case TwoOffices = 'two_offices';
    case GroupOverCapacity = 'group_over_capacity';

    public function label(): string
    {
        return match ($this) {
            self::UnreadableRow => 'Row cannot be read',
            self::MissingPassport => 'Passport number is missing',
            self::PassportFormat => 'Passport number looks wrong',
            self::SeveralPassports => 'More than one valid passport',
            self::MissingExpiry => 'Passport expiry date is missing',
            self::PassportExpired => 'Passport expires before arrival',
            self::MissingName => 'Name is missing',
            self::MissingSex => 'Sex is missing or unknown',
            self::MissingBirthDate => 'Birth date is missing',
            self::ImpossibleBirthDate => 'Birth date is not possible',
            self::UnclearDate => 'Date cannot be read with certainty',
            self::UnknownNationality => 'Nationality is missing or unknown',
            self::UnknownGroup => 'Group does not exist for this office',
            self::TwoGroups => 'Same person is in two groups',
            self::PassportShared => 'Two people share one passport number',
            self::RepeatedDetailsDiffer => 'Repeated rows have different details',
            self::TwoOffices => 'Another office lists the same passport',
            self::GroupOverCapacity => 'Group has more people than places',
        };
    }

    public function isRefusal(): bool
    {
        return $this === self::PassportExpired;
    }

    public function whoSettles(): string
    {
        return match ($this) {
            self::TwoOffices => 'Operations',
            self::GroupOverCapacity => 'Office proposes, operations confirms',
            default => 'Office',
        };
    }
}
