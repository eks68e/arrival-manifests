<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\CleanRow;
use App\Importing\ListReconciler;
use App\Importing\ManifestImporter;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\RecordIssue;
use App\Models\User;
use App\Support\SourceRef;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds one person to a group without a new file. The values pass the same rules as an imported file,
 * but here somebody is at the keyboard, so a bad value is sent back at once instead of waiting on the list.
 */
class PersonAdder
{
    public const FIELDS = ['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile'];

    public function __construct(
        private readonly ManifestImporter $importer,
        private readonly ListReconciler $reconciler,
        private readonly ListWorkflow $workflow,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /**
     * Data entry adds a person while the list is with the office, and the supervisor is told. An approved list goes through ChangeRequests.
     *
     * @param  array<string, ?string>  $input
     */
    public function add(Group $group, array $input, User $by, string $reason): ImportRecord
    {
        return DB::transaction(function () use ($group, $input, $by, $reason) {
            $list = $this->listOf($group);
            $this->workflow->assertEditable($list);
            $record = $this->insert($list, $group, $input);
            $this->log->record(DecisionAction::RecordAdded, $by, $reason, $list, $record, $this->details($group, $input));
            $this->notify->tell($this->notify->office($list->office_id, Role::Supervisor), ':by added :name to flight :flight.', ['by' => $by->username, 'name' => $record->name, 'flight' => $group->flight_no], route('records.show', $record, absolute: false), $reason);

            return $record;
        });
    }

    /** The current list of the group's office, locked until the change is saved. */
    public function listOf(Group $group): ManifestImport
    {
        return $group->office->currentImport()->lockForUpdate()->first() ?? throw new NotAllowedNow(__('Upload the list of your office first.'));
    }

    /**
     * Save the person and compare all lists again. Call it inside a transaction.
     *
     * @param  array<string, ?string>  $input
     */
    public function insert(ManifestImport $list, Group $group, array $input): ImportRecord
    {
        $clean = $this->check($list, $group, $input);
        $number = $list->records()->where('is_added', true)->count() + 1;

        $record = $list->records()->create([
            'office_id' => $list->office_id,
            'position' => (int) $list->records()->max('position') + 1,
            'source_ref' => "Added by hand {$number}",
            'raw' => $clean->source->raw,
            'is_added' => true,
        ] + $clean->values);
        $record->changes()->createMany($clean->changes);
        $this->reconciler->run($list);

        if ($record->refresh()->status === RecordStatus::Refused) {
            throw new NotAllowedNow($record->issues->map->message()->join(' '));
        }

        return $record;
    }

    /**
     * Everything that can be known before saving. A request is checked when it is made and again when it is agreed to.
     *
     * @param  array<string, ?string>  $input
     */
    public function check(ManifestImport $list, Group $group, array $input): CleanRow
    {
        $this->assertHasPlace($group);
        $clean = $this->importer->cleanTyped($list->office, ['group' => $group->code] + $input);

        foreach ($clean->issues as $issue) {
            throw ValidationException::withMessages([RecordCorrector::fieldOf($issue) ?? 'name' => (new RecordIssue(['detail' => $issue['detail'], 'params' => $issue['params']]))->message()]);
        }
        if (trim((string) ($input['mobile'] ?? '')) !== '' && $clean->values['mobile'] === null) {
            throw ValidationException::withMessages(['mobile' => __('This mobile number cannot be read. Write it with the country code, for example +62.')]);
        }

        $this->assertNotListed($list, $clean->values['passport_no']);

        return $clean;
    }

    /**
     * One person too many would stop everybody in the group, because the system does not choose who stays.
     * So this counts the people who are ready, also those who already wait for a place.
     */
    public function hasPlace(Group $group): bool
    {
        return $group->capacity > ImportRecord::where('group_id', $group->id)->whereRelation('import', 'is_current', true)
            ->where(fn ($query) => $query->whereIn('status', [RecordStatus::Accepted, RecordStatus::Fixed])
                ->orWhereHas('issues', fn ($issues) => $issues->where('code', IssueCode::GroupOverCapacity)))
            ->count();
    }

    /**
     * @param  array<string, ?string>  $input
     * @return list<array{field: string, old: null, new: ?string}>
     */
    public function details(Group $group, array $input): array
    {
        $given = array_filter($input, fn (?string $value) => $value !== null && $value !== '');

        return array_map(fn (string $field, ?string $value) => ['field' => $field, 'old' => null, 'new' => $value], ['group', ...array_keys($given)], [$group->code, ...array_values($given)]);
    }

    private function assertHasPlace(Group $group): void
    {
        if (! $this->hasPlace(Group::whereKey($group->id)->lockForUpdate()->firstOrFail())) {
            throw new NotAllowedNow(__('Flight :flight is full. Ask for more places first.', ['flight' => $group->flight_no]));
        }
    }

    /** The messages never name the other office or show its data. */
    private function assertNotListed(ManifestImport $list, string $passport): void
    {
        $rows = ImportRecord::where('passport_no', $passport)->whereNull('removed_reason')->whereRelation('import', 'is_current', true)->get();

        if ($own = $rows->firstWhere('office_id', $list->office_id)) {
            throw ValidationException::withMessages(['passport_no' => __('This passport is already on your list: :row.', ['row' => SourceRef::label($own->source_ref)])]);
        }
        if ($rows->isNotEmpty() && $list->stage === ListStage::Approved) {
            throw ValidationException::withMessages(['passport_no' => __('Another office has also listed this passport, so it cannot be added to an approved list. Ask to reopen the list, and operations will decide.')]);
        }
    }
}
