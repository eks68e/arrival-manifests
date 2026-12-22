<?php

namespace App\Importing\Parsers;

use App\Importing\ImportFailed;
use App\Importing\ParsedFile;

/** Reads one office's file layout. It does not judge or change any value. */
interface ManifestParser
{
    /** @throws ImportFailed when the file is not in this office's layout */
    public function parse(string $contents): ParsedFile;
}
