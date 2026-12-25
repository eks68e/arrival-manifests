{{-- The flights by day, with a total for each day and one for all. Needs $report. With $oneOffice the office is already in the title, so its column is left out. --}}
@php
    $labels = \App\Reports\ArrivalsReport::labels();
    $oneOffice ??= false;
    $before = $oneOffice ? 3 : 4; // columns before the places
    $day = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->translatedFormat('j F Y');
@endphp
<table @class(['report', 'narrow' => $oneOffice])>
    <thead><tr><th scope="col">{{ __('Arrival (Makkah time)') }}</th>@if (! $oneOffice)<th scope="col">{{ __('Office') }}</th>@endif<th scope="col">{{ __('Flight') }}</th><th scope="col">{{ __('Group') }}</th><th scope="col" class="n">{{ __('Places') }}</th>@foreach ($labels as $state => $label)<th scope="col" class="n"><i class="dot c-{{ $state }}"></i>{{ $label }}</th>@endforeach</tr></thead>
    @foreach ($report->days() as $date => $flights)
        <tbody>
            <tr class="day"><th colspan="{{ $before + 5 }}" scope="rowgroup"><time datetime="{{ $date }}">{{ $day($date) }}</time></th></tr>
            @foreach ($flights as $flight)
                @php($group = $flight['group'])
                <tr><td><bdi>{{ substr($group->arrival(), 11) }}</bdi></td>@if (! $oneOffice)<td>{{ __($group->office->name) }}</td>@endif
                    <td class="short"><a href="{{ route('flights.show', $group) }}"><bdi>{{ $group->flight_no }}</bdi></a> <small class="muted">{{ $group->airportName() }}</small></td><td><bdi class="short">{{ $group->code }}</bdi></td><td class="n">{{ $group->capacity }}</td>
                    @foreach ($flight['counts'] as $state => $count)<td @class(['n', 'muted' => ! $count, 'strong' => $state === 'arriving'])>{{ $count }}</td>@endforeach</tr>
            @endforeach
            @if ($flights->count() > 1 || ! $oneOffice)<tr class="sum"><td colspan="{{ $before }}">{{ __('Total of the day') }}</td><td class="n">{{ $flights->sum(fn ($f) => $f['group']->capacity) }}</td>@foreach ($labels as $state => $label)<td class="n">{{ $flights->sum(fn ($f) => $f['counts'][$state]) }}</td>@endforeach</tr>@endif
        </tbody>
    @endforeach
    <tbody>
        @if (array_sum($report->withoutFlight))
            <tr><td colspan="{{ $before }}">{{ __('No flight yet: the group is not known') }}</td><td class="n">-</td>@foreach ($report->withoutFlight as $count)<td @class(['n', 'muted' => ! $count])>{{ $count }}</td>@endforeach</tr>
        @endif
        <tr class="sum all"><td colspan="{{ $before }}">{{ __('Total') }}</td><td class="n">{{ $report->flights->sum(fn ($f) => $f['group']->capacity) }}</td>@foreach ($report->totals as $total)<td class="n">{{ $total }}</td>@endforeach</tr>
    </tbody>
</table>
<p class="muted">{{ __('Left out of every number: repeated rows (:duplicate) and people taken off the list (:removed).', $report->leftOut) }}</p>
