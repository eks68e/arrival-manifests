<?php

namespace App\Reports;

use App\Audit\RecordAudit;
use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** The people behind the data quality numbers, narrowed by office, flight, state, problem and search. */
class QualityPeople
{
    /** Waiting and refused together: everybody who still needs something. */
    public const NEEDS_WORK = 'open';

    public readonly string $state;

    /** An IssueCode, or for corrected people the name of the corrected value. Empty for all. */
    public readonly string $problem;

    public readonly string $flight;

    public readonly string $search;

    /**
     * An unknown state or problem is ignored, so an old link still opens the page.
     *
     * @param  Collection<int, Office>  $offices  the offices this person may see
     * @param  array<string, ?string>  $input
     */
    public function __construct(private readonly Collection $offices, public readonly ?Office $office, array $input)
    {
        $this->state = array_key_exists($input['state'] ?? '', self::states()) ? (string) $input['state'] : self::NEEDS_WORK;
        $this->problem = array_key_exists($input['problem'] ?? '', $this->names()) ? (string) $input['problem'] : '';
        $this->flight = $input['flight'] ?? '';
        $this->search = trim($input['q'] ?? '');
    }

    /** @return array<string, string> */
    public static function states(): array
    {
        return [
            self::NEEDS_WORK => __('Need something'),
            RecordStatus::Waiting->value => RecordStatus::Waiting->label(),
            RecordStatus::Refused->value => RecordStatus::Refused->label(),
            RecordStatus::Fixed->value => RecordStatus::Fixed->label(),
        ];
    }

    /** @return array<string, string> what can be chosen as a problem or a correction, by its code */
    public function names(): array
    {
        return $this->state === RecordStatus::Fixed->value
            ? array_map(fn (string $label) => __('Corrected: :value', ['value' => $label]), RecordAudit::fields())
            : collect(IssueCode::cases())->mapWithKeys(fn (IssueCode $code) => [$code->value => $code->label()])->all();
    }

    /** @return LengthAwarePaginator<int, ImportRecord> */
    public function page(): LengthAwarePaginator
    {
        return $this->query()->with(['issues', 'changes', 'group', 'import.office'])->orderBy('office_id')->orderBy('position')->paginate(15)->withQueryString()->fragment('people');
    }

    /** @return array<string, int> how many people each state would show */
    public function byState(): array
    {
        $counted = $this->query('state')->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $of = fn (RecordStatus $status) => (int) ($counted[$status->value] ?? 0);

        return [
            self::NEEDS_WORK => $of(RecordStatus::Waiting) + $of(RecordStatus::Refused),
            RecordStatus::Waiting->value => $of(RecordStatus::Waiting),
            RecordStatus::Refused->value => $of(RecordStatus::Refused),
            RecordStatus::Fixed->value => $of(RecordStatus::Fixed),
        ];
    }

    /** @return Collection<array-key, mixed> people by office number */
    public function byOffice(): Collection
    {
        return $this->query('office')->toBase()->selectRaw('office_id, count(*) as total')->groupBy('office_id')->pluck('total', 'office_id');
    }

    /** @return Collection<array-key, mixed> people by flight, the earliest first */
    public function byFlight(): Collection
    {
        return $this->query('flight')->toBase()->join('groups', 'groups.id', '=', 'import_records.group_id')
            ->selectRaw('flight_no, count(*) as total')->groupBy('flight_no')->orderByRaw('min(arrives_at_makkah)')->pluck('total', 'flight_no');
    }

    /** @return Collection<array-key, mixed> people by problem or corrected value, the most common first */
    public function byProblem(): Collection
    {
        return $this->count($this->query('problem'), $this->state === RecordStatus::Fixed->value);
    }

    /** @return Collection<array-key, mixed> all open problems of the chosen office, or of all offices, whatever the other filters are */
    public function allProblems(): Collection
    {
        return $this->count($this->ofLists($this->office ? collect([$this->office]) : $this->offices)->whereIn('status', [RecordStatus::Waiting, RecordStatus::Refused]), false);
    }

    /**
     * The address of the page with these filters and some of them changed.
     *
     * @param  array<string, ?string>  $changed
     */
    public function url(array $changed = []): string
    {
        $filters = $changed + [
            'office' => $this->offices->count() > 1 ? $this->office?->code : null,
            'state' => $this->state === self::NEEDS_WORK ? null : $this->state,
            'problem' => $this->problem, 'flight' => $this->flight, 'q' => $this->search,
        ];

        return route('reports.quality', array_filter($filters, fn (?string $value) => $value !== null && $value !== '')).'#people';
    }

    /** True when something other than the first view is shown. */
    public function isNarrowed(): bool
    {
        return $this->state !== self::NEEDS_WORK || $this->problem !== '' || $this->flight !== '' || $this->search !== '' || ($this->office && $this->offices->count() > 1);
    }

    /**
     * The chosen people. One filter can be left out, to count what its other choices would show.
     *
     * @return Builder<ImportRecord>
     */
    private function query(?string $without = null): Builder
    {
        $isFixed = $this->state === RecordStatus::Fixed->value;
        $states = match (true) {
            $without === 'state' => [RecordStatus::Waiting, RecordStatus::Refused, RecordStatus::Fixed],
            $this->state === self::NEEDS_WORK => [RecordStatus::Waiting, RecordStatus::Refused],
            default => [RecordStatus::from($this->state)],
        };

        return $this->ofLists($this->office && $without !== 'office' ? collect([$this->office]) : $this->offices)
            ->whereIn('status', $states)
            // The problems of another state are different ones, so choosing a state drops the problem.
            ->when($this->problem !== '' && ! in_array($without, ['problem', 'state'], true), fn (Builder $query) => $isFixed
                ? $query->whereHas('changes', fn (Builder $change) => $change->where('kind', RecordChange::CORRECTION)->where('field', $this->problem))
                : $query->whereHas('issues', fn (Builder $issue) => $issue->where('code', $this->problem)))
            ->when($this->flight !== '' && $without !== 'flight', fn (Builder $query) => $query->whereRelation('group', 'flight_no', $this->flight))
            ->when($this->search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', "%{$this->search}%")
                ->orWhereLike('name_ar', "%{$this->search}%")->orWhereLike('passport_no', "%{$this->search}%")->orWhereLike('source_ref', "%{$this->search}%")));
    }

    /**
     * Everybody on the current lists of these offices.
     *
     * @param  Collection<int, Office>  $offices
     * @return Builder<ImportRecord>
     */
    private function ofLists(Collection $offices): Builder
    {
        return ImportRecord::query()->whereIn('manifest_import_id', $offices->map(fn (Office $office) => $office->currentImport?->id)->filter()->values());
    }

    /**
     * People by problem, or by corrected value. Somebody with two problems is counted under both.
     *
     * @param  Builder<ImportRecord>  $people
     * @return Collection<array-key, mixed>
     */
    private function count(Builder $people, bool $corrections): Collection
    {
        [$rows, $column] = $corrections ? [RecordChange::where('kind', RecordChange::CORRECTION), 'field'] : [RecordIssue::query(), 'code'];

        return $rows->toBase()->whereIn('import_record_id', $people->select('import_records.id'))
            ->selectRaw("{$column} as name, count(distinct import_record_id) as total")->groupBy($column)->orderByDesc('total')->orderBy($column)->pluck('total', 'name');
    }
}
