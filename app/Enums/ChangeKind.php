<?php

namespace App\Enums;

enum ChangeKind: string
{
    case Correct = 'correct';
    case Remove = 'remove';
    case Reopen = 'reopen';
    case Places = 'places';
    case Add = 'add';
    case Claim = 'claim';

    public function label(): string
    {
        return match ($this) {
            self::Correct => __('Correct a record'),
            self::Remove => __('Take a person off the list'),
            self::Reopen => __('Reopen the whole list'),
            self::Places => __('More places on a flight'),
            self::Add => __('Add a pilgrim'),
            self::Claim => __('Keep a pilgrim that another office also lists'),
        };
    }
}
