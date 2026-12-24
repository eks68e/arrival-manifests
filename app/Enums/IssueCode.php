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
    case TwoPassports = 'two_passports';
    case RepeatedDetailsDiffer = 'repeated_details_differ';
    case TwoOffices = 'two_offices';
    case OtherOfficeChosen = 'other_office_chosen';
    case GroupOverCapacity = 'group_over_capacity';

    public function label(): string
    {
        return match ($this) {
            self::UnreadableRow => __('Row cannot be read'),
            self::MissingPassport => __('Passport number is missing'),
            self::PassportFormat => __('Passport number looks wrong'),
            self::SeveralPassports => __('More than one valid passport'),
            self::MissingExpiry => __('Passport expiry date is missing'),
            self::PassportExpired => __('Passport expires less than six months after arrival'),
            self::MissingName => __('Name is missing or not a name'),
            self::MissingSex => __('Sex is missing or unknown'),
            self::MissingBirthDate => __('Birth date is missing'),
            self::ImpossibleBirthDate => __('Birth date is not possible'),
            self::UnclearDate => __('Date cannot be read with certainty'),
            self::UnknownNationality => __('Nationality is missing or unknown'),
            self::UnknownGroup => __('Group does not exist for this office'),
            self::TwoGroups => __('Same person is in two groups'),
            self::PassportShared => __('Two people share one passport number'),
            self::TwoPassports => __('Same person has two passports'),
            self::RepeatedDetailsDiffer => __('Repeated rows have different details'),
            self::TwoOffices => __('Another office lists the same passport'),
            self::OtherOfficeChosen => __('Travels with another office'),
            self::GroupOverCapacity => __('Group has more people than places'),
        };
    }

    /** Refused for certain: correcting a typing mistake would not help. Every other problem waits for a person. */
    public function isRefusal(): bool
    {
        return $this === self::PassportExpired || $this === self::OtherOfficeChosen;
    }

    /** The value the problem is about, or null when it is the whole row. */
    public function field(): ?string
    {
        return match ($this) {
            self::MissingPassport, self::PassportFormat, self::SeveralPassports, self::PassportShared, self::TwoPassports, self::TwoOffices, self::OtherOfficeChosen => 'passport_no',
            self::MissingExpiry, self::PassportExpired => 'passport_expires',
            self::MissingName => 'name',
            self::MissingSex => 'sex',
            self::MissingBirthDate, self::ImpossibleBirthDate => 'birth_date',
            self::UnknownNationality => 'nationality',
            self::UnknownGroup, self::TwoGroups, self::GroupOverCapacity => 'group',
            self::UnreadableRow, self::UnclearDate, self::RepeatedDetailsDiffer => null,
        };
    }

    /** Shown next to the problem, so the office knows whether it has to act. */
    public function whoSettles(): string
    {
        return match ($this) {
            self::TwoOffices => __('Each office sends its request, operations decides'),
            self::OtherOfficeChosen => __('Operations'),
            self::PassportExpired => __('Data entry asks, the supervisor answers'),
            self::GroupOverCapacity => __('Data entry asks for places, the supervisor passes it on, operations agrees'),
            default => __('Office'),
        };
    }
}
