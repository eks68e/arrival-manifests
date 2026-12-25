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

    /** Inside an Arabic sentence 2029-07-28 would be displayed as 28-07-2029. Two invisible marks around it stop that. */
    public static function keepDateOrder(mixed $value): mixed
    {
        return app()->getLocale() === 'ar' && preg_match('/^\d+([-\/]\d+)+$/', (string) $value) ? "\u{2066}{$value}\u{2069}" : $value;
    }
}
