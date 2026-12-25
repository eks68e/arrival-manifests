<?php

namespace App\Checking;

use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Pilgrim;
use App\Models\RecordChange;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compares what was saved with the file itself, after every import and before anything is final.
 *
 * It does not decide anything about a person. It asks: is every line accounted for, does every saved value say
 * the same as its cell, is every change and every missing value explained, and does everyone who is confirmed
 * keep the rules? One "no" stops the import. It shares no reading or cleaning code with the import.
 */
class SecondCheck
{
    /** Written here a second time on purpose. If the rule in Group is made looser by mistake, the import stops at the first such person. */
    private const PASSPORT_MONTHS = 4;

    private const VALUES = ['name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group'];

    private const OPTIONAL = ['name_ar', 'mobile'];

    /** @var array<int, array<string, array<string, true>>> what was changed, by record, field and kind */
    private array $notes = [];

    /** @var list<array{place: string, field: ?string, problem: string}> */
    private array $differences = [];

    private int $proven = 0;

    private int $unproven = 0;

    /** @return array{records: int, values: int, unproven: int, differences: list<array{place: string, field: ?string, problem: string}>} */
    public function run(ManifestImport $list, string $contents): array
    {
        $this->differences = $this->notes = [];
        $this->proven = $this->unproven = 0;

        $records = $list->records()->with(['changes', 'issues', 'group', 'duplicateOf'])->orderBy('position')->get();
        $titleLine = collect($list->skipped_lines)->firstWhere('reason', 'Column titles')['line'] ?? null;
        $file = new RawFile($contents, $list->office->code, $list->layout?->columns, $list->layout?->delimiter, $titleLine);
        $fromFile = $records->where('is_added', false);

        $this->everyLineIsAccountedFor($file, $fromFile, $list->skipped_lines ?? []);
        $this->everyValueIsRight($file, $fromFile, $list->office->dial_code);
        $records->each($this->theStateIsRight(...));
        $this->theTotalsAreRight($list, $records);

        return ['records' => $fromFile->count(), 'values' => $this->proven, 'unproven' => $this->unproven, 'differences' => $this->differences];
    }

    /**
     * Nobody is lost, invented or read twice.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  list<array{line: int, reason: string}>  $skipped
     */
    private function everyLineIsAccountedFor(RawFile $file, Collection $records, array $skipped): void
    {
        foreach ($records->countBy('source_ref')->filter(fn (int $times) => $times > 1)->keys() as $place) {
            $this->wrong((string) $place, null, 'read twice');
        }

        if ($file->lines === []) {
            foreach (array_diff(array_keys($file->people), $records->pluck('source_ref')->all()) as $place) {
                $this->wrong((string) $place, null, 'in the file, but not saved');
            }

            return;
        }

        $reasons = array_column($skipped, 'reason', 'line');
        $saved = $records->pluck('source_ref')->flip();

        foreach ($file->lines as $number => $line) {
            if ($saved->has("Line {$number}")) {
                isset($reasons[$number]) && $this->wrong("Line {$number}", null, 'both saved and left out');
            } elseif (! isset($reasons[$number])) {
                $this->wrong("Line {$number}", null, 'in the file, but not saved');
            } elseif (! str_starts_with($reasons[$number], 'Column titles') && $this->looksLikeAPerson($file->cells[$number])) {
                $this->wrong("Line {$number}", null, 'left out, but it looks like a person');
            }
        }

        foreach ($saved->keys()->diff(array_map(fn (int $number) => "Line {$number}", array_keys($file->lines))) as $place) {
            $this->wrong($place, null, 'saved, but not in the file');
        }
    }

    /** @param list<string> $cells */
    private function looksLikeAPerson(array $cells): bool
    {
        return count(array_filter($cells, fn (string $cell) => trim($cell) !== '')) >= 5
            && array_any($cells, fn (string $cell) => preg_match('/^[A-Z]{0,3}\d{6,9}$/', ValueCheck::passport($cell)) === 1);
    }

    /**
     * What was saved as "sent" is what the file says, and each clean value means the same as its cell.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function everyValueIsRight(RawFile $file, Collection $records, ?string $dialCode): void
    {
        $dates = array_merge(...array_map(fn (array $person) => [$person['cells']['birth_date'] ?? null, ...array_column($person['passports'], 1)], array_values($file->people)));
        $check = new ValueCheck($dates, $dialCode);
        $passports = $records->countBy('passport_no');

        foreach ($records as $record) {
            $person = $file->people[$record->source_ref] ?? null;

            if ($record->issues->contains('code', IssueCode::UnreadableRow)) {
                // Kept as one piece of text, for a person to read.
                $record->raw === ['Line as sent' => $file->lines[(int) substr($record->source_ref, 5)] ?? null] || $this->wrong($record->source_ref, null, 'not saved as it was sent');

                continue;
            }

            if ($person === null || $this->sorted($record->raw) !== $this->sorted($person['sent'])) {
                $this->wrong($record->source_ref, null, 'not saved as it was sent');

                continue;
            }

            foreach (self::VALUES as $field) {
                $this->compare($check, $record, $field, $person['cells'][$field] ?? null, $field === 'group' ? $record->group?->code : $record->{$field});
            }
            $this->comparePassport($check, $record, $person['passports'], $passports->all());

            if ($record->group && isset($person['cells']['flight']) && $person['cells']['flight'] !== $record->group->flight_no && ! $record->changes->contains('field', 'flight')) {
                $this->wrong($record->source_ref, 'flight', 'changed without a note');
            }
        }
    }

    /** One value: right, explained when it changed, and a question for a person when it is missing. */
    private function compare(ValueCheck $check, ImportRecord $record, string $field, ?string $sent, ?string $saved): void
    {
        if ($this->isManual($record, $field)) {
            return; // A person decided this. The decision log says who, when and why.
        }

        $isNoted = isset($this->notes($record)[$field]);

        if ($saved === null) {
            $isExplained = in_array($field, self::OPTIONAL, true) ? $isNoted || ValueCheck::isEmpty($sent) : $this->isAsked($record, $field);
            $isExplained ? $this->proven++ : $this->wrong($record->source_ref, $field, 'missing without a reason');

            return;
        }

        $this->count($record, $field, $check->agrees($field, $sent, $saved));

        if ($sent !== $saved && ! $isNoted) {
            $this->wrong($record->source_ref, $field, 'changed without a note');
        }
    }

    /**
     * The number and its expiry have to come from the same passport.
     *
     * @param  list<array{string, string}>  $listed  number and expiry
     * @param  array<string, int>  $times  how often each saved number occurs
     */
    private function comparePassport(ValueCheck $check, ImportRecord $record, array $listed, array $times): void
    {
        if ($this->isManual($record, 'passport_no') || $this->isManual($record, 'passport_expires')) {
            return;
        }

        if ($record->passport_no === null) {
            $this->isAsked($record, 'passport_no') ? $this->proven++ : $this->wrong($record->source_ref, 'passport_no', 'missing without a reason');

            return;
        }

        $same = array_find($listed, fn (array $one) => $check->agrees('passport_no', $one[0], $record->passport_no) === true);

        if (! $same && ($times[$record->passport_no] ?? 0) > 1 && $record->changes->contains(fn (RecordChange $change) => $change->field === 'passport_no' && $change->kind === RecordChange::CORRECTION)) {
            // The letter O for a zero, proven by another row that has the right number.
            $same = array_find($listed, fn (array $one) => str_replace('O', '0', ValueCheck::passport($one[0])) === str_replace('O', '0', $record->passport_no));
        }

        $this->count($record, 'passport_no', $same !== null);

        if ($same && (count($listed) > 1 || $same[0] !== $record->passport_no) && ! $record->changes->contains('field', 'passport_no')) {
            $this->wrong($record->source_ref, 'passport_no', 'changed without a note');
        }
        if ($same) {
            $this->compare($check, $record, 'passport_expires', $same[1], $record->passport_expires);
        }
    }

    /** The rules that never change, asked again of the result. */
    private function theStateIsRight(ImportRecord $record): void
    {
        $isCorrected = $record->changes->contains('kind', RecordChange::CORRECTION);
        $kept = $record->duplicateOf;

        $isRight = match ($record->status) {
            RecordStatus::Accepted, RecordStatus::Fixed => $record->issues->isEmpty() && $isCorrected === ($record->status === RecordStatus::Fixed) && $this->mayTravel($record),
            RecordStatus::Waiting, RecordStatus::Refused => $record->issues->isNotEmpty(),
            RecordStatus::Duplicate => $kept !== null && $kept->id !== $record->id && $kept->duplicate_of_id === null
                && [$kept->passport_no, $kept->birth_date, $kept->group_id] === [$record->passport_no, $record->birth_date, $record->group_id],
            RecordStatus::Removed => $record->removed_reason !== null,
            default => false, // every record needs a state
        };

        $isRight || $this->wrong($record->source_ref, null, 'the state does not follow from the values');
    }

    /** Nothing required is missing, the passport is valid long enough after arrival and the group is the office's own. */
    private function mayTravel(ImportRecord $record): bool
    {
        $arrival = $record->group?->arrivalDate();

        return $arrival !== null && $record->group->office_id === $record->office_id
            && ! in_array(null, $record->only(['passport_no', 'passport_expires', 'name', 'sex', 'birth_date', 'nationality']), true)
            && $record->passport_expires >= $this->firstGoodExpiry($arrival) && $record->birth_date <= $arrival;
    }

    /** Worked out here again, from the rule and not from Group. 31 October gives the last day of February. */
    private function firstGoodExpiry(string $arrival): string
    {
        [$year, $month, $date] = array_map(intval(...), explode('-', $arrival));
        $month += self::PASSPORT_MONTHS;
        [$year, $month] = $month > 12 ? [$year + 1, $month - 12] : [$year, $month];

        return sprintf('%04d-%02d-%02d', $year, $month, min($date, (int) date('t', (int) mktime(0, 0, 0, $month, 1, $year))));
    }

    /**
     * Nobody is counted twice, no group is overfull, the places went to the first in the file, and the pilgrims are exactly the confirmed records.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function theTotalsAreRight(ManifestImport $list, Collection $records): void
    {
        $confirmed = $records->filter(fn (ImportRecord $record) => $record->status?->isConfirmed() === true);

        foreach ($confirmed->groupBy('group_id') as $people) {
            $group = $people->first()->group;
            $people->count() <= $group?->capacity || $this->wrong((string) $group?->code, 'group', 'more people than places');
        }

        foreach ($records->filter(fn (ImportRecord $record) => $record->issues->contains('code', IssueCode::GroupOverCapacity)) as $record) {
            $inGroup = $confirmed->where('group_id', $record->group_id);
            $inGroup->count() === $record->group?->capacity || $this->wrong($record->source_ref, 'group', 'waits for a place while the group has one');
            $inGroup->max('position') < $record->position || $this->wrong($record->source_ref, 'group', 'waits while somebody later in the file has a place');
        }

        $twice = DB::table('import_records')->join('manifest_imports', 'manifest_imports.id', '=', 'import_records.manifest_import_id')
            ->where('is_current', true)->whereIn('status', [RecordStatus::Accepted->value, RecordStatus::Fixed->value])
            ->groupBy('passport_no')->havingRaw('count(*) > 1')->pluck('passport_no')->flip();
        foreach ($confirmed->filter(fn (ImportRecord $record) => $twice->has($record->passport_no)) as $record) {
            $this->wrong($record->source_ref, 'passport_no', 'confirmed twice');
        }

        $fields = ['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group_id'];
        $pilgrims = Pilgrim::where('is_active', true)->where('office_id', $list->office_id)->get()->keyBy('import_record_id');
        foreach ($confirmed as $record) {
            $pilgrims->get($record->id)?->only($fields) === $record->only($fields) || $this->wrong($record->source_ref, null, 'the pilgrim is not the same as the record');
        }
        $pilgrims->count() === $confirmed->count() || $this->wrong($list->office->code, null, 'the number of pilgrims is not the number of confirmed records');
    }

    /** True when a problem of this record is about this value. */
    private function isAsked(ImportRecord $record, string $field): bool
    {
        return $record->issues->contains(fn ($issue) => in_array($issue->code->field(), [$field, null], true));
    }

    private function isManual(ImportRecord $record, string $field): bool
    {
        return isset($this->notes($record)[$field][RecordChange::MANUAL]);
    }

    /**
     * The changes of a record by field and kind. Looked up for every value, so sorted once.
     *
     * @return array<string, array<string, true>>
     */
    private function notes(ImportRecord $record): array
    {
        if (! isset($this->notes[$record->id])) {
            $this->notes[$record->id] = [];
            foreach ($record->changes as $change) {
                $this->notes[$record->id][$change->field][$change->kind] = true;
            }
        }

        return $this->notes[$record->id];
    }

    private function count(ImportRecord $record, string $field, ?bool $agrees): void
    {
        match ($agrees) {
            true => $this->proven++,
            null => $this->unproven++,
            false => $this->wrong($record->source_ref, $field, 'not what the file says'),
        };
    }

    private function wrong(string $place, ?string $field, string $problem): void
    {
        $this->differences[] = ['place' => $place, 'field' => $field, 'problem' => $problem];
    }

    /**
     * The same content in one order, because databases may store JSON keys in their own order.
     *
     * @param  array<mixed>  $values
     */
    private function sorted(array $values): string
    {
        $sort = function (array $values) use (&$sort): array {
            ksort($values);

            return array_map(fn (mixed $value) => is_array($value) ? $sort($value) : $value, $values);
        };

        return (string) json_encode($sort($values), JSON_UNESCAPED_UNICODE);
    }
}
