<?php

namespace App\Reports;

use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * How many pilgrims arrive for each day, office and flight, as far as this person may see.
 *
 * Every row of the current files is counted exactly once: in one of the four states below,
 * or in $leftOut. Only "arriving" is a promise; the other numbers can still change.
 */
class ArrivalsReport
{
    public const ARRIVING = 'arriving';

    public const UNAPPROVED = 'unapproved';

    public const WAITING = 'waiting';

    public const REFUSED = 'refused';

    public const STATES = [self::ARRIVING, self::UNAPPROVED, self::WAITING, self::REFUSED];

    /** @var Collection<int, array{group: Group, counts: array<string, int>}> one line for each flight of an office, by arrival */
    public readonly Collection $flights;

    /** @var array<string, int> people on no flight yet, because their group is not known */
    public readonly array $withoutFlight;

    /** @var array<int, array<string, int>> the same people by office */
    public readonly array $withoutFlightByOffice;

    /** @var array<string, string> the names of all airports by code, whatever the filter is */
    public readonly array $airports;

    /** @var array<string, int> all people, with and without a flight */
    public readonly array $totals;

    /** @var array{duplicate: int, removed: int} rows that are not one more person */
    public readonly array $leftOut;

    /** @var Collection<array-key, Collection<int, array{group: Group, counts: array<string, int>}>>|null */
    private ?Collection $byOffice = null;

    private readonly User $user;

    /** @var array{Collection<int, \stdClass>, Collection<int, Group>} */
    private readonly array $read;

    /**
     * Counts everything in one query, then puts each number at its flight. With an office or a filter, only what fits.
     *
     * @param  array{Collection<int, \stdClass>, Collection<int, Group>}|null  $read  the numbers and flights, when they are here already
     */
    public function __construct(User $user, ?Office $office = null, public readonly ArrivalsFilter $filter = new ArrivalsFilter, ?array $read = null)
    {
        $this->user = $user;
        [$counted, $groups] = $this->read = $read ?? $this->read($user, $office);

        $byGroup = $counted->groupBy(fn (object $row): int => (int) $row->group_id);
        $flights = $groups->map(fn (Group $group) => ['group' => $group, 'counts' => $this->states($byGroup->get($group->id, collect()))]);
        $this->airports = $flights->pluck('group')->unique('airport')->mapWithKeys(fn (Group $group) => [$group->airport => $group->airportName()])->sortKeys()->all();

        if ($filter->isActive()) {
            $flights = $flights->filter(fn (array $flight) => $filter->accepts($flight['group'], $flight['counts']))->values();
            $counted = $counted->whereIn('group_id', $flights->map(fn (array $flight) => $flight['group']->id));
            $byGroup = collect();
        }
        $this->flights = $flights;
        $this->withoutFlight = $this->states($byGroup->get(0, collect()));
        $this->withoutFlightByOffice = $byGroup->get(0, collect())->groupBy(fn (object $row): int => (int) $row->office_id)->map(fn (Collection $rows) => $this->states($rows))->all();
        $this->totals = $this->states($counted);
        $this->leftOut = [
            'duplicate' => (int) $counted->where('status', RecordStatus::Duplicate->value)->sum('total'),
            'removed' => (int) $counted->where('status', RecordStatus::Removed->value)->sum('total'),
        ];
    }

    /** The same report for one office, from the numbers that are here already. */
    public function only(Office $office): self
    {
        [$counted, $groups] = $this->read;

        return new self($this->user, $office, $this->filter, [$counted->where('office_id', $office->id)->values(), $groups->where('office_id', $office->id)->values()]);
    }

    /** @return array{Collection<int, \stdClass>, Collection<int, Group>} */
    private function read(User $user, ?Office $office): array
    {
        return [
            ImportRecord::visibleTo($user)->toBase()
                ->join('manifest_imports', 'manifest_imports.id', '=', 'import_records.manifest_import_id')
                ->where('manifest_imports.is_current', true)
                ->when($office, fn ($query) => $query->where('import_records.office_id', $office?->id))
                ->selectRaw('import_records.office_id, group_id, status, stage, count(*) as total')->groupBy('import_records.office_id', 'group_id', 'status', 'stage')->get(),
            Group::visibleTo($user)->when($office, fn ($query) => $query->where('office_id', $office?->id))->with('office')->orderBy('arrives_at_makkah')->orderBy('code')->get()->toBase(),
        ];
    }

    /**
     * The flights of each Makkah day, so 02:30 belongs to the day it is in Makkah and not to the day before.
     *
     * @return Collection<string, Collection<int, array{group: Group, counts: array<string, int>}>>
     */
    public function days(): Collection
    {
        return $this->flights->groupBy(fn (array $flight) => $flight['group']->arrivalDate());
    }

    /** The next flight that has not arrived yet. */
    public function nextFlight(): ?Group
    {
        return $this->flights->map(fn (array $flight) => $flight['group'])->first(fn (Group $group) => $group->isAhead());
    }

    public function places(): int
    {
        return $this->flights->sum(fn (array $flight) => $flight['group']->capacity);
    }

    /** Confirmed people on these flights, on approved lists or not. */
    public function confirmed(): int
    {
        return $this->flights->sum(self::confirmedOn(...));
    }

    /** Flights without a free place. */
    public function fullFlights(): int
    {
        return $this->flights->filter(fn (array $flight) => self::confirmedOn($flight) >= $flight['group']->capacity)->count();
    }

    /** @return array{date: string, people: int}|null the day with the most confirmed people, the earliest of equal days */
    public function busiestDay(): ?array
    {
        $days = $this->days()->map(fn (Collection $flights) => $flights->sum(self::confirmedOn(...)));
        $most = (int) $days->max();

        return $most ? ['date' => (string) $days->search($most), 'people' => $most] : null;
    }

    /** @param array{group: Group, counts: array<string, int>} $flight */
    private static function confirmedOn(array $flight): int
    {
        return $flight['counts'][self::ARRIVING] + $flight['counts'][self::UNAPPROVED];
    }

    /** @return Collection<int, array{group: Group, counts: array<string, int>}> */
    public function flightsOf(Office $office): Collection
    {
        // Sorted out once. Going through all flights again for each office takes seconds with 300 offices.
        $this->byOffice ??= $this->flights->groupBy(fn (array $flight) => $flight['group']->office_id);

        return $this->byOffice->get($office->id, collect());
    }

    /** @return array<string, int> the people of one office by state, with and without a flight */
    public function totalsOf(Office $office): array
    {
        $flights = $this->flightsOf($office);

        return collect(self::STATES)->mapWithKeys(fn (string $state) => [
            $state => $flights->sum(fn (array $flight) => $flight['counts'][$state]) + ($this->withoutFlightByOffice[$office->id][$state] ?? 0),
        ])->all();
    }

    /** @return array<string, string> the name of each state */
    public static function labels(): array
    {
        return [
            self::ARRIVING => __('Confirmed and approved'),
            self::UNAPPROVED => __('Waiting for approval'),
            self::WAITING => __('Waiting for a person'),
            self::REFUSED => __('Refused'),
        ];
    }

    /**
     * The same numbers as a plain table, for the downloads.
     *
     * @return array{header: list<string>, rows: list<list<string|int>>}
     */
    public function table(): array
    {
        $rows = $this->flights->map(fn (array $flight) => [
            $flight['group']->arrivalDate(), substr($flight['group']->arrival(), 11), $flight['group']->office->code, __($flight['group']->office->name),
            $flight['group']->flight_no, $flight['group']->airport, $flight['group']->code, $flight['group']->capacity, ...array_values($flight['counts']),
        ])->values()->all();
        if (! $this->filter->isActive()) {
            $rows[] = [__('No flight yet: the group is not known'), '', '', '', '', '', '', '', ...array_values($this->withoutFlight)];
        }
        $rows[] = [__('Total'), '', '', '', '', '', '', $this->places(), ...array_values($this->totals)];

        return [
            'header' => [__('Arrival day (Makkah)'), __('Time'), __('Office code'), __('Office'), __('Flight'), __('Airport'), __('Group'), __('Places'), ...array_values(self::labels())],
            'rows' => $rows,
        ];
    }

    /**
     * A person counts as arriving only on an approved list.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return array<string, int>
     */
    private function states(Collection $rows): array
    {
        $counts = array_fill_keys(self::STATES, 0);

        foreach ($rows as $row) {
            $status = RecordStatus::from($row->status);
            $state = match (true) {
                $status->isConfirmed() => $row->stage === ListStage::Approved->value ? self::ARRIVING : self::UNAPPROVED,
                $status === RecordStatus::Waiting => self::WAITING,
                $status === RecordStatus::Refused => self::REFUSED,
                default => null, // repeated and removed rows are in $leftOut
            };

            if ($state) {
                $counts[$state] += (int) $row->total;
            }
        }

        return $counts;
    }
}
