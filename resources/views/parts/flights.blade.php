{{-- One card for each flight. A click opens its details; the link inside goes to the people. --}}
@php($mayAdd = $summary->groups->isNotEmpty() && auth()->user()->can('addPeople', $summary->groups->first()))
<div class="flight-cards">
    @foreach ($summary->groups as $group)
        @php($ready = $group->confirmed + $group->waiting)
        <details class="flight-card">
            <summary>
                <span class="line"><bdi class="name">{{ $group->flight_no }}</bdi>@if ($ready > $group->capacity)<span class="tag refused">{{ __('More people than places') }}</span>@elseif ($group->waiting)<span class="tag waiting">{{ __('Waiting') }}: {{ $group->waiting }}</span>@endif</span>
                <span class="line muted"><bdi class="short">{{ $group->arrival() }}</bdi><span>{{ $group->airportName() }}</span></span>
                <span class="meter{{ $ready > $group->capacity ? ' over' : '' }}" role="img" aria-label="{{ __(':percent% of the places are confirmed', ['percent' => intdiv($group->confirmed * 100, $group->capacity)]) }}"><i style="width: {{ min(100, $group->confirmed * 100 / $group->capacity) }}%"></i></span>
                <span class="line"><span>{{ __(':confirmed confirmed of :places places', ['confirmed' => $group->confirmed, 'places' => $group->capacity]) }}</span><span class="go"><span class="when-closed">{{ __('Show the details') }}</span><span class="when-open">{{ __('Hide the details') }}</span></span></span>
            </summary>
            <dl class="facts">
                <div><dt>{{ __('Group') }}</dt><dd><bdi class="short">{{ $group->code }}</bdi></dd></div>
                <div><dt>{{ __('Places') }}</dt><dd>{{ $group->capacity }}</dd></div>
                <div><dt>{{ __('Confirmed') }}</dt><dd>{{ $group->confirmed }}</dd></div>
                <div><dt>{{ __('Waiting') }}</dt><dd>{{ $group->waiting }}</dd></div>
                <div><dt>{{ __('Free places') }}</dt><dd>{{ max(0, $group->capacity - $group->confirmed) }}</dd></div>
            </dl>
            <p class="buttons"><a class="button" href="{{ route('flights.show', $group) }}">{{ __('Show the travellers') }}</a>@if ($mayAdd)<a class="button plain" href="{{ route('flights.people.create', $group) }}">+ {{ __('Add a pilgrim') }}</a>@endif</p>
        </details>
    @endforeach
</div>
