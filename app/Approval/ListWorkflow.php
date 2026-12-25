<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Moves a list one step at a time:
 *
 * forward: data entry -> supervisor -> operations -> approved and locked
 * back:    operations -> supervisor -> data entry
 *
 * It checks when a step is possible. Who may take it is checked by ManifestImportPolicy.
 */
class ListWorkflow
{
    public function __construct(private readonly DecisionLog $log, private readonly Notifier $notify) {}

    /** Data entry gives the list to the supervisor. */
    public function submit(ManifestImport $list, User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($list, $by, $reason) {
            $this->move($list, [ListStage::WithOffice, ListStage::Returned], ListStage::SupervisorReview);
            $this->officeProblemsAreSettled($list);
            $list->update(['assigned_to' => null]);
            $this->log->record(DecisionAction::ListSubmitted, $by, $reason, $list);
            $this->tell($list, [Role::Supervisor], ':by gave you the list for review.', $by, $reason);
        });
    }

    /** The supervisor sends the list on, once the office has settled all of its own problems. */
    public function send(ManifestImport $list, User $by, ?string $reason = null): void
    {
        DB::transaction(function () use ($list, $by, $reason) {
            $this->move($list, [ListStage::SupervisorReview], ListStage::OperationsReview);
            $this->officeProblemsAreSettled($list);

            if ($waiting = $list->changeRequests()->aboutTheList()->whereIn('status', ChangeRequest::UNANSWERED)->count()) {
                throw new NotAllowedNow(__('Answer the change requests of this list first: :count.', ['count' => $waiting]));
            }

            $this->log->record(DecisionAction::ListSent, $by, $reason, $list);
            $this->notify->tell($this->notify->everyone(Role::Reviewer), ':by sent the list of :office for approval.', ['by' => $by->username, 'office' => $list->office->name], $this->url($list), $reason);
            $this->tell($list, [Role::DataEntry], ':by sent your list to operations.', $by);
        });
    }

    /** The supervisor gives the list to one data entry person, also after operations returned it. */
    public function returnToDataEntry(ManifestImport $list, User $by, string $reason, ?User $assignee = null): void
    {
        DB::transaction(function () use ($list, $by, $reason, $assignee) {
            $this->move($list, [ListStage::SupervisorReview, ListStage::ReturnedToSupervisor], ListStage::Returned);
            $list->update(['assigned_to' => $assignee?->id]);
            $this->log->record(DecisionAction::ListReturnedBySupervisor, $by, $reason, $list, details: $assignee ? [['field' => 'assigned_to', 'old' => null, 'new' => $assignee->username]] : []);
            $this->notify->tell($assignee ? collect([$assignee]) : $this->notify->office($list->office_id, Role::DataEntry), ':by returned the list to you for correction.', ['by' => $by->username], $this->url($list), $reason);
        });
    }

    /** Operations never skips the supervisor, but both people learn the reason at once. */
    public function returnToOffice(ManifestImport $list, User $by, string $reason): void
    {
        DB::transaction(function () use ($list, $by, $reason) {
            $this->move($list, [ListStage::OperationsReview], ListStage::ReturnedToSupervisor);
            $this->log->record(DecisionAction::ListReturnedByOperations, $by, $reason, $list);
            $this->tell($list, [Role::Supervisor], ':by returned the list. Pass it to data entry for correction.', $by, $reason);
            $this->tell($list, [Role::DataEntry], ':by returned the list to your supervisor.', $by, $reason);
        });
    }

    /** Operations approves, and the list is locked. One open problem of any kind stops it. */
    public function approve(ManifestImport $list, User $by, string $reason): void
    {
        DB::transaction(function () use ($list, $by, $reason) {
            $this->move($list, [ListStage::OperationsReview], ListStage::Approved);

            if ($open = $list->openProblems()->count()) {
                throw new NotAllowedNow(__('This list still has open problems: :count. It cannot be approved until they are settled.', ['count' => $open]));
            }

            $this->log->record(DecisionAction::ListApproved, $by, $reason, $list);
            Log::info('A list was approved.', ['import' => $list->id]);
            $this->tell($list, [Role::Supervisor, Role::DataEntry], ':by approved the list. It is now locked.', $by, $reason);
        });
    }

    /** Stop a change to a list that is with somebody else, approved or replaced. */
    public function assertEditable(ManifestImport $list): void
    {
        if (! $list->is_current || ! $list->stage->isEditable()) {
            throw new NotAllowedNow(__('This list cannot be changed now. Its stage is: :stage.', ['stage' => $list->is_current ? $list->stage->label() : $list->endedAs()]));
        }
    }

    /** People still waiting for something the office itself can settle. A passport listed by two offices is for operations. */
    public function officeProblems(ManifestImport $list): int
    {
        return $list->openProblems()->whereHas('issues', fn ($query) => $query->where('code', '!=', IssueCode::TwoOffices))->count();
    }

    /** Stop the list while the office still has something to settle. */
    private function officeProblemsAreSettled(ManifestImport $list): void
    {
        if ($open = $this->officeProblems($list)) {
            throw new NotAllowedNow(__('People with a problem the office must settle first: :count. Correct each one or take it off the list with a reason.', ['count' => $open]));
        }
    }

    /** @param list<ListStage> $from */
    private function move(ManifestImport $list, array $from, ListStage $to): void
    {
        // Changing the stage only if it is still the expected one stops two people deciding at the same moment.
        $moved = ManifestImport::whereKey($list->id)->where('is_current', true)->whereIn('stage', $from)->update(['stage' => $to]);

        if ($moved !== 1) {
            throw new NotAllowedNow(__('This step is not possible now. The stage of the list is: :stage.', ['stage' => $list->refresh()->stage->label()]));
        }

        $list->refresh();
    }

    /** @param list<Role> $roles */
    private function tell(ManifestImport $list, array $roles, string $title, User $by, ?string $reason = null): void
    {
        $this->notify->tell($this->notify->office($list->office_id, ...$roles), $title, ['by' => $by->username], $this->url($list), $reason);
    }

    /** Where a notice about the list leads. */
    private function url(ManifestImport $list): string
    {
        return route('imports.show', $list, absolute: false);
    }
}
