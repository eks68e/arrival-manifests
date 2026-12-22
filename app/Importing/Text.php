<?php

namespace App\Importing;

use Illuminate\Support\Str;

class Text
{
    /** Change Arabic digits to 0-9. */
    public static function digits(string $value): string
    {
        return strtr($value, array_combine(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
        ));
    }

    /** Remove spaces at the ends and repeated spaces inside. */
    public static function tidy(mixed $value): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $value));
    }

    /** For comparing names only: "HATİCE KILIÇ" and "Hatice Kılıç" give the same key. */
    public static function nameKey(?string $name): string
    {
        return Str::lower(Str::ascii(self::tidy($name)));
    }
}
