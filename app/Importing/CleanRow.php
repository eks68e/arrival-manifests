<?php

namespace App\Importing;

use App\Enums\IssueCode;
use App\Models\RecordChange;

/** The result of cleaning one row: the values, what was changed and what is wrong. */
class CleanRow
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<array{field: string, old_value: ?string, new_value: ?string, kind: string, reason: string}> */
    public array $changes = [];

    /** @var list<array{code: IssueCode, detail: string, params: array<string, mixed>}> */
    public array $issues = [];

    public function __construct(public readonly ParsedRow $source) {}

    /** The same value written in the standard way. The record still counts as accepted. */
    public function format(string $field, mixed $old, ?string $new, string $reason): void
    {
        $this->change($field, $old, $new, RecordChange::FORMAT, $reason);
    }

    /** The value itself changed, so the record counts as fixed by the system. */
    public function correct(string $field, mixed $old, ?string $new, string $reason): void
    {
        $this->change($field, $old, $new, RecordChange::CORRECTION, $reason);
    }

    /** @param array<string, mixed> $params values for the :names in the detail */
    public function issue(IssueCode $code, string $detail, array $params = []): void
    {
        $this->issues[] = ['code' => $code, 'detail' => $detail, 'params' => $params];
    }

    public function has(IssueCode $code): bool
    {
        return in_array($code, array_column($this->issues, 'code'), true);
    }

    /** Keep the old value next to the new one. Nothing is noted when they are equal. */
    private function change(string $field, mixed $old, ?string $new, string $kind, string $reason): void
    {
        $old = $old === null ? null : (string) $old;

        if ($old !== $new) {
            $this->changes[] = ['field' => $field, 'old_value' => $old, 'new_value' => $new, 'kind' => $kind, 'reason' => $reason];
        }
    }
}
