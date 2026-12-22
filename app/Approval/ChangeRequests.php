<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Changes to an approved list need two people: the office supervisor asks, operations agrees. */
class ChangeRequests
{
    public function __construct(private readonly RecordCorrector $corrector, private readonly DecisionLog $log) {}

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

    public function agree(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::AGREED, $by, $reason);
            $this->assertApproved($request->import);
            $record = $request->record;
            $details = $record && $request->changes ? $this->corrector->details($record, $request->changes) : [];

            // The change carries the office's reason. Operations' own reason is on the decision.
            $decision = $this->log->record(DecisionAction::ChangeAgreed, $by, $reason, $request->import, $record, $details);

            match ($request->kind) {
                ChangeKind::Correct => $this->corrector->applyCorrection($record, $this->corrector->changes($record, $request->changes), $decision),
                ChangeKind::Remove => $this->corrector->applyRemoval($record, $request->reason),
                ChangeKind::Reopen => $this->reopen($request, $by),
            };
        });
    }

    public function decline(ChangeRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, ChangeRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $request->import, $request->record);
        });
    }

    private function ask(ChangeKind $kind, ManifestImport $list, ?ImportRecord $record, User $by, string $reason, ?array $changes = null): ChangeRequest
    {
        return DB::transaction(function () use ($kind, $list, $record, $by, $reason, $changes) {
            $this->assertApproved($list);

            if ($list->changeRequests()->where('status', ChangeRequest::OPEN)->where('import_record_id', $record?->id)->exists()) {
                throw new NotAllowedNow(__('A request about this is already waiting for operations.'));
            }

            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $list, $record, $changes ? $this->corrector->details($record, $changes) : []);

            return $list->changeRequests()->create([
                'office_id' => $list->office_id,
                'import_record_id' => $record?->id,
                'kind' => $kind,
                'changes' => $changes,
                'reason' => $reason,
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

    private function answer(ChangeRequest $request, string $answer, User $by, string $reason): void
    {
        $answered = ChangeRequest::whereKey($request->id)->where('status', ChangeRequest::OPEN)
            ->update(['status' => $answer, 'answered_by' => $by->id, 'answer_reason' => $reason, 'answered_at' => now()]);

        if ($answered !== 1) {
            throw new NotAllowedNow(__('This request was already answered.'));
        }
    }

    /** The list goes back to the office and needs the whole approval again. Smaller requests no longer apply. */
    private function reopen(ChangeRequest $request, User $by): void
    {
        $request->import->update(['stage' => ListStage::Returned]);

        foreach ($request->import->changeRequests()->where('status', ChangeRequest::OPEN)->get() as $other) {
            $this->decline($other, $by, 'The whole list was reopened, so the office can make this change itself.');
        }
    }
}
