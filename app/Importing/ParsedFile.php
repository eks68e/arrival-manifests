<?php

namespace App\Importing;

class ParsedFile
{
    /**
     * @param  list<ParsedRow>  $rows
     * @param  list<array{line: int, reason: string, params?: array<string, mixed>}>  $skipped  lines that are not people
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $skipped = [],
        public readonly ?int $declaredTotal = null,
    ) {}
}
