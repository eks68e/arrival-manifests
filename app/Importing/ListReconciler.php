<?php

namespace App\Importing;

use App\Approval\DisputeWatch;
use App\Approval\NotAllowedNow;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\OpenDispute;
use App\Models\PassportRuling;
use App\Models\Pilgrim;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\StatusChange;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Compares the current lists that a change can touch and gives every record in them its final state.
 *
 * It starts again from the cleaned rows each time, so the answer does not depend on which office sent its file first.
 * The work grows with the lists of the offices involved, not with the whole season. See affectedOffices().
 */
class ListReconciler
{
    /** @var array<int, list<array{code: IssueCode, detail: string, params: array<string, mixed>}>> */
    private array $issues = [];

    /** @var array<int, int> repeated record id => the record we kept */
    private array $duplicateOf = [];

    /** @var Collection<int, ImportRecord> every row of a passport that two offices list, also the locked ones */
    private Collection $disputed;

    /** @var list<int> the offices whose lists are compared again */
    private array $offices = [];

    /** @var SupportCollection<int, string> passports that two offices listed until now */
    private SupportCollection $ended;

    /** @var SupportCollection<string, bool> "passport|office" when operations decided against that office */
    private SupportCollection $refused;

    public function __construct(private readonly DisputeWatch $disputes) {}

    /**
     * An approved list is locked: other offices' files can never change it, only operations' decisions can.
     *
     * @param  bool  $everyOffice  compare all lists again, for a change of the rules themselves
     * @return array{added: int, updated: int, removed: int, unchanged: int} pilgrims of the office that caused this
     */
    public function run(ManifestImport $cause, bool $everyOffice = false): array
    {
        $this->issues = $this->duplicateOf = [];
        $this->refused = PassportRuling::where('travels', false)->toBase()->get(['passport_no', 'office_id'])
            ->mapWithKeys(fn ($ruling) => ["{$ruling->passport_no}|{$ruling->office_id}" => true]);
        $affected = $this->affectedOffices($cause->office_id);
        $this->offices = $everyOffice ? ManifestImport::where('is_current', true)->pluck('office_id')->push($cause->office_id)->unique()->values()->all() : $affected;

        // Nobody may approve one of these lists between reading it and saving the answer. Always in the same order, so two never wait for each other.
        ManifestImport::where('is_current', true)->whereIn('office_id', $this->offices)->orderBy('id')->lockForUpdate()->pluck('id');

        $records = ImportRecord::query()
            ->whereIn('office_id', $this->offices)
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
        $this->disputes->update($this->disputed, $this->ended);

        return $this->syncPilgrims($records, $cause);
    }

    /**
     * The office itself, the offices that list one of its passports now, and those that wait for a passport
     * which only one office still lists. Nobody else's answer can change.
     *
     * @return list<int>
     */
    private function affectedOffices(int $officeId): array
    {
        $sharing = $this->elsewhere([$officeId])->distinct()->pluck('other.office_id');

        // The office may just have dropped a passport, so the lists no longer show the connection. The open disputes do.
        $known = OpenDispute::pluck('passport_no');
        $listed = $known->isEmpty() ? collect() : $this->counted('mine')->whereIn('mine.passport_no', OpenDispute::select('passport_no'))
            ->distinct()->get(['mine.passport_no', 'mine.office_id'])->groupBy('passport_no');
        $this->ended = $known->filter(fn (string $passport) => $listed->get($passport, collect())
            ->reject(fn ($row) => $this->refused->has("{$passport}|{$row->office_id}"))->count() < 2)->values();

        return $listed->only($this->ended)->flatten(1)->pluck('office_id')->merge($sharing)->push($officeId)->unique()->values()->all();
    }

    /** Rows of current lists that count and have a passport number. */
    private function counted(string $as): Builder
    {
        return DB::table("import_records as {$as}")->join("manifest_imports as {$as}_list", "{$as}_list.id", '=', "{$as}.manifest_import_id")
            ->where("{$as}_list.is_current", true)->whereNull("{$as}.removed_reason")->whereNotNull("{$as}.passport_no");
    }

    /**
     * Rows of all other offices with a passport that these offices list too, found by the index on the passport number.
     *
     * @param  list<int>  $offices
     */
    private function elsewhere(array $offices): Builder
    {
        return $this->counted('mine')->whereIn('mine.office_id', $offices)
            ->join('import_records as other', 'other.passport_no', '=', 'mine.passport_no')
            ->join('manifest_imports as other_list', 'other_list.id', '=', 'other.manifest_import_id')
            ->where('other_list.is_current', true)->whereNull('other.removed_reason')->whereNotIn('other.office_id', $offices);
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

        [$lost, $open] = $records->partition(fn (ImportRecord $r) => $this->refused->has("{$r->passport_no}|{$r->office_id}"));
        $this->flag($lost, IssueCode::OtherOfficeChosen, 'Operations decided that this pilgrim travels with another office.');

        $elsewhere = $this->elsewhere($this->offices)->distinct()->get(['other.passport_no', 'other.office_id'])
            ->map(fn ($row) => "{$row->passport_no}|{$row->office_id}")->reject(fn (string $key) => $this->refused->has($key));
        $shared = $open->toBase()->map(fn (ImportRecord $r) => "{$r->passport_no}|{$r->office_id}")->merge($elsewhere)->unique()
            ->countBy(fn (string $key) => strstr($key, '|', true))->filter(fn (int $offices) => $offices > 1);
        $this->disputed = $open->filter(fn (ImportRecord $r) => $shared->has($r->passport_no))->values();

        $active = Pilgrim::where('is_active', true)->whereIn('passport_no', $this->disputed->pluck('passport_no')->unique())->pluck('office_id', 'passport_no');
        $locked = fn (ImportRecord $r) => $r->import->stage === ListStage::Approved && $active->get($r->passport_no) === $r->office_id;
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
        $history = $moved = [];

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

            if ($record->isDirty('duplicate_of_id')) {
                $record->save();
            } elseif ($old !== $record->status) {
                $moved[$record->status->value][] = $record->id;
            }
        }

        foreach ($moved as $status => $ids) {
            foreach (array_chunk($ids, 500) as $part) {
                ImportRecord::whereIn('id', $part)->update(['status' => $status]);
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
        $fields = ['office_id', 'group_id', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'passport_expires'];
        $confirmed = $records->filter(fn (ImportRecord $r) => $r->status->isConfirmed())->keyBy('passport_no');
        $pilgrims = DB::table('pilgrims')->whereIn('office_id', $this->offices)
            ->orWhereIn('passport_no', $this->counted('mine')->whereIn('mine.office_id', $this->offices)->select('mine.passport_no'))
            ->get()->keyBy('passport_no');
        $save = [];

        foreach ($confirmed as $passport => $record) {
            $pilgrim = $pilgrims->get($passport);
            $values = Arr::only($record->getAttributes(), $fields);
            $same = $pilgrim && array_all($fields, fn (string $field) => (string) $pilgrim->{$field} === (string) $values[$field]);
            $result = ! $pilgrim?->is_active ? 'added' : ($same ? 'unchanged' : 'updated');

            if ($result !== 'unchanged' || (int) $pilgrim->import_record_id !== $record->id) {
                $save[] = ['passport_no' => $passport, 'import_record_id' => $record->id, 'is_active' => true] + $values;
            }
            if ($record->office_id === $cause->office_id) {
                $summary[$result]++;
            }
        }

        foreach (array_chunk($save, 500) as $part) {
            Pilgrim::upsert($part, ['passport_no'], ['import_record_id', 'is_active', ...$fields]);
        }

        $gone = $pilgrims->where('is_active', true)->whereIn('office_id', $this->offices)->diffKeys($confirmed);
        $summary['removed'] = $gone->where('office_id', $cause->office_id)->count();
        foreach ($gone->pluck('id')->chunk(500) as $ids) {
            Pilgrim::whereIn('id', $ids)->update(['is_active' => false]);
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
