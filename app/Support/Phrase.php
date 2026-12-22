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
}
