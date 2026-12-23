<table>
    <tr><th>{{ __('Flight') }}</th><th>{{ __('Group') }}</th><th>{{ __('Arrival (Makkah time)') }}</th><th class="n">{{ __('Confirmed') }}</th><th class="n">{{ __('Places') }}</th><th>{{ __('Filled') }}</th><th class="n">{{ __('Waiting') }}</th></tr>
    @foreach ($summary->groups as $group)
        @php($ready = $group->confirmed + $group->waiting)
        <tr><td><a href="{{ route('flights.show', $group) }}"><bdi class="short">{{ $group->flight_no }}</bdi></a></td><td><bdi class="short">{{ $group->code }}</bdi></td><td><bdi class="short">{{ $group->arrival() }}</bdi><br><small class="muted short">{{ $group->airportName() }}</small></td><td class="n">{{ $group->confirmed }}</td><td class="n">{{ $group->capacity }}</td>
            <td><div @class(['meter', 'over' => $ready > $group->capacity]) role="img" aria-label="{{ __(':percent% of the places are confirmed', ['percent' => intdiv($group->confirmed * 100, $group->capacity)]) }}"><i style="width: {{ min(100, $group->confirmed * 100 / $group->capacity) }}%"></i></div>
                @if ($ready > $group->capacity)<small>{{ __('More people than places') }}</small>@endif</td>
            <td class="n">{{ $group->waiting }}</td></tr>
    @endforeach
</table>
