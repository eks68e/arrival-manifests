{{-- How the season is going, for one office or for all. Each number opens the people behind it. --}}
@use('App\Reports\Indicators')
@php
    $people = $indicators->people();
    $right = $indicators->rightAtOnce();
    $share = fn (int $count) => __(':percent% of the pilgrims', ['percent' => Indicators::percent($count, $people)]);
    $days = ($next = $indicators->nextFlight()) ? $next->daysLeft() : null;
@endphp
@if ($next)
    <section class="nearest">@include('parts.icon', ['name' => 'plane'])
        <div><span class="muted">{{ __('Nearest flight') }}</span><b><a href="{{ route('flights.show', $next) }}"><bdi>{{ $next->flight_no }}</bdi></a></b></div>
        <div><span class="muted">{{ __('Arrival (Makkah time)') }}</span><b><bdi>{{ $next->arrival() }}</bdi></b></div>
        <div><span class="muted">{{ __('Days left') }}</span><b>{{ $days ?: __('Today') }}</b></div>
        <div><span class="muted">{{ __('Confirmed on it') }}</span><b>{{ __(':count of :places', ['count' => $next->confirmed, 'places' => $next->capacity]) }}</b></div></section>
@endif
<div class="tiles three">
    @include('parts.tile', ['label' => __('Ready to travel'), 'number' => Indicators::percent($indicators->confirmed(), $people).'%', 'icon' => 'people', 'percent' => Indicators::percent($indicators->confirmed(), $people), 'note' => __(':confirmed confirmed of :all pilgrims', ['confirmed' => $indicators->confirmed(), 'all' => $people]), 'url' => route('reports.quality')])
    @include('parts.tile', ['label' => __('Places taken'), 'number' => Indicators::percent($indicators->confirmed(), $indicators->places()).'%', 'icon' => 'plane', 'percent' => Indicators::percent($indicators->confirmed(), $indicators->places()), 'note' => __(':confirmed of :places places', ['confirmed' => $indicators->confirmed(), 'places' => $indicators->places()]), 'url' => route('flights.index')])
    @include('parts.tile', ['label' => __('Right the first time'), 'number' => Indicators::percent($right, $people).'%', 'icon' => 'check', 'tone' => 'good', 'percent' => Indicators::percent($right, $people), 'note' => __(':count needed no correction', ['count' => $right])])
    @include('parts.tile', ['label' => __('Corrected by the system'), 'number' => $indicators->fixed(), 'icon' => 'shield', 'note' => $share($indicators->fixed()), 'url' => route('reports.quality', ['state' => 'fixed']).'#people'])
    @include('parts.tile', ['label' => __('Open problems'), 'number' => $indicators->waiting(), 'icon' => 'alert', 'tone' => $indicators->waiting() ? 'warn' : 'good', 'note' => $share($indicators->waiting()), 'url' => route('reports.quality', ['state' => 'waiting']).'#people'])
    @if ($indicators->offices() > 1)
        @php($hours = $indicators->hoursToApprove())
        @include('parts.tile', ['label' => __('Approved lists'), 'number' => __(':count of :all', ['count' => $indicators->approved(), 'all' => $indicators->offices()]), 'icon' => 'lock', 'tone' => 'good', 'percent' => Indicators::percent($indicators->approved(), $indicators->offices()),
            'note' => $hours === null ? __('No list is approved yet') : __('From upload to approval: :hours hours on average. Sent back: :returns.', ['hours' => $hours, 'returns' => $indicators->returns()]), 'url' => route('imports.index')])
    @else
        @php($refused = $people - $indicators->confirmed() - $indicators->waiting())
        @include('parts.tile', ['label' => __('Refused by the system'), 'number' => $refused, 'icon' => 'lock', 'tone' => $refused ? 'stop' : 'good', 'note' => __('Changed only through a request to the supervisor'), 'url' => route('reports.quality', ['state' => 'refused']).'#people'])
    @endif
</div>
