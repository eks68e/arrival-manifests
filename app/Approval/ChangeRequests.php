<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changes to an approved list take three people:
 * data entry asks, the office supervisor passes it on, and operations agrees.
 */
class ChangeRequests
{
    public function __construct(
        private readonly RecordCorrector $corrector,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /** @param array<string, ?string> $input */
    public function askToCorrect(ImportRecord $record, array $input, User $by, string $reason): ChangeRequest
    {
        return $this->ask(ChangeKind::Correct, $record->import, $record, $by, $reason, $this->corrector->changes($record, $input));
    }

    public function askToRemove(ImportRecord $record, User $by, string $reason): ChangeRequest
    {
        if (! $record->status->isConfirmed()) {
            throw new NotAllowedNow(__('This person is not a confirmed pilgrim, so there is nothing to take off.'));
        }

        return $this->ask(ChangeKind::Remove, $record->import, $record, $by, $reason);
    }

    public function askToReopen(ManifestImport $list, User $by, string $reason): ChangeRequest
    {
        return $this->ask(ChangeKind::Reopen, $list, null, $by, $reason);
    }

    /** The supervisor supports the request and sends it to operations. */
    public function forward(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->move($request, ChangeRequest::WITH_SUPERVISOR, ['status' => ChangeRequest::OPEN, 'forwarded_by' => $by->id, 'forward_reason' => $reason, 'forwarded_at' => now()]);
            $this->assertApproved($request->import);
            $this->log->record(DecisionAction::ChangeForwarded, $by, $reason, $request->import, $request->record);
            $this->notify->tell($this->notify->everyone(Role::Reviewer), ':by (:office) asks for a change to an approved list.', ['by' => $by->username, 'office' => $request->office->name], $this->url(), $reason);
            $this->notify->tell(collect([$request->requester]), ':by passed your change request to operations.', ['by' => $by->username], $this->url(), $reason);
        });
    }

    /** The supervisor does not support it. Operations never sees it. */
    public function declineAsSupervisor(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::WITH_SUPERVISOR, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $request->import, $request->record);
            $this->notify->tell(collect([$request->requester]), ':by declined your change request.', ['by' => $by->username], $this->url(), $reason);
        });
    }

    public function agree(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::OPEN, ChangeRequest::AGREED, $by, $reason);
            $this->assertApproved($request->import);
            $record = $request->record;
            $details = $record && $request->changes ? $this->corrector->details($record, $request->changes) : [];
            $decision = $this->log->record(DecisionAction::ChangeAgreed, $by, $reason, $request->import, $record, $details);

            match ($request->kind) {
                ChangeKind::Correct => $this->corrector->applyCorrection($record, $this->corrector->changes($record, $request->changes), $decision),
                ChangeKind::Remove => $this->corrector->applyRemoval($record, $request->reason),
                ChangeKind::Reopen => $this->reopen($request, $by),
            };

            $this->tellOffice($request, $request->kind === ChangeKind::Reopen
                ? ':by agreed to reopen the list. Data entry can correct it now.'
                : ':by agreed to the change, and it was made.', $by, $reason);
        });
    }

    public function decline(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::OPEN, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $request->import, $request->record);
            $this->tellOffice($request, ':by declined the change request.', $by, $reason);
        });
    }

    private function ask(ChangeKind $kind, ManifestImport $list, ?ImportRecord $record, User $by, string $reason, ?array $changes = null): ChangeRequest
    {
        return DB::transaction(function () use ($kind, $list, $record, $by, $reason, $changes) {
            $this->assertApproved($list);

            if ($list->changeRequests()->whereIn('status', ChangeRequest::UNANSWERED)->where('import_record_id', $record?->id)->exists()) {
                throw new NotAllowedNow(__('A request about this is already waiting for an answer.'));
            }

            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $list, $record, $changes ? $this->corrector->details($record, $changes) : []);
            $this->notify->tell($this->notify->office($list->office_id, Role::Supervisor), ':by asks for a change to the approved list.', ['by' => $by->username], $this->url(), $reason);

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

    private function assertApproved(ManifestImport $list): void
    {
        if (! $list->is_current || $list->stage !== ListStage::Approved) {
            throw new NotAllowedNow(__('Change requests are only for an approved list.'));
        }
    }

    private function answer(ChangeRequest $request, string $from, string $answer, User $by, string $reason): void
    {
        $this->move($request, $from, ['status' => $answer, 'answered_by' => $by->id, 'answer_reason' => $reason, 'answered_at' => now()]);
    }

    /** Only if nobody else answered it in the meantime. */
    private function move(ChangeRequest $request, string $from, array $values): void
    {
        if (ChangeRequest::whereKey($request->id)->where('status', $from)->update($values) !== 1) {
            throw new NotAllowedNow(__('This request is not waiting for you.'));
        }

        $request->refresh();
    }

    private function tellOffice(ChangeRequest $request, string $title, User $by, string $reason): void
    {
        $this->notify->tell($this->notify->office($request->office_id), $title, ['by' => $by->username], $this->url(), $reason);
    }

    private function url(): string
    {
        return route('change-requests.index', absolute: false);
    }

    /** The list goes back to data entry and needs the whole approval again. Smaller requests no longer apply. */
    private function reopen(ChangeRequest $request, User $by): void
    {
        $request->import->update(['stage' => ListStage::Returned]);

        foreach ($request->import->changeRequests()->whereIn('status', ChangeRequest::UNANSWERED)->get() as $other) {
            $reason = 'The whole list was reopened, so the office can make this change itself.';
            $this->answer($other, $other->status, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $other->import, $other->record);
        }
    }
}
