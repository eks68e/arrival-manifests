<?php

namespace App\Importing;

use App\Approval\DisputeWatch;
use App\Approval\NotAllowedNow;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\PassportRuling;
use App\Models\Pilgrim;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\StatusChange;
use Illuminate\Database\Eloquent\Collection;

/**
 * Compares the current lists of all offices and gives every record its final state.
 *
 * It starts again from the cleaned rows each time, so the answer does not depend on
 * which office sent its file first.
 */
class ListReconciler
{
    /** @var array<int, list<array{code: IssueCode, detail: string, params: array<string, mixed>}>> */
    private array $issues = [];

    /** @var array<int, int> repeated record id => the record we kept */
    private array $duplicateOf = [];

    /** @var Collection<int, ImportRecord> every row of a passport that two offices list, also the locked ones */
    private Collection $disputed;

    public function __construct(private readonly DisputeWatch $disputes) {}

    /**
     * An approved list is locked: other offices' files can never change it, only operations' decisions can.
     *
     * @return array{added: int, updated: int, removed: int, unchanged: int} pilgrims of the office that caused this
     */
    public function run(ManifestImport $cause): array
    {
        $this->issues = $this->duplicateOf = [];

        $records = ImportRecord::query()
            ->whereHas('import', fn ($query) => $query->where('is_current', true))
            ->with(['group', 'import', 'issues' => fn ($query) => $query->where('scope', RecordIssue::RECORD)])
            ->withCount(['changes as corrections_count' => fn ($query) => $query->where('kind', RecordChange::CORRECTION)])
            ->orderBy('office_id')->orderBy('position')
            ->get();

        $counted = $records->whereNull('removed_reason');
        $this->compareInsideOffices($counted);
        $this->compareBetweenOffices($counted);

        $statuses = $records->mapWithKeys(fn (ImportRecord $record) => [$record->id => $this->status($record)])->all();
        $statuses = $this->fillGroupsInFileOrder($records, $statuses);

        foreach ($records as $record) {
            if ($statuses[$record->id] === RecordStatus::Waiting && $record->import->stage === ListStage::Approved) {
                throw new NotAllowedNow(__('This would leave an open problem in an approved list, so nothing was changed.'));
            }
        }

        $this->saveIssues($records);
        $this->saveStatuses($records, $statuses, $cause);
        $this->disputes->update($this->disputed);

        return $this->syncPilgrims($records, $cause);
    }

    /**
     * Rows of one office with the same passport: a repeat, two groups for one person, or two people.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function compareInsideOffices(Collection $records): void
    {
        $repeated = $records->whereNotNull('passport_no')
            ->groupBy(fn (ImportRecord $r) => "{$r->office_id}|{$r->passport_no}")
            ->filter(fn (Collection $rows) => $rows->count() > 1);

        foreach ($repeated as $rows) {
            if ($this->countDistinct($rows, fn ($r) => Text::nameKey($r->name).'|'.$r->birth_date) > 1) {
                $this->flag($rows, IssueCode::PassportShared, 'These rows have the same passport but a different name or birth date: :rows.', ['rows' => $this->refs($rows)]);

                continue;
            }

            // The same person: keep the first row in each group.
            $kept = new Collection;
            foreach ($rows->groupBy('group_id') as $sameGroup) {
                $details = fn ($r) => implode('|', [$r->sex, $r->nationality, $r->mobile, $r->passport_expires]);

                if ($this->countDistinct($sameGroup, $details) > 1) {
                    $this->flag($sameGroup, IssueCode::RepeatedDetailsDiffer, 'Which row is right? :rows', ['rows' => $this->refs($sameGroup)]);
                } else {
                    foreach ($sameGroup->slice(1) as $extra) {
                        $this->duplicateOf[$extra->id] = $sameGroup->first()->id;
                    }
                }

                $kept->push($sameGroup->first());
            }

            if ($kept->count() > 1) {
                $places = $kept->map(fn ($r) => ($r->group->code ?? '?')." ({$r->source_ref})")->values()->all();
                $this->flag($kept, IssueCode::TwoGroups, 'This person is in more than one group: :places. Which one is right?', ['places' => $places]);
            }
        }

        $this->findSecondPassports($records);
    }

    /**
     * One pilgrim has one passport. The same name, birth date, sex and nationality with two numbers would be counted twice.
     * A row with an expired passport is refused already, so it does not count here.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function findSecondPassports(Collection $records): void
    {
        $records->reject(fn (ImportRecord $r) => $r->passport_no === null || $r->name === null || $r->birth_date === null
                || isset($this->duplicateOf[$r->id]) || $r->issues->contains(fn (RecordIssue $issue) => $issue->code->isRefusal()))
            ->groupBy(fn (ImportRecord $r) => implode('|', [$r->office_id, Text::nameKey($r->name), $r->birth_date, $r->sex, $r->nationality]))
            ->filter(fn (Collection $rows) => $rows->pluck('passport_no')->unique()->count() > 1)
            ->each(fn (Collection $rows) => $this->flag($rows, IssueCode::TwoPassports, 'These rows have the same name and birth date but different passports: :rows. Take off the wrong one. If they are two people, write each full name as in the passport.', ['rows' => $this->refs($rows)]));
    }

    /**
     * The messages never name the other office or show its data.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function compareBetweenOffices(Collection $records): void
    {
        $records = $records->whereNotNull('passport_no')->reject(fn (ImportRecord $r) => isset($this->duplicateOf[$r->id]));

        $refused = PassportRuling::where('travels', false)->get()->keyBy(fn ($ruling) => "{$ruling->passport_no}|{$ruling->office_id}");
        [$lost, $open] = $records->partition(fn (ImportRecord $r) => $refused->has("{$r->passport_no}|{$r->office_id}"));
        $this->flag($lost, IssueCode::OtherOfficeChosen, 'Operations decided that this pilgrim travels with another office.');

        $active = Pilgrim::where('is_active', true)->pluck('office_id', 'passport_no');
        $locked = fn (ImportRecord $r) => $r->import->stage === ListStage::Approved && $active->get($r->passport_no) === $r->office_id;

        $shared = $open->countBy(fn (ImportRecord $r) => "{$r->passport_no}|{$r->office_id}")->keys()->countBy(fn (string $key) => strstr($key, '|', true))->filter(fn (int $offices) => $offices > 1);
        $this->disputed = $open->filter(fn (ImportRecord $r) => $shared->has($r->passport_no))->values();
        $this->flag($this->disputed->reject($locked), IssueCode::TwoOffices, 'Another office has also listed this passport. Check the details of this person, then send your request to operations. The person waits until operations decides.');
    }

    /** The one state of a record. The order matters: refused is stronger than waiting, waiting stronger than fixed. */
    private function status(ImportRecord $record): RecordStatus
    {
        if ($record->removed_reason !== null) {
            return RecordStatus::Removed;
        }

        if (isset($this->duplicateOf[$record->id])) {
            return RecordStatus::Duplicate;
        }

        $codes = [...$record->issues->pluck('code'), ...array_column($this->issues[$record->id] ?? [], 'code')];

        return match (true) {
            array_any($codes, fn (IssueCode $code) => $code->isRefusal()) => RecordStatus::Refused,
            $codes !== [] => RecordStatus::Waiting,
            $record->corrections_count > 0 => RecordStatus::Fixed,
            default => RecordStatus::Accepted,
        };
    }

    /**
     * When more people are ready than the group can hold, the first ones in the office's file get the places
     * and the others wait. The office decides that order, and can take somebody off to give the place to the next.
     *
     * @param  Collection<int, ImportRecord>  $records  in the order of the file
     * @param  array<int, RecordStatus>  $statuses  by record id
     * @return array<int, RecordStatus>
     */
    private function fillGroupsInFileOrder(Collection $records, array $statuses): array
    {
        $ready = $records->filter(fn (ImportRecord $r) => $statuses[$r->id]->isConfirmed())->groupBy('group_id');

        foreach ($ready as $people) {
            $group = $people->first()->group;

            $tooMany = $people->slice($group->capacity);
            $this->flag($tooMany, IssueCode::GroupOverCapacity, ':group has :capacity places and :count people are ready. The first ones in the file got the places. If this person should go first, ask the Hajj affairs office of their country, then take somebody else off.', ['group' => $group->code, 'capacity' => $group->capacity, 'count' => $people->count()]);

            foreach ($tooMany as $person) {
                $statuses[$person->id] = RecordStatus::Waiting;
            }
        }

        return $statuses;
    }

    /**
     * Replace the problems that came from comparing rows. Those found in a row itself stay.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function saveIssues(Collection $records): void
    {
        $rows = [];
        foreach ($this->issues as $id => $issues) {
            foreach ($issues as $issue) {
                $rows[] = ['import_record_id' => $id, 'code' => $issue['code']->value, 'scope' => RecordIssue::LIST, 'detail' => $issue['detail'], 'params' => json_encode($issue['params'], JSON_UNESCAPED_UNICODE)];
            }
        }

        foreach ($records->pluck('id')->chunk(500) as $ids) {
            RecordIssue::where('scope', RecordIssue::LIST)->whereIn('import_record_id', $ids)->delete();
        }
        foreach (array_chunk($rows, 500) as $part) {
            RecordIssue::insert($part);
        }
    }

    /**
     * Save the new states, and note each one that changed and the file that caused it.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  array<int, RecordStatus>  $statuses  by record id
     */
    private function saveStatuses(Collection $records, array $statuses, ManifestImport $cause): void
    {
        $history = [];

        foreach ($records as $record) {
            $old = $record->status;
            $record->status = $statuses[$record->id];
            // A removed repeat stays linked to its row, so both can be put back together.
            $record->duplicate_of_id = $this->duplicateOf[$record->id] ?? ($record->status === RecordStatus::Removed ? $record->duplicate_of_id : null);

            if ($old !== $record->status) {
                $history[] = [
                    'import_record_id' => $record->id,
                    'manifest_import_id' => $cause->id,
                    'from_status' => $old?->value,
                    'to_status' => $record->status->value,
                    'created_at' => now(),
                ];
            }

            if ($record->isDirty()) {
                $record->save();
            }
        }

        foreach (array_chunk($history, 500) as $part) {
            StatusChange::insert($part);
        }
    }

    /**
     * Make the pilgrims table match the confirmed records. People are switched off, never deleted.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @return array{added: int, updated: int, removed: int, unchanged: int}
     */
    private function syncPilgrims(Collection $records, ManifestImport $cause): array
    {
        $summary = ['added' => 0, 'updated' => 0, 'removed' => 0, 'unchanged' => 0];
        $pilgrims = Pilgrim::all()->keyBy('passport_no');
        $confirmed = $records->filter(fn (ImportRecord $r) => $r->status->isConfirmed())->keyBy('passport_no');

        foreach ($confirmed as $passport => $record) {
            $pilgrim = $pilgrims->get($passport) ?? new Pilgrim(['passport_no' => $passport]);
            $wasActive = $pilgrim->exists && $pilgrim->is_active;

            $pilgrim->fill($record->only([
                'office_id', 'group_id', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'passport_expires',
            ]) + ['is_active' => true]);
            $result = ! $wasActive ? 'added' : ($pilgrim->isDirty() ? 'updated' : 'unchanged');
            $pilgrim->import_record_id = $record->id;
            $pilgrim->save();

            if ($record->office_id === $cause->office_id) {
                $summary[$result]++;
            }
        }

        foreach ($pilgrims->where('is_active', true)->diffKeys($confirmed) as $pilgrim) {
            $pilgrim->update(['is_active' => false]);

            if ($pilgrim->office_id === $cause->office_id) {
                $summary['removed']++;
            }
        }

        return $summary;
    }

    /**
     * Give all these rows the same problem.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  array<string, mixed>  $params  values for the :names in the detail
     */
    private function flag(Collection $records, IssueCode $code, string $detail, array $params = []): void
    {
        foreach ($records as $record) {
            $this->issues[$record->id][] = ['code' => $code, 'detail' => $detail, 'params' => $params];
        }
    }

    /**
     * How many different answers the rows give.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  callable(ImportRecord): string  $key
     */
    private function countDistinct(Collection $records, callable $key): int
    {
        return $records->map($key)->unique()->count();
    }

    /**
     * @param  Collection<int, ImportRecord>  $records
     * @return list<string>
     */
    private function refs(Collection $records): array
    {
        return $records->pluck('source_ref')->values()->all();
    }
}
