{{-- How full each flight is: confirmed pilgrims of its places. --}}
<section><h2>{{ __('Places taken on each flight') }}</h2>
    <div class="seats">
        @forelse ($indicators->flights() as $flight)
            <a href="{{ route('flights.show', $flight) }}"><bdi>{{ $flight->flight_no }}</bdi><span @class(['meter', 'over' => $flight->confirmed > $flight->capacity]) aria-hidden="true"><i style="width: {{ min(100, $flight->confirmed * 100 / max(1, $flight->capacity)) }}%"></i></span><span class="count-of">{{ __(':count of :places', ['count' => $flight->confirmed, 'places' => $flight->capacity]) }}</span></a>
        @empty
            <p class="muted">{{ __('No flights yet') }}</p>
        @endforelse
    </div></section>
