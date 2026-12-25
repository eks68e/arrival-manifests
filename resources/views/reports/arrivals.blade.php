@extends('layout')
@use('App\Reports\Indicators')
@section('title', __('Arrivals'))
@php
    $labels = \App\Reports\ArrivalsReport::labels();
    $notes = [
        'arriving' => __('On an approved list. This is the number of arrivals.'),
        'unapproved' => __('The record is fine, but the list is not approved yet.'),
        'waiting' => __('An open question about the record. Not counted.'),
        'refused' => __('Breaks a rule. Not counted until it is corrected.'),
    ];
    $filter = $report->filter;
    $several = $offices->count() > 1;
    $own = $several && $chosen ? ['office' => $chosen->code] : [];
    $dayUrl = fn (array $changed = []) => route('reports.arrivals', $filter->query($changed) + $own);
    $day = fn (string $date, string $format) => \Illuminate\Support\Carbon::parse($date)->translatedFormat($format);
    $everybody = array_sum($details->totals);
    $taken = Indicators::percent($details->confirmed(), $details->places());
    $next = $details->nextFlight();
    $busiest = $details->busiestDay();
    $perDay = $details->days()->map(fn ($flights) => collect($labels)->map(fn ($label, $state) => $flights->sum(fn ($flight) => $flight['counts'][$state])));
    $highest = max(1, (int) $perDay->map->sum()->max());
@endphp
@section('content')
    <div class="head"><h1>{{ __('Arrivals') }}</h1>@include('reports.downloads', ['route' => 'reports.arrivals.download', 'query' => $filter->query() + $own])</div>
    <p class="muted">{{ __('Pilgrims by arrival day in Makkah time, office and flight. Flights and times come from groups.csv.') }}</p>

    <section>
        <form class="filters" method="get" action="{{ route('reports.arrivals') }}">
            <div class="wider"><label for="a-q">{{ __('Flight or group') }}</label><input id="a-q" type="search" name="q" value="{{ $filter->get('q') }}" maxlength="50"></div>
            @if ($several)<div><label for="a-office">{{ __('Office') }}</label><select id="a-office" name="office"><option value="">{{ __('All offices') }}</option>@foreach ($offices as $office)<option value="{{ $office->code }}" @selected($chosen === $office)>{{ __($office->name) }}</option>@endforeach</select></div>@endif
            <div><label for="a-from">{{ __('From day') }}</label><input id="a-from" type="date" name="from" value="{{ $filter->get('from') }}"></div>
            <div><label for="a-to">{{ __('To day') }}</label><input id="a-to" type="date" name="to" value="{{ $filter->get('to') }}"></div>
            <div><label for="a-airport">{{ __('Airport') }}</label><select id="a-airport" name="airport"><option value="">{{ __('All airports') }}</option>@foreach ($details->airports as $code => $name)<option value="{{ $code }}" @selected($filter->get('airport') === (string) $code)>{{ $name }}</option>@endforeach</select></div>
            <div><label for="a-state">{{ __('Flights with') }}</label><select id="a-state" name="state"><option value="">{{ __('Any state') }}</option>@foreach ($labels as $state => $label)<option value="{{ $state }}" @selected($filter->state === $state)>{{ $label }}</option>@endforeach</select></div>
            <button>{{ __('Search') }}</button>
        </form>
        <p class="found-count"><b>{{ __('Flights') }}: {{ $details->flights->count() }}</b> @if ($filter->isActive() || $own)<a href="{{ route('reports.arrivals') }}">{{ __('Clear the filters') }}</a>@endif</p>
        @if ($filter->isActive())<p class="muted">{{ __('All numbers on this page and in the downloads follow the filters. People without a flight are left out.') }}</p>@endif
    </section>

    <div class="tiles four">
        @foreach ($details->totals as $state => $total)
            <div @class(['tile', 'main' => $state === 'arriving'])><span class="label"><i class="dot c-{{ $state }}"></i>{{ $labels[$state] }}</span><span class="number">{{ number_format($total) }}</span><span class="note">{{ __(':percent% of the pilgrims', ['percent' => Indicators::percent($total, $everybody)]) }}. {{ $notes[$state] }}</span></div>
        @endforeach
        @include('parts.tile', ['label' => __('Nearest flight'), 'number' => $next->flight_no ?? '-', 'icon' => 'plane', 'note' => $next ? __('Days left: :days. Arrives :time.', ['days' => $next->daysLeft(), 'time' => $day($next->arrival(), 'j M H:i')]) : __('No flight is ahead')] + ($next ? ['url' => route('flights.show', $next)] : []))
        @include('parts.tile', ['label' => __('Places taken'), 'number' => $taken.'%', 'icon' => 'people', 'percent' => $taken, 'note' => __(':confirmed of :places places', ['confirmed' => $details->confirmed(), 'places' => $details->places()])])
        @include('parts.tile', ['label' => __('Busiest day'), 'number' => $busiest ? $day($busiest['date'], 'j M') : '-', 'icon' => 'chart', 'note' => __('Confirmed pilgrims: :count', ['count' => $busiest['people'] ?? 0])])
        @include('parts.tile', ['label' => __('Full flights'), 'number' => __(':count of :all', ['count' => $details->fullFlights(), 'all' => $details->flights->count()]), 'icon' => 'lock', 'note' => __('Free places on all flights: :count', ['count' => $details->flights->sum(fn ($flight) => max(0, $flight['group']->capacity - $flight['counts']['arriving'] - $flight['counts']['unapproved']))])])
    </div>

    @if ($perDay->isNotEmpty())
        <section><div class="head"><h2>{{ __('Pilgrims on each day') }}</h2><span class="muted">{{ __('Click a day to see only its flights.') }}</span></div>
            <ul class="legend">@foreach ($labels as $state => $label)<li><i class="c-{{ $state }}"></i>{{ $label }}</li>@endforeach</ul>
            <nav class="days" aria-label="{{ __('Arrival day (Makkah)') }}">
                @foreach ($perDay as $date => $counts)
                    @php($isOnly = $filter->get('from') === $date && $filter->get('to') === $date)
                    <a class="day-column" href="{{ $dayUrl($isOnly ? ['from' => null, 'to' => null] : ['from' => $date, 'to' => $date]) }}" @if ($isOnly) aria-current="true" @endif aria-label="{{ $day($date, 'j M') }}: {{ $counts->map(fn ($count, $state) => $labels[$state].' '.$count)->join(', ') }}" data-tip="{{ $counts->map(fn ($count, $state) => $labels[$state].': '.$count)->join("\n") }}">
                        <b>{{ $counts->sum() }}</b><span class="pile" aria-hidden="true">@foreach ($counts->filter() as $state => $count)<i class="c-{{ $state }}" style="height: {{ $count * 100 / $highest }}%"></i>@endforeach</span><span class="day-name">{{ $day($date, 'j M') }}</span></a>
                @endforeach
            </nav></section>
    @endif

    @if ($several)
        <p class="muted">{{ __('Click an office to see its details.') }}</p>
        <nav class="office-cards" aria-label="{{ __('Offices') }}">
            @foreach ($offices as $office)
                @php($isOpen = $chosen === $office)
                @php($totals = $report->totalsOf($office))
                <a class="office-card" @if ($isOpen) aria-current="true" @endif href="{{ $isOpen ? route('reports.arrivals', $filter->query()) : route('reports.arrivals', ['office' => $office->code] + $filter->query()).'#details' }}">
                    <span class="name">{{ __($office->name) }}</span>
                    @if ($office->currentImport)
                        <span class="muted">{{ __('Flights') }}: {{ $report->flights->filter(fn ($flight) => $flight['group']->office_id === $office->id)->count() }}</span>
                        <span class="split" aria-hidden="true">@foreach (array_filter($totals) as $state => $total)<i class="c-{{ $state }}" style="flex: {{ $total }}"></i>@endforeach</span>
                        <span class="card-counts four">@foreach ($totals as $state => $total)<span><b>{{ $total }}</b><i class="dot c-{{ $state }}"></i>{{ $labels[$state] }}</span>@endforeach</span>
                    @else
                        <span class="muted">{{ __('No file yet') }}</span>
                    @endif
                    <span class="go">{{ $isOpen ? __('Hide the details') : __('Show the details') }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @if ($chosen)
        <section id="details" class="scroll"><h2>{{ __($chosen->name) }}</h2>@include('reports.arrivals-table', ['report' => $details, 'oneOffice' => true])</section>
    @else
        <section class="scroll"><details class="all-days" @if ($filter->isActive()) open @endif><summary>{{ __('All offices together, day by day') }}</summary>@include('reports.arrivals-table')</details></section>
    @endif
    @include('reports.choose-at-once')
@endsection
