@extends('layout')
@section('title', __('Arrivals'))
@php
    $labels = \App\Reports\ArrivalsReport::labels();
    $notes = [
        'arriving' => __('On an approved list. This is the number of arrivals.'),
        'unapproved' => __('The record is fine, but the list is not approved yet.'),
        'waiting' => __('An open question about the record. Not counted.'),
        'refused' => __('Breaks a rule. Not counted until it is corrected.'),
    ];
    $day = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->translatedFormat('j F Y');
@endphp
@section('content')
    <div class="head"><h1>{{ __('Arrivals') }}</h1>@include('reports.downloads', ['route' => 'reports.arrivals.download'])</div>
    <p class="muted">{{ __('Pilgrims by arrival day in Makkah time, office and flight. Flights and times come from groups.csv.') }}</p>

    <div class="tiles">
        @foreach ($report->totals as $state => $total)
            <div @class(['tile', 'main' => $state === 'arriving'])><span class="label"><i class="dot c-{{ $state }}"></i>{{ $labels[$state] }}</span><span class="number">{{ number_format($total) }}</span><span class="note">{{ $notes[$state] }}</span></div>
        @endforeach
    </div>

    <section class="scroll">
        <table class="report">
            <thead><tr><th>{{ __('Arrival (Makkah time)') }}</th><th>{{ __('Office') }}</th><th>{{ __('Flight') }}</th><th>{{ __('Group') }}</th><th class="n">{{ __('Places') }}</th>@foreach ($labels as $state => $label)<th class="n"><i class="dot c-{{ $state }}"></i>{{ $label }}</th>@endforeach</tr></thead>
            @foreach ($report->days() as $date => $flights)
                <tbody>
                    <tr class="day"><th colspan="9" scope="rowgroup"><time datetime="{{ $date }}">{{ $day($date) }}</time></th></tr>
                    @foreach ($flights as $flight)
                        @php($group = $flight['group'])
                        <tr><td><bdi>{{ substr($group->arrival(), 11) }}</bdi></td><td>{{ __($group->office->name) }}</td>
                            <td class="short"><a href="{{ route('flights.show', $group) }}"><bdi>{{ $group->flight_no }}</bdi></a> <small class="muted">{{ $group->airportName() }}</small></td><td><bdi class="short">{{ $group->code }}</bdi></td><td class="n">{{ $group->capacity }}</td>
                            @foreach ($flight['counts'] as $state => $count)<td @class(['n', 'muted' => ! $count, 'strong' => $state === 'arriving'])>{{ $count }}</td>@endforeach</tr>
                    @endforeach
                    <tr class="sum"><td colspan="4">{{ __('Total of the day') }}</td><td class="n">{{ $flights->sum(fn ($f) => $f['group']->capacity) }}</td>@foreach ($labels as $state => $label)<td class="n">{{ $flights->sum(fn ($f) => $f['counts'][$state]) }}</td>@endforeach</tr>
                </tbody>
            @endforeach
            <tbody>
                @if (array_sum($report->withoutFlight))
                    <tr><td colspan="4">{{ __('No flight yet: the group is not known') }}</td><td class="n">-</td>@foreach ($report->withoutFlight as $count)<td @class(['n', 'muted' => ! $count])>{{ $count }}</td>@endforeach</tr>
                @endif
                <tr class="sum all"><td colspan="4">{{ __('Total') }}</td><td class="n">{{ $report->flights->sum(fn ($f) => $f['group']->capacity) }}</td>@foreach ($report->totals as $total)<td class="n">{{ $total }}</td>@endforeach</tr>
            </tbody>
        </table>
        <p class="muted">{{ __('Left out of every number: repeated rows (:duplicate) and people taken off the list (:removed).', $report->leftOut) }}</p>
    </section>
@endsection
