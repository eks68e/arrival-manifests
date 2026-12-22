<?php

namespace App\Importing;

/** One record as it arrived, before any cleaning. */
class ParsedRow
{
    /**
     * @param  array<mixed>  $raw  exactly what the office sent, under its own column names
     * @param  array<string, mixed>  $fields  the same untouched values under our names
     * @param  list<array{number: ?string, expires: mixed}>  $passports
     */
    public function __construct(
        public readonly string $ref,
        public readonly array $raw,
        public readonly array $fields = [],
        public readonly array $passports = [],
        public readonly ?string $arrivalMakkah = null,
        public readonly bool $readable = true,
    ) {}
}
