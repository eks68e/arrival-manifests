<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * The files of the offices hold names and passports, so they are encrypted on the disk with APP_KEY.
 * A copy of the folder without that key is of no use. Losing the key means losing the files, so it needs its own backup.
 */
class PrivateFiles
{
    private const MARK = 'encrypted:';

    public static function put(string $path, string $contents): void
    {
        Storage::put($path, self::MARK.Crypt::encryptString($contents));
    }

    /** Null when there is no such file. A file from before the encryption is read as it is. */
    public static function get(string $path): ?string
    {
        $stored = Storage::get($path);

        return $stored !== null && str_starts_with($stored, self::MARK) ? Crypt::decryptString(substr($stored, strlen(self::MARK))) : $stored;
    }
}
