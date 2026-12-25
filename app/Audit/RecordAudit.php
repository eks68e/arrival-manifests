<?php

namespace App\Audit;

use App\Enums\FieldOutcome;
use App\Enums\RecordStatus;
use App\Importing\ManifestImporter;
use App\Models\ImportRecord;
use App\Models\RecordChange;
use App\Support\Phrase;
use App\Support\SourceRef;

/** Puts what arrived next to what we made of it, for every value of a record. */
class RecordAudit
{
    /** Offices may leave these empty. */
    private const OPTIONAL = ['mobile', 'name_ar'];

    /** @return array<string, string> */
    public static function fields(): array
    {
        return [
            'passport_no' => __('Passport'),
            'passport_expires' => __('Passport expiry'),
            'name' => __('Name'),
            'name_ar' => __('Arabic name'),
            'sex' => __('Sex'),
            'birth_date' => __('Birth date'),
            'nationality' => __('Nationality'),
            'mobile' => __('Mobile (optional)'),
            'group' => __('Group'),
            'flight' => __('Flight'),
            'arrival' => __('Arrival (Makkah time)'),
        ];
    }

    /** @return array<string, string> the values above, and what a request or decision can hold besides them */
    public static function labels(): array
    {
        return self::fields() + ['capacity' => __('Capacity'), 'passport_confirmed' => __('Number seen in the passport')];
    }

    /** @return array<string, AuditLine> by field; needs office, import.layout, group, changes and issues loaded */
    public function lines(ImportRecord $record): array
    {
        // A person added by hand has no file: the values that were typed are the originals.
        $before = $record->is_added ? $record->raw : ManifestImporter::parserFor($record->office, $record->import->layout)->originals($record->raw);
        $after = [
            'group' => $record->group?->code,
            'flight' => $record->group?->flight_no,
            'arrival' => $record->group?->arrival(),
        ] + $record->only(['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile']);

        $lines = [];
        foreach (self::fields() as $field => $label) {
            $changes = $record->changes->where('field', $field);
            $problems = $record->issues->filter(fn ($issue) => $issue->code->field() === $field);
            $old = $before[$field] ?? null;
            $new = $after[$field];
            $isEmpty = trim((string) $old) === '';

            $outcome = match (true) {
                $problems->isNotEmpty() => FieldOutcome::Problem,
                $changes->contains('kind', RecordChange::MANUAL) => FieldOutcome::Manual,
                $changes->contains('kind', RecordChange::CORRECTION) => FieldOutcome::Fixed,
                $changes->isNotEmpty() => FieldOutcome::Format,
                $new === null && $isEmpty && in_array($field, self::OPTIONAL, true) => FieldOutcome::NotGiven,
                $new === null => FieldOutcome::Problem,
                $new === $old => FieldOutcome::Unchanged,
                default => FieldOutcome::Unexplained,
            };

            $lines[$field] = new AuditLine($field, $label, $isEmpty ? null : $old, $new, $outcome, [
                ...$problems->map(fn ($issue) => $issue->code->label().': '.$issue->message())->values(),
                ...$changes->map(fn ($change) => Phrase::show($change->reason))->values(),
                ...($outcome === FieldOutcome::Problem && $problems->isEmpty() ? [$this->missingBecause($field)] : []),
            ]);
        }

        return $lines;
    }

    /** Some values are empty only because another value has to be settled first. */
    private function missingBecause(string $field): string
    {
        return match ($field) {
            'flight', 'arrival' => __('Known once the group is settled'),
            'passport_expires' => __('Used once the passport number is settled'),
            default => __('See the reason for the state of this record'),
        };
    }

    /** Why the record has its state, in one line. */
    public function why(ImportRecord $record): string
    {
        return match ($record->status) {
            RecordStatus::Duplicate => __('Same person as :row', ['row' => SourceRef::label($record->duplicateOf->source_ref ?? '-')]),
            RecordStatus::Waiting, RecordStatus::Refused => $record->issues->map->message()->join(' '),
            RecordStatus::Fixed => $record->changes->where('kind', RecordChange::CORRECTION)->map(fn ($change) => __($change->reason))->unique()->join(__('; ')),
            RecordStatus::Removed => (string) $record->removed_reason,
            default => $record->changes->where('kind', RecordChange::MANUAL)->map(fn ($change) => Phrase::show($change->reason))->unique()->join(__('; ')) ?: __('No problems'),
        };
    }
}
