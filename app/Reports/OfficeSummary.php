<?php

namespace App\Reports;

use App\Enums\RecordStatus;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use App\Models\RecordIssue;
use Illuminate\Database\Eloquent\Collection as Offices;
use Illuminate\Support\Collection;

/** The numbers of one office's current list. Used by the dashboards and the page of a center. */
class OfficeSummary
{
    public readonly ?ManifestImport $list;

    /**
     * @param  array<string, int>  $counts  records by state
     * @param  Collection<int, Group>  $groups  with the extra values "confirmed" and "waiting"
     */
    private function __construct(public readonly Office $office, public readonly array $counts, public readonly Collection $groups)
    {
        $this->list = $office->currentImport;
    }

    public static function of(Office $office): self
    {
        return self::forOffices(collect([$office]))->sole();
    }

    /**
     * Counts all offices together. The number of queries stays the same, however many offices there are.
     *
     * @param  Collection<int, Office>  $offices
     * @return Collection<int, self>
     */
    public static function forOffices(Collection $offices): Collection
    {
        (new Offices($offices))->load(['currentImport.assignee', 'groups' => fn ($query) => $query->orderBy('arrives_at_makkah')]);
        $lists = $offices->map(fn (Office $office) => $office->currentImport?->id)->filter()->values();

        $states = self::statesOf($lists);
        $confirmed = Pilgrim::where('is_active', true)->whereIn('office_id', $offices->pluck('id'))->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');
        $waiting = ImportRecord::whereIn('manifest_import_id', $lists)->where('status', RecordStatus::Waiting)->whereNotNull('group_id')
            ->toBase()->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');

        return $offices->map(function (Office $office) use ($states, $confirmed, $waiting) {
            foreach ($office->groups as $group) {
                $group->confirmed = (int) ($confirmed[$group->id] ?? 0);
                $group->waiting = (int) ($waiting[$group->id] ?? 0);
            }

            return new self($office, $states[$office->currentImport->id ?? 0] ?? array_fill_keys(array_column(RecordStatus::cases(), 'value'), 0), $office->groups->toBase());
        })->values()->toBase();
    }

    /**
     * The records of these lists by state, also the states with no record.
     *
     * @param  Collection<int, int<1, max>>  $lists
     * @return array<int, array<string, int>> by list
     */
    public static function statesOf(Collection $lists): array
    {
        $states = [];
        foreach (ImportRecord::whereIn('manifest_import_id', $lists)->toBase()->selectRaw('manifest_import_id, status, count(*) as total')->groupBy('manifest_import_id', 'status')->get() as $row) {
            $states[(int) $row->manifest_import_id] ??= array_fill_keys(array_column(RecordStatus::cases(), 'value'), 0);
            $states[(int) $row->manifest_import_id][$row->status] = (int) $row->total;
        }

        return $states;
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
            ->whereIn('import_record_id', $list->records()->whereIn('status', RecordStatus::OPEN)->select('id'))
            ->selectRaw('code, count(*) as total')->groupBy('code')->orderByDesc('total')->get();
    }
}
