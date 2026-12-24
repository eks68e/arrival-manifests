<?php

namespace App\Support;

class SourceRef
{
    /** "Line 38" and "Added by hand 1" are stored in English. An office's own reference, like APO-001200, stays as it is. */
    public static function label(string $ref): string
    {
        $ref = preg_replace_callback('/\bLine (\d+)/', fn ($m) => __('Line :number', ['number' => $m[1]]), $ref);

        return preg_replace_callback('/\bAdded by hand (\d+)/', fn ($m) => __('Added by hand :number', ['number' => $m[1]]), $ref);
    }
}
