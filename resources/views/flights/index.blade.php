@extends('layout')
@section('title', __('Flights'))
@php
    $groups = $centers->flatMap->groups;
    $next = $groups->sortBy('arrives_at_makkah')->first(fn ($g) => $g->arrivalDate() >= now('Asia/Riyadh')->toDateString());
@endphp
@section('content')
    <h1>{{ __('Flights') }}</h1>
    <p class="muted">{{ __('Open a flight to see who travels on it.') }}</p>
    <div class="tiles">
        @include('parts.tile', ['label' => __('Flights'), 'number' => $groups->count(), 'icon' => 'plane', 'note' => $next ? __('Next arrival: :date', ['date' => $next->arrivalDate()]) : null])
        @include('parts.tile', ['label' => __('Confirmed travellers'), 'number' => $groups->sum('confirmed'), 'icon' => 'people', 'note' => __('of :count places', ['count' => $groups->sum('capacity')])])
        @include('parts.tile', ['label' => __('Travellers waiting for review'), 'number' => $groups->sum('waiting'), 'icon' => 'alert', 'tone' => $groups->sum('waiting') ? 'warn' : 'good'])
    </div>
    @foreach ($centers as $summary)
        <section class="scroll">
            <div class="head"><h2>{{ __('Center :number', ['number' => $summary->office->number]) }} - {{ __($summary->office->name) }}</h2>
                <span class="muted">{{ __(':confirmed confirmed of :places places', ['confirmed' => $summary->groups->sum('confirmed'), 'places' => $summary->places()]) }}</span></div>
            @include('parts.flights')
            @if ($summary->withoutFlight())
                <p class="notice waiting">{{ __('People without a flight, because their group is not known: :count.', ['count' => $summary->withoutFlight()]) }}
                    <a href="{{ route('imports.show', [$summary->list, 'issue' => \App\Enums\IssueCode::UnknownGroup->value]) }}#records">{{ __('Show them') }}</a></p>
            @endif
        </section>
    @endforeach
@endsection
