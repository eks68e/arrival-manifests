<?php

namespace App\Support;

class SourceRef
{
    /** "Line 38" is stored in English. An office's own reference, like APO-001200, stays as it is. */
    public static function label(string $ref): string
    {
        return preg_replace_callback('/\bLine (\d+)/', fn ($m) => __('Line :number', ['number' => $m[1]]), $ref);
    }
}
