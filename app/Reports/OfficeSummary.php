<?php

namespace App\Reports;

use App\Enums\RecordStatus;
use App\Models\Group;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use App\Models\RecordIssue;
use Illuminate\Support\Collection;

/** The numbers of one office's current list. Used by the dashboards and the page of a center. */
class OfficeSummary
{
    public readonly ?ManifestImport $list;

    /** @var array<string, int> records by state */
    public readonly array $counts;

    /** @var Collection<int, Group> with the extra values "confirmed" and "waiting" */
    public readonly Collection $groups;

    public function __construct(public readonly Office $office)
    {
        $this->list = $office->currentImport()->with('assignee')->first();
        $counted = $this->list ? $this->list->records()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') : collect();
        $this->counts = collect(RecordStatus::cases())->mapWithKeys(fn ($status) => [$status->value => (int) ($counted[$status->value] ?? 0)])->all();
        $this->groups = $this->groups();
    }

    /** All rows of the file, including repeated and refused ones. */
    public function records(): int
    {
        return array_sum($this->counts);
    }

    /** Accepted and fixed: these people travel. */
    public function confirmed(): int
    {
        return $this->counts['accepted'] + $this->counts['fixed'];
    }

    /** People a person still has to decide about. */
    public function waiting(): int
    {
        return $this->counts['waiting'];
    }

    /** People waiting because their group is not known. They are on no flight yet. */
    public function withoutFlight(): int
    {
        return $this->waiting() - $this->groups->sum('waiting');
    }

    /** All places in the groups of this office. */
    public function places(): int
    {
        return $this->groups->sum('capacity');
    }

    /** How much of the file needs nothing more, from 0 to 100. Rounded down, so 100 means finished. */
    public function settledPercent(): int
    {
        return $this->records() ? intdiv(($this->records() - $this->waiting()) * 100, $this->records()) : 0;
    }

    /**
     * The people in the file by state, without repeated rows.
     *
     * @return array<string, int>
     */
    public function people(): array
    {
        return array_filter([
            'confirmed' => $this->confirmed(),
            'waiting' => $this->waiting(),
            'refused' => $this->counts['refused'],
            'removed' => $this->counts['removed'],
        ]);
    }

    /**
     * Open problems by kind, the most common first.
     *
     * @return Collection<int, RecordIssue>
     */
    public function problems(): Collection
    {
        return $this->list ? self::problemsOf($this->list) : collect();
    }

    /**
     * Repeated and removed rows are left out: they need nothing more.
     *
     * @return Collection<int, RecordIssue>
     */
    public static function problemsOf(ManifestImport $list): Collection
    {
        return RecordIssue::query()
            ->whereIn('import_record_id', $list->records()->whereIn('status', [RecordStatus::Waiting, RecordStatus::Refused])->select('id'))
            ->selectRaw('code, count(*) as total')->groupBy('code')->orderByDesc('total')->get();
    }

    /**
     * Each group with its confirmed and waiting people, counted in two queries for all groups together.
     *
     * @return Collection<int, Group>
     */
    private function groups(): Collection
    {
        $confirmed = Pilgrim::where('is_active', true)->where('office_id', $this->office->id)->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');
        $waiting = $this->list ? $this->list->openProblems()->toBase()->whereNotNull('group_id')->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id') : collect();

        return $this->office->groups()->orderBy('arrives_at_makkah')->get()->each(function ($group) use ($confirmed, $waiting) {
            $group->confirmed = (int) ($confirmed[$group->id] ?? 0);
            $group->waiting = (int) ($waiting[$group->id] ?? 0);
        });
    }
}
