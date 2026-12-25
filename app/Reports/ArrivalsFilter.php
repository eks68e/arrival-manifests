<?php

namespace App\Reports;

use App\Models\Group;

/** What part of the arrivals to show: some days, an airport, a flight, or only flights with people in one state. */
class ArrivalsFilter
{
    public readonly string $state;

    /** @param array<string, ?string> $input checked by the controller. An unknown state is ignored, so an old link still opens the page. */
    public function __construct(public readonly array $input = [])
    {
        $this->state = in_array($input['state'] ?? '', ArrivalsReport::STATES, true) ? (string) $input['state'] : '';
    }

    public function get(string $name): string
    {
        return $name === 'state' ? $this->state : trim($this->input[$name] ?? '');
    }

    /** With a filter the people without a flight are left out: they have no day, airport or flight to compare. */
    public function isActive(): bool
    {
        return $this->query() !== [];
    }

    /** @param array<string, int> $counts the people on this flight by state */
    public function accepts(Group $group, array $counts): bool
    {
        [$from, $to, $airport, $search] = array_map($this->get(...), ['from', 'to', 'airport', 'q']);
        $day = $group->arrivalDate();

        return ($from === '' || $day >= $from)
            && ($to === '' || $day <= $to)
            && ($airport === '' || $group->airport === $airport)
            && ($search === '' || mb_stripos("{$group->flight_no} {$group->code}", $search) !== false)
            && ($this->state === '' || $counts[$this->state] > 0);
    }

    /**
     * The filters for an address, with some of them changed.
     *
     * @param  array<string, ?string>  $changed
     * @return array<string, string>
     */
    public function query(array $changed = []): array
    {
        $names = ['q', 'from', 'to', 'airport', 'state'];

        return array_filter($changed + array_combine($names, array_map($this->get(...), $names)), fn (?string $value) => $value !== null && $value !== '');
    }
}
