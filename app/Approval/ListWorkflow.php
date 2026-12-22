<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves a list from upload to approval:
 *
 * with office -> supervisor -> operations -> approved, and back to the office from either review.
 *
 * It checks when a step is possible. Who may take it is checked by ManifestImportPolicy.
 */
class ListWorkflow
{
    public function __construct(private readonly DecisionLog $log) {}

    /** Data entry gives the list to the supervisor. */
    public function submit(ManifestImport $list, User $by, ?string $reason = null): void
    {
        $this->move($list, [ListStage::WithOffice, ListStage::Returned], ListStage::SupervisorReview, DecisionAction::ListSubmitted, $by, $reason, $this->officeProblemsAreSettled(...));
    }

    public function send(ManifestImport $list, User $by, ?string $reason = null): void
    {
        $this->move($list, [ListStage::SupervisorReview], ListStage::OperationsReview, DecisionAction::ListSent, $by, $reason, $this->officeProblemsAreSettled(...));
    }

    public function returnToDataEntry(ManifestImport $list, User $by, string $reason): void
    {
        $this->move($list, [ListStage::SupervisorReview], ListStage::Returned, DecisionAction::ListReturnedBySupervisor, $by, $reason);
    }

    public function returnToOffice(ManifestImport $list, User $by, string $reason): void
    {
        $this->move($list, [ListStage::OperationsReview], ListStage::Returned, DecisionAction::ListReturnedByOperations, $by, $reason);
    }

    public function approve(ManifestImport $list, User $by, string $reason): void
    {
        $this->move($list, [ListStage::OperationsReview], ListStage::Approved, DecisionAction::ListApproved, $by, $reason, function (ManifestImport $list) {
            if ($open = $list->openProblems()->count()) {
                throw new NotAllowedNow(__('This list still has open problems: :count. It cannot be approved until they are settled.', ['count' => $open]));
            }
        });
    }

    public function assertEditable(ManifestImport $list): void
    {
        if (! $list->is_current || ! $list->stage->isEditable()) {
            throw new NotAllowedNow(__('This list cannot be changed now. Its stage is: :stage.', ['stage' => $list->is_current ? $list->stage->label() : __('Replaced')]));
        }
    }

    /** People still waiting for something the office itself can settle. A passport listed by two offices is for operations. */
    public function officeProblems(ManifestImport $list): int
    {
        return $list->openProblems()->whereHas('issues', fn ($query) => $query->where('code', '!=', IssueCode::TwoOffices))->count();
    }

    private function officeProblemsAreSettled(ManifestImport $list): void
    {
        if ($open = $this->officeProblems($list)) {
            throw new NotAllowedNow(__('People with a problem the office must settle first: :count. Correct each one or take it off the list with a reason.', ['count' => $open]));
        }
    }

    /** @param list<ListStage> $from */
    private function move(ManifestImport $list, array $from, ListStage $to, DecisionAction $action, User $by, ?string $reason, ?callable $check = null): void
    {
        DB::transaction(function () use ($list, $from, $to, $action, $by, $reason, $check) {
            // Changing the stage only if it is still the expected one stops two people deciding at the same moment.
            $moved = ManifestImport::whereKey($list->id)->where('is_current', true)->whereIn('stage', $from)->update(['stage' => $to]);

            if ($moved !== 1) {
                throw new NotAllowedNow(__('This step is not possible now. The stage of the list is: :stage.', ['stage' => $list->refresh()->stage->label()]));
            }

            $list->refresh();
            $check && $check($list);
            $this->log->record($action, $by, $reason, $list);
        });
    }
}
