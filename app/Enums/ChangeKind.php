<?php

namespace App\Enums;

enum ChangeKind: string
{
    case Correct = 'correct';
    case Remove = 'remove';
    case Reopen = 'reopen';

    public function label(): string
    {
        return match ($this) {
            self::Correct => __('Correct a record'),
            self::Remove => __('Take a person off the list'),
            self::Reopen => __('Reopen the whole list'),
        };
    }
}
