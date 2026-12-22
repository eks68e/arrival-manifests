<?php

namespace App\Audit;

use App\Enums\FieldOutcome;

/** One value of one record, before and after. */
class AuditLine
{
    /** @param list<string> $reasons */
    public function __construct(
        public readonly string $field,
        public readonly string $label,
        public readonly ?string $before,
        public readonly ?string $after,
        public readonly FieldOutcome $outcome,
        public readonly array $reasons,
    ) {}
}
