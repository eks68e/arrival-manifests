<?php

namespace App\Reports;

use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\Decision;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\RecordChange;
use App\Models\StatusChange;
use Illuminate\Support\Collection;

/** How well the season is going, for one office or for all of them together. */
class Indicators
{
    /** @param Collection<int, OfficeSummary> $centers */
    public function __construct(private readonly Collection $centers) {}

    /** Everybody who should travel: repeated rows and people taken off the list are left out. */
    public function people(): int
    {
        return $this->confirmed() + $this->waiting() + $this->centers->sum(fn (OfficeSummary $center) => $center->counts['refused']);
    }

    public function confirmed(): int
    {
        return $this->centers->sum(fn (OfficeSummary $center) => $center->confirmed());
    }

    public function waiting(): int
    {
        return $this->centers->sum(fn (OfficeSummary $center) => $center->waiting());
    }

    public function places(): int
    {
        return $this->centers->sum(fn (OfficeSummary $center) => $center->places());
    }

    public function fixed(): int
    {
        return $this->centers->sum(fn (OfficeSummary $center) => $center->counts['fixed']);
    }

    /** People whose row was right as it was sent: no correction by the system or by a person. */
    public function rightAtOnce(): int
    {
        return ImportRecord::whereIn('manifest_import_id', $this->listIds())->where('status', RecordStatus::Accepted)->where('is_added', false)
            ->whereDoesntHave('changes', fn ($change) => $change->where('kind', RecordChange::MANUAL))->count();
    }

    /** People with at least one value corrected by a person. */
    public function correctedByPeople(): int
    {
        return ImportRecord::whereIn('manifest_import_id', $this->listIds())->whereHas('changes', fn ($change) => $change->where('kind', RecordChange::MANUAL))->count();
    }

    /** @return array{all: int, settled: int} people with a problem when the file arrived, and how many of them have none any more */
    public function problemsOnArrival(): array
    {
        $open = [RecordStatus::Waiting, RecordStatus::Refused];
        $had = ImportRecord::whereIn('manifest_import_id', $this->listIds())->where('is_added', false)
            ->whereIn('id', StatusChange::whereNull('from_status')->whereIn('to_status', $open)->select('import_record_id'));

        return ['all' => (clone $had)->count(), 'settled' => $had->whereNotIn('status', $open)->count()];
    }

    public function approved(): int
    {
        return $this->centers->filter(fn (OfficeSummary $center) => $center->list?->stage === ListStage::Approved)->count();
    }

    public function offices(): int
    {
        return $this->centers->count();
    }

    /** @return Collection<int, Group> every flight, the earliest first */
    public function flights(): Collection
    {
        return $this->centers->flatMap(fn (OfficeSummary $center) => $center->groups)->sortBy('arrives_at_makkah')->values();
    }

    /** The next flight that has not arrived yet, in Makkah time. */
    public function nextFlight(): ?Group
    {
        return $this->flights()->first(fn (Group $group) => $group->isAhead());
    }

    /** The average time from the upload to the last approval, in hours. Null while no list is approved. */
    public function hoursToApprove(): ?float
    {
        $lists = $this->centers->map(fn (OfficeSummary $center) => $center->list)->filter(fn ($list) => $list?->stage === ListStage::Approved)->keyBy('id');
        $approvals = Decision::whereIn('manifest_import_id', $lists->keys())->where('action', DecisionAction::ListApproved)->oldest('id')->get()->keyBy('manifest_import_id');

        return $approvals->isEmpty() ? null : round((float) $approvals->avg(fn (Decision $decision) => $lists[$decision->manifest_import_id]->created_at->diffInMinutes($decision->created_at)) / 60, 1);
    }

    /** How often the current lists were sent back. */
    public function returns(): int
    {
        return Decision::whereIn('manifest_import_id', $this->listIds())->whereIn('action', [DecisionAction::ListReturnedBySupervisor, DecisionAction::ListReturnedByOperations])->count();
    }

    /** From 0 to 100. Rounding never shows 100 while somebody is missing, or 0 while somebody is there. */
    public static function percent(int $part, int $whole): int
    {
        return match (true) {
            $whole === 0 || $part === 0 => 0,
            $part >= $whole => 100,
            default => max(1, min(99, (int) round($part * 100 / $whole))),
        };
    }

    /** @return Collection<int, int<1, max>> */
    private function listIds(): Collection
    {
        return $this->centers->map(fn (OfficeSummary $center) => $center->list?->id)->filter()->values();
    }
}
