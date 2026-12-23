<?php

namespace App\Importing;

/** What the system thinks each column holds. A person confirms it before anything is imported. */
class LayoutGuess
{
    /**
     * @param  list<string>  $titles
     * @param  array<string, string>  $columns  our field => the office's title
     * @param  array<string, bool>  $sure  our field => the title and the values both point to it
     * @param  array<string, list<string>>  $samples  title => a few values
     */
    public function __construct(
        public readonly string $delimiter,
        public readonly array $titles,
        public readonly array $columns,
        public readonly array $sure,
        public readonly array $samples,
        public readonly int $rows,
    ) {}
}
