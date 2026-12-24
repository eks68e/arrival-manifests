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
@endphp
@section('content')
    <div class="head"><h1>{{ __('Arrivals') }}</h1>@include('reports.downloads', ['route' => 'reports.arrivals.download'])</div>
    <p class="muted">{{ __('Pilgrims by arrival day in Makkah time, office and flight. Flights and times come from groups.csv.') }}</p>

    <div class="tiles">
        @foreach ($report->totals as $state => $total)
            <div @class(['tile', 'main' => $state === 'arriving'])><span class="label"><i class="dot c-{{ $state }}"></i>{{ $labels[$state] }}</span><span class="number">{{ number_format($total) }}</span><span class="note">{{ $notes[$state] }}</span></div>
        @endforeach
    </div>

    @if ($offices->count() > 1)
        <p class="muted">{{ __('Click an office to see its details.') }}</p>
        <nav class="office-cards" aria-label="{{ __('Offices') }}">
            @foreach ($offices as $office)
                @php($isOpen = $chosen === $office)
                @php($totals = $report->totalsOf($office))
                <a class="office-card" @if ($isOpen) aria-current="true" @endif href="{{ $isOpen ? route('reports.arrivals') : route('reports.arrivals', ['office' => $office->code]).'#details' }}">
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
        <section class="scroll"><details class="all-days"><summary>{{ __('All offices together, day by day') }}</summary>@include('reports.arrivals-table')</details></section>
    @endif
@endsection
