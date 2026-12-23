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

    /** Remove spaces at the ends, repeated spaces inside and the invisible marks that programs add around Arabic text. */
    public static function tidy(mixed $value): string
    {
        return trim(preg_replace(['/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}]/u', '/[\s\x{00A0}]+/u'], ['', ' '], (string) $value));
    }

    /**
     * The lines of a file in UTF-8. Older Arabic Windows programs save in Windows-1256, Excel also in UTF-16.
     *
     * @return list<string>
     */
    public static function lines(string $contents): array
    {
        if (str_starts_with($contents, "\xFF\xFE")) {
            $contents = mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16LE');
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        return preg_split('/\r\n|\n|\r/', mb_check_encoding($contents, 'UTF-8') ? $contents : iconv('CP1256', 'UTF-8//IGNORE', $contents));
    }

    /** For comparing names only: "HATİCE KILIÇ" and "Hatice Kılıç" give the same key. */
    public static function nameKey(?string $name): string
    {
        return Str::lower(Str::ascii(self::tidy($name)));
    }
}
