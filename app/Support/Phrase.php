<?php

namespace App\Support;

class Phrase
{
    /** Translates a reason the system wrote. A reason a person typed is shown as they typed it. */
    public static function show(?string $text): string
    {
        $shown = $text === null ? '' : __($text);

        return is_string($shown) ? $shown : $text; // a typed word can match a whole translation file
    }

    /** Inside an Arabic sentence 2029-07-28 would be displayed as 28-07-2029. An invisible left-to-right mark stops that. */
    public static function keepDateOrder(mixed $value): mixed
    {
        return app()->getLocale() === 'ar' && preg_match('/^\d+([-\/]\d+)+$/', (string) $value) ? "\u{200E}{$value}\u{200E}" : $value;
    }
}
