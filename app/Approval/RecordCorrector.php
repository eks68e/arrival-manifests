<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Importing\CleanRow;
use App\Importing\ListReconciler;
use App\Importing\ManifestImporter;
use App\Importing\ParsedRow;
use App\Importing\PassportRepair;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Changes one person's record by hand. The new values pass the same rules as an imported file. */
class RecordCorrector
{
    public const FIELDS = ['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group'];

    private const OPTIONAL = ['name_ar', 'mobile'];

    public function __construct(
        private readonly ManifestImporter $importer,
        private readonly ListReconciler $reconciler,
        private readonly ListWorkflow $workflow,
        private readonly DecisionLog $log,
    ) {}

    /** @param array<string, ?string> $input */
    public function correct(ImportRecord $record, array $input, User $by, string $reason): void
    {
        DB::transaction(function () use ($record, $input, $by, $reason) {
            $this->workflow->assertEditable($record->import()->lockForUpdate()->first());
            $this->assertNotRefused($record);
            $changes = $this->changes($record, $input);
            $decision = $this->log->record(DecisionAction::RecordCorrected, $by, $reason, $record->import, $record, $this->details($record, $changes));
            $this->applyCorrection($record, $changes, $decision);
        });
    }

    /** Take a person off the list. The row stays, with the reason. */
    public function remove(ImportRecord $record, User $by, string $reason): void
    {
        DB::transaction(function () use ($record, $by, $reason) {
            $this->workflow->assertEditable($record->import()->lockForUpdate()->first());
            $this->assertNotRefused($record);
            $this->applyRemoval($record, $reason);
            $this->log->record(DecisionAction::RecordRemoved, $by, $reason, $record->import, $record);
        });
    }

    /** Put back a person who was taken off, together with the repeats of the same row. */
    public function restore(ImportRecord $record, User $by, string $reason): void
    {
        DB::transaction(function () use ($record, $by, $reason) {
            $this->workflow->assertEditable($record->import()->lockForUpdate()->first());

            if ($record->status !== RecordStatus::Removed || $record->duplicate_of_id) {
                throw new NotAllowedNow(__('Only a person who was taken off the list can be put back.'));
            }

            $this->withRepeatedRows($record)->each->update(['removed_reason' => null]);
            $this->reconciler->run($record->import);
            $this->log->record(DecisionAction::RecordRestored, $by, $reason, $record->import, $record);
        });
    }

    /**
     * Only the values that are really different, after checking them.
     *
     * @param  array<string, ?string>  $input
     * @return array<string, string>
     */
    public function changes(ImportRecord $record, array $input): array
    {
        $this->assertCounted($record);
        $current = $this->current($record);
        $changes = [];

        foreach (self::FIELDS as $field) {
            $value = trim((string) ($input[$field] ?? $current[$field]));

            if (! array_key_exists($field, $input) || $value === (string) $current[$field]) {
                continue;
            }
            if ($value === '' && ! in_array($field, self::OPTIONAL, true)) {
                throw ValidationException::withMessages([$field => __('This value cannot be emptied.')]);
            }

            $changes[$field] = $value;
        }

        $clean = $this->clean($record, $changes);
        if (! empty($input['passport_confirmed']) && $clean->has(IssueCode::PassportFormat)) {
            $changes['passport_confirmed'] = '1';
            $clean = $this->clean($record, $changes);
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['name' => __('No value was changed.')]);
        }

        $this->rejectBadValues($clean, $changes);

        return $changes;
    }

    /** @param array<string, string> $changes */
    public function applyCorrection(ImportRecord $record, array $changes, Decision $decision): void
    {
        // Repeated rows of the same person get the same correction, or they would no longer match.
        foreach ($this->withRepeatedRows($record) as $row) {
            $clean = $this->clean($row, $changes);
            $before = $this->everything($row);

            $row->update(['passport_confirmed' => $this->isConfirmed($row, $changes)] + $clean->values);
            $row->unsetRelation('group');
            $this->saveIssues($row, $clean);

            foreach ($this->everything($row) as $field => $value) {
                if ($before[$field] !== $value) {
                    $row->changes()->create([
                        'field' => $field, 'old_value' => $before[$field], 'new_value' => $value, 'kind' => RecordChange::MANUAL,
                        'reason' => array_key_exists($field, $changes) ? $decision->reason : 'Follows from another value that was corrected',
                        'decision_id' => $decision->id,
                    ]);
                }
            }
        }

        $this->reconciler->run($record->import);
    }

    /** Used directly by the office and, after approval, by an agreed request. */
    public function applyRemoval(ImportRecord $record, string $reason): void
    {
        $this->assertCounted($record);
        $this->withRepeatedRows($record)->each->update(['removed_reason' => $reason]);
        $this->reconciler->run($record->import);
    }

    /**
     * @param  array<string, string>  $changes
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
    public function details(ImportRecord $record, array $changes): array
    {
        $current = $this->current($record);

        return array_map(fn ($field) => ['field' => $field, 'old' => $current[$field] ?? null, 'new' => $changes[$field]], array_keys($changes));
    }

    /** @return array<string, ?string> */
    public function current(ImportRecord $record): array
    {
        return ['group' => $record->group?->code] + $record->only(self::FIELDS);
    }

    /**
     * All values, with the flight and arrival that follow from the group.
     *
     * @return array<string, ?string>
     */
    private function everything(ImportRecord $record): array
    {
        return $this->current($record) + ['flight' => $record->group?->flight_no, 'arrival' => $record->group?->arrival()];
    }

    /** Data entry does not overrule a refusal alone. ChangeRequests holds the way through the supervisor. */
    private function assertNotRefused(ImportRecord $record): void
    {
        if ($record->refresh()->status === RecordStatus::Refused) {
            throw new NotAllowedNow(__('This person was refused. Send a request to your supervisor to change the record.'));
        }
    }

    /** A repeat or a removed row does not count, so changing it would have no effect. */
    private function assertCounted(ImportRecord $record): void
    {
        if ($record->status === RecordStatus::Duplicate) {
            throw new NotAllowedNow(__('This row is a repeat. Change the row that is counted instead.'));
        }
        if ($record->status === RecordStatus::Removed) {
            throw new NotAllowedNow(__('This person was taken off the list.'));
        }
    }

    /** @return Collection<int, ImportRecord> */
    private function withRepeatedRows(ImportRecord $record): Collection
    {
        return $record->duplicates()->get()->prepend($record);
    }

    /**
     * Cleans the record again: the corrected values first, then what we already had, then what arrived.
     *
     * @param  array<string, string>  $changes
     */
    private function clean(ImportRecord $record, array $changes): CleanRow
    {
        [$cleaner, $source] = $this->importer->sourceOf($record);
        $current = $this->current($record);
        $value = fn (string $field, mixed $arrived) => array_key_exists($field, $changes) ? $changes[$field] : ($current[$field] ?? $arrived);

        $fields = ['flight' => $source->fields['flight'] ?? null, 'arrival' => $source->fields['arrival'] ?? null];
        foreach (['name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group'] as $field) {
            $fields[$field] = $value($field, $source->fields[$field] ?? null);
        }

        $passports = $source->passports;
        if ($number = $value('passport_no', null)) {
            // When the office picks one of several listed passports, its own expiry date comes with it.
            $listed = count($passports) === 1 ? $passports[0] : collect($passports)->firstWhere('number', $number);
            $passports = [['number' => $number, 'expires' => $value('passport_expires', $listed['expires'] ?? null)]];
        }

        return $this->importer->cleanOne($cleaner, new ParsedRow($source->ref, $source->raw, $fields, $passports), $this->isConfirmed($record, $changes));
    }

    /**
     * Somebody saw the passport and said the number is right. That holds for this number only.
     *
     * @param  array<string, string>  $changes
     */
    private function isConfirmed(ImportRecord $record, array $changes): bool
    {
        return isset($changes['passport_confirmed']) || ($record->passport_confirmed && ! isset($changes['passport_no']));
    }

    /**
     * The message for the person at the keyboard. An unusual number may be right, and then it can be confirmed.
     *
     * @param  array{code: IssueCode, detail: string, params: array<string, mixed>}  $issue
     */
    public static function messageOf(array $issue): string
    {
        $message = (new RecordIssue(['detail' => $issue['detail'], 'params' => $issue['params']]))->message();

        return $issue['code'] === IssueCode::PassportFormat && PassportRepair::isPossible((string) $issue['params']['number'])
            ? $message.' '.__('If the passport itself shows exactly this number, tick the box under it.')
            : $message;
    }

    /**
     * The value a problem is about. An unclear date can be either of the two dates.
     *
     * @param  array{code: IssueCode, detail: string, params: array<string, mixed>}  $issue
     */
    public static function fieldOf(array $issue): ?string
    {
        return $issue['code']->field() ?? ($issue['code'] === IssueCode::UnclearDate ? (str_contains($issue['detail'], 'expiry') ? 'passport_expires' : 'birth_date') : null);
    }

    /**
     * A person may not replace one problem with another. An expired passport is allowed: it is a fact, and the record is refused.
     *
     * @param  array<string, string>  $changes
     */
    private function rejectBadValues(CleanRow $clean, array $changes): void
    {
        foreach ($clean->issues as $issue) {
            $field = self::fieldOf($issue);

            $isTouched = array_key_exists($field ?? '', $changes) || ($field === 'passport_no' && isset($changes['passport_confirmed']));

            if ($isTouched && ! $issue['code']->isRefusal()) {
                throw ValidationException::withMessages([$field => self::messageOf($issue)]);
            }
        }

        self::assertMobileIsRead($clean, $changes['mobile'] ?? null);
    }

    /** A mobile number is optional, but one that was typed may not disappear without a word. */
    public static function assertMobileIsRead(CleanRow $clean, ?string $typed): void
    {
        if (trim((string) $typed) !== '' && $clean->values['mobile'] === null) {
            throw ValidationException::withMessages(['mobile' => __('This mobile number cannot be read. Write it with the country code, for example +62.')]);
        }
    }

    /** Replace the problems found in the row itself. Those found by comparing rows belong to ListReconciler. */
    private function saveIssues(ImportRecord $record, CleanRow $clean): void
    {
        $record->issues()->where('scope', RecordIssue::RECORD)->delete();

        foreach ($clean->issues as $issue) {
            $record->issues()->create(['scope' => RecordIssue::RECORD] + $issue);
        }
    }
}
