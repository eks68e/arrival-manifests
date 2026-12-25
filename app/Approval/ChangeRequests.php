<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\ListReconciler;
use App\Models\ChangeRequest;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Changes that data entry may not make alone.
 *
 * An approved list takes three people: data entry asks, the supervisor passes it on, and operations agrees.
 * A person the system refused, on a list that is not approved yet, takes two: data entry asks and the supervisor
 * answers. More places in a group always take three people, because groups belong to operations. Either way the
 * answer goes back to data entry.
 *
 * An approved list can be changed until 24 hours before the flight. After that nobody can ask, pass on or agree.
 * PilgrimClaims writes the requests about a pilgrim of two offices, and DisputeDesk answers them.
 */
class ChangeRequests
{
    public function __construct(
        private readonly RecordCorrector $corrector,
        private readonly PersonAdder $adder,
        private readonly ListReconciler $reconciler,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /**
     * Data entry asks for new values. Nothing changes until the last person agrees.
     *
     * @param  array<string, ?string>  $input
     */
    public function askToCorrect(ImportRecord $record, array $input, User $by, string $reason): ChangeRequest
    {
        return $this->ask(ChangeKind::Correct, $record->import, $record, $by, $reason, $this->corrector->changes($record, $input));
    }

    /** Data entry asks to take a confirmed or refused person off the list. */
    public function askToRemove(ImportRecord $record, User $by, string $reason): ChangeRequest
    {
        if (! $record->status->isConfirmed() && $record->status !== RecordStatus::Refused) {
            throw new NotAllowedNow(__('This person is not a confirmed pilgrim, so there is nothing to take off.'));
        }

        return $this->ask(ChangeKind::Remove, $record->import, $record, $by, $reason);
    }

    /** Data entry asks to open the whole list again, when there is too much to change one by one. */
    public function askToReopen(ManifestImport $list, User $by, string $reason): ChangeRequest
    {
        return $this->ask(ChangeKind::Reopen, $list, null, $by, $reason);
    }

    /**
     * Data entry asks for more places in a group, at any stage of the list. groups.csv belongs to operations,
     * so the supervisor can only pass this on.
     */
    public function askForPlaces(Group $group, int $places, User $by, string $reason): ChangeRequest
    {
        return DB::transaction(function () use ($group, $places, $by, $reason) {
            $group = Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $list = $group->office->currentImport()->first() ?? throw new NotAllowedNow(__('Upload the list of your office first.'));
            $this->assertMorePlaces($group, $places);
            $this->assertInTime($list, [$group]);

            if (ChangeRequest::where('group_id', $group->id)->where('kind', ChangeKind::Places)->whereIn('status', ChangeRequest::UNANSWERED)->exists()) {
                throw new NotAllowedNow(__('A request about this is already waiting for an answer.'));
            }

            $request = $list->changeRequests()->create([
                'office_id' => $group->office_id, 'group_id' => $group->id, 'kind' => ChangeKind::Places, 'changes' => ['capacity' => $places],
                'reason' => $reason, 'status' => ChangeRequest::WITH_SUPERVISOR, 'requested_by' => $by->id,
            ]);
            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $list, details: $this->details($request));
            $this->notify->tell($this->notify->office($group->office_id, Role::Supervisor), ':by asks for more places on flight :flight.', ['by' => $by->username, 'flight' => $group->flight_no], $this->url(), $reason);

            return $request;
        });
    }

    /**
     * Data entry asks to add a person to an approved list. Until approval PersonAdder adds the person directly.
     *
     * @param  array<string, ?string>  $input
     */
    public function askToAdd(Group $group, array $input, User $by, string $reason): ChangeRequest
    {
        return DB::transaction(function () use ($group, $input, $by, $reason) {
            $list = $this->adder->listOf($group);
            $this->assertApproved($list);
            $this->assertInTime($list, [$group]);
            $values = array_intersect_key($this->adder->check($list, $group, $input)->values, array_flip(PersonAdder::FIELDS)) + (empty($input['passport_confirmed']) ? [] : ['passport_confirmed' => '1']);

            if ($list->changeRequests()->where('kind', ChangeKind::Add)->whereIn('status', ChangeRequest::UNANSWERED)->where('changes->passport_no', $values['passport_no'])->exists()) {
                throw new NotAllowedNow(__('A request about this is already waiting for an answer.'));
            }

            $request = $list->changeRequests()->create([
                'office_id' => $group->office_id, 'group_id' => $group->id, 'kind' => ChangeKind::Add, 'changes' => $values,
                'reason' => $reason, 'status' => ChangeRequest::WITH_SUPERVISOR, 'requested_by' => $by->id,
            ]);
            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $list, details: $this->details($request));
            $this->notify->tell($this->notify->office($group->office_id, Role::Supervisor), ':by asks to add a pilgrim to flight :flight.', ['by' => $by->username, 'flight' => $group->flight_no], $this->url(), $reason);

            return $request;
        });
    }

    /** The supervisor supports the request and sends it to operations. */
    public function forward(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->move($request, ChangeRequest::WITH_SUPERVISOR, ['status' => ChangeRequest::OPEN, 'forwarded_by' => $by->id, 'forward_reason' => $reason, 'forwarded_at' => now()]);
            $this->assertStillPossible($request);
            $this->log->record(DecisionAction::ChangeForwarded, $by, $reason, $request->import, $request->record, $this->details($request));
            $this->notify->tell($this->notify->everyone(Role::Reviewer), match ($request->kind) {
                ChangeKind::Places => ':by (:office) asks for more places on flight :flight.',
                ChangeKind::Add => ':by (:office) asks to add a pilgrim to flight :flight.',
                ChangeKind::Claim => ':by (:office) asks to keep a pilgrim that another office also lists.',
                default => ':by (:office) asks for a change to an approved list.',
            }, ['by' => $by->username, 'office' => $request->office->name, 'flight' => $request->group?->flight_no], $request->kind === ChangeKind::Claim ? route('disputes.index', absolute: false) : $this->url(), $reason);
            $this->notify->tell(collect([$request->requester]), ':by passed your change request to operations.', ['by' => $by->username], $this->url(), $reason);
        });
    }

    /** The supervisor agrees to change a refused person, and the change is made in the same transaction. */
    public function agreeAsSupervisor(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $list = $request->import()->lockForUpdate()->firstOrFail();

            if ($request->kind === ChangeKind::Places) {
                throw new NotAllowedNow(__('Only operations can add places. Pass the request on.'));
            }

            if ($request->kind === ChangeKind::Claim) {
                throw new NotAllowedNow(__('Only operations can decide about a pilgrim of two offices. Pass the request on.'));
            }

            if (! $list->is_current || ! $list->stage->isInOffice()) {
                throw new NotAllowedNow(__('The supervisor can agree only while the list is in the office. The stage of the list is: :stage.', ['stage' => $list->stage->label()]));
            }

            $this->answer($request, ChangeRequest::WITH_SUPERVISOR, ChangeRequest::AGREED, $by, $reason);
            $this->apply($request, $by, $reason);
            $this->notify->tell($this->requesterAndList($request), ':by agreed to the change, and it was made.', ['by' => $by->username], $this->recordUrl($request), $reason);
        });
    }

    /** The supervisor does not support it. Operations never sees it. */
    public function declineAsSupervisor(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::WITH_SUPERVISOR, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $request->import, $request->record);
            $this->notify->tell(collect([$request->requester]), ':by declined your change request.', ['by' => $by->username], $this->recordUrl($request), $reason);
        });
    }

    /** Operations agrees, and the change is made in the same transaction: both are saved or neither is. */
    public function agree(ChangeRequest $request, User $by, string $reason): void
    {
        $this->assertNotAClaim($request);

        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::OPEN, ChangeRequest::AGREED, $by, $reason);
            $this->assertStillPossible($request);
            $this->apply($request, $by, $reason);

            $this->tellOffice($request, $request->kind === ChangeKind::Reopen
                ? ':by agreed to reopen the list. Data entry can correct it now.'
                : ':by agreed to the change, and it was made.', $by, $reason);
        });
    }

    /** Operations says no. The approved list stays as it is. */
    public function decline(ChangeRequest $request, User $by, string $reason): void
    {
        $this->assertNotAClaim($request);

        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::OPEN, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $request->import, $request->record);
            $this->tellOffice($request, ':by declined the change request.', $by, $reason);
        });
    }

    /** Record who agreed and make the change that was asked for. The values are checked again: the record may have changed since. */
    private function apply(ChangeRequest $request, User $by, string $reason): void
    {
        if ($request->kind === ChangeKind::Add) {
            $record = $this->adder->insert($request->import, $request->group, $request->changes);
            $request->forceFill(['import_record_id' => $record->id])->save();
            $this->log->record(DecisionAction::ChangeAgreed, $by, $reason, $request->import, $record, $this->details($request));

            return;
        }

        $record = $request->record;
        $decision = $this->log->record(DecisionAction::ChangeAgreed, $by, $reason, $request->import, $record, $this->details($request));

        match ($request->kind) {
            ChangeKind::Correct => $this->corrector->applyCorrection($record, $this->corrector->changes($record, $request->changes), $decision),
            ChangeKind::Remove => $this->corrector->applyRemoval($record, $request->reason),
            ChangeKind::Reopen => $this->reopen($request, $by),
            ChangeKind::Places => $this->addPlaces($request),
            ChangeKind::Claim => $this->assertNotAClaim($request),
        };
    }

    /** The people who waited only for a place are confirmed at once, in the list the office has now. */
    private function addPlaces(ChangeRequest $request): void
    {
        $request->group->update(['capacity' => $request->changes['capacity']]);

        // The office may have deleted its file in the meantime. The places are then there for the next one.
        if ($list = $request->office->currentImport()->first()) {
            $this->reconciler->run($list);
        }
    }

    /** @return list<array{field: string, old: mixed, new: mixed}> what was asked for, next to the value now */
    private function details(ChangeRequest $request): array
    {
        return match (true) {
            $request->kind === ChangeKind::Add => $this->adder->details($request->group, $request->changes),
            $request->kind === ChangeKind::Places => [
                ['field' => 'group', 'old' => null, 'new' => $request->group->code],
                ['field' => 'capacity', 'old' => (string) $request->group->capacity, 'new' => (string) $request->changes['capacity']],
            ],
            $request->kind === ChangeKind::Claim => [],
            $request->record && $request->changes => $this->corrector->details($request->record, $request->changes),
            default => [],
        };
    }

    /**
     * Save the request and tell the supervisor. The same change cannot be asked for twice at once.
     *
     * @param  array<string, string>|null  $changes
     */
    private function ask(ChangeKind $kind, ManifestImport $list, ?ImportRecord $record, User $by, string $reason, ?array $changes = null): ChangeRequest
    {
        return DB::transaction(function () use ($kind, $list, $record, $by, $reason, $changes) {
            $list = ManifestImport::whereKey($list->id)->lockForUpdate()->firstOrFail();
            $isRefused = $record?->status === RecordStatus::Refused && $list->is_current && $list->stage->isEditable();

            if (! $isRefused) {
                $this->assertApproved($list);
                $this->assertInTime($list, $this->groupsOf($kind, $list, $record, $changes ?? []));
            }

            if ($list->changeRequests()->aboutTheList()->whereIn('status', ChangeRequest::UNANSWERED)->where('import_record_id', $record?->id)->when(! $record, fn ($query) => $query->where('kind', $kind))->exists()) {
                throw new NotAllowedNow(__('A request about this is already waiting for an answer.'));
            }

            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $list, $record, $changes ? $this->corrector->details($record, $changes) : []);
            $this->notify->tell($this->notify->office($list->office_id, Role::Supervisor), $isRefused ? ':by asks to change a person the system refused.' : ':by asks for a change to the approved list.', ['by' => $by->username], $this->url(), $reason);

            return $list->changeRequests()->create([
                'office_id' => $list->office_id,
                'import_record_id' => $record?->id,
                'kind' => $kind,
                'changes' => $changes,
                'reason' => $reason,
                'status' => ChangeRequest::WITH_SUPERVISOR,
                'requested_by' => $by->id,
            ]);
        });
    }

    /** Things may have changed since the request was made. */
    private function assertStillPossible(ChangeRequest $request): void
    {
        if ($request->kind === ChangeKind::Claim) {
            return; // DisputeWatch closes these when there is nothing left to decide.
        }

        $request->kind === ChangeKind::Places ? $this->assertMorePlaces($request->group, (int) $request->changes['capacity']) : $this->assertApproved($request->import);
        $this->assertInTime($request->kind === ChangeKind::Places ? $request->office->currentImport : $request->import, $request->group ? [$request->group] : $this->groupsOf($request->kind, $request->import, $request->record, $request->changes ?? []));
    }

    /**
     * The flights a change touches: the one of the person and the one they move to, or every flight of the list.
     *
     * @param  array<string, ?string>  $changes
     * @return list<Group>
     */
    private function groupsOf(ChangeKind $kind, ManifestImport $list, ?ImportRecord $record, array $changes): array
    {
        if ($kind === ChangeKind::Reopen) {
            return $list->flights()->all();
        }

        return array_values(array_filter([$record?->group, isset($changes['group']) ? Group::where('office_id', $list->office_id)->firstWhere('code', $changes['group']) : null]));
    }

    /**
     * Airport, buses and rooms are prepared from an approved list, so it stands still in the last 24 hours.
     *
     * @param  list<Group>  $groups
     */
    private function assertInTime(?ManifestImport $list, array $groups): void
    {
        foreach ($list?->stage === ListStage::Approved ? $groups : [] as $group) {
            if ($group->changesAreClosed()) {
                throw new NotAllowedNow(__('Changes for flight :flight closed at :time (Makkah time), :hours hours before it arrives.', ['flight' => $group->flight_no, 'time' => $group->closingTime(), 'hours' => Group::CHANGES_CLOSE_HOURS]));
            }
        }
    }

    /** Operations decides about both offices at once, not about one request. */
    private function assertNotAClaim(ChangeRequest $request): void
    {
        if ($request->kind === ChangeKind::Claim) {
            throw new NotAllowedNow(__('Decide about this pilgrim on the page "Between offices", where both sides are shown.'));
        }
    }

    /** Taking places away could leave confirmed people without one, so a request can only add. */
    private function assertMorePlaces(Group $group, int $places): void
    {
        if ($places <= $group->capacity) {
            throw new NotAllowedNow(__('Group :group already has :count places. Ask for more than that.', ['group' => $group->code, 'count' => $group->capacity]));
        }
    }

    /** Before approval the office corrects the list itself. Only a refused person needs a request then. */
    private function assertApproved(ManifestImport $list): void
    {
        if (! $list->is_current || $list->stage !== ListStage::Approved) {
            throw new NotAllowedNow(__('Change requests are only for an approved list.'));
        }
    }

    /** Close the request with who answered, when and why. */
    private function answer(ChangeRequest $request, string $from, string $answer, User $by, string $reason): void
    {
        $this->move($request, $from, ['status' => $answer, 'answered_by' => $by->id, 'answer_reason' => $reason, 'answered_at' => now()]);
    }

    /**
     * Only if nobody else answered it in the meantime.
     *
     * @param  array<string, mixed>  $values
     */
    private function move(ChangeRequest $request, string $from, array $values): void
    {
        if (ChangeRequest::whereKey($request->id)->where('status', $from)->update($values) !== 1) {
            throw new NotAllowedNow(__('This request is not waiting for you.'));
        }

        $request->refresh();
    }

    /** Everyone in the office learns the answer, not only the person who asked. */
    private function tellOffice(ChangeRequest $request, string $title, User $by, string $reason): void
    {
        $this->notify->tell($this->notify->office($request->office_id), $title, ['by' => $by->username], $this->url(), $reason);
    }

    /**
     * The person who asked, and the one who has the list now if that is somebody else.
     *
     * @return Collection<int, User>
     */
    private function requesterAndList(ChangeRequest $request): Collection
    {
        return collect([$request->requester, $request->import->assignee])->filter()->values();
    }

    /** The person the request is about, so data entry can carry on from the answer. */
    private function recordUrl(ChangeRequest $request): string
    {
        return $request->import_record_id ? route('records.show', $request->import_record_id, absolute: false) : $this->url();
    }

    /** Where a notice about a request leads. */
    private function url(): string
    {
        return route('change-requests.index', absolute: false);
    }

    /** The list goes back to data entry and needs the whole approval again. Smaller requests no longer apply. */
    private function reopen(ChangeRequest $request, User $by): void
    {
        $request->import->forceFill(['stage' => ListStage::Returned])->save();

        foreach ($request->import->changeRequests()->aboutTheList()->whereIn('status', ChangeRequest::UNANSWERED)->get() as $other) {
            $reason = 'The whole list was reopened, so the office can make this change itself.';
            $this->answer($other, $other->status, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $other->import, $other->record);
        }
    }
}
