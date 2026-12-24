@extends('layout')
@section('title', __('Home'))
@php
    [$title, $text, $target] = match (true) {
        $waiting->isNotEmpty() => [__('Lists wait for your approval'), __('Check each list, then approve it or return it with a reason: :count.', ['count' => $waiting->count()]), route('imports.index')],
        $requests > 0 => [__('Change requests wait for you'), __('Read each one and answer it: :count.', ['count' => $requests]), route('change-requests.index')],
        $decidable > 0 => [__('Passports listed by two offices'), __('Decide which office each person travels with: :count.', ['count' => $decidable]), route('disputes.index')],
        default => [__('Nothing waits for you'), __('Nothing to do now. You get a notice when something changes.'), null],
    };
@endphp
@section('content')
    @include('parts.hero', ['place' => auth()->user()->role->label()])

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed pilgrims'), 'number' => $centers->sum(fn ($c) => $c->confirmed()), 'icon' => 'people', 'percent' => $centers->sum(fn ($c) => $c->confirmed()) * 100 / max(1, $centers->sum(fn ($c) => $c->places())), 'note' => __('of :count places', ['count' => $centers->sum(fn ($c) => $c->places())]), 'url' => route('flights.index')])
        @include('parts.tile', ['label' => __('Lists waiting for your approval'), 'number' => $waiting->count(), 'icon' => 'list', 'tone' => $waiting->isNotEmpty() ? 'warn' : '', 'url' => route('imports.index')])
        @include('parts.tile', ['label' => __('Approved lists'), 'number' => $approved, 'icon' => 'lock', 'tone' => 'good', 'percent' => $approved * 100 / max(1, $centers->count()), 'url' => route('imports.index'), 'note' => __('of :count centers', ['count' => $centers->count()])])
        @include('parts.tile', ['label' => __('Passports listed by two offices'), 'number' => $disputes, 'icon' => 'split', 'tone' => $disputes ? 'warn' : '', 'url' => route('disputes.index')])
        @include('parts.tile', ['label' => __('Change requests'), 'number' => $requests, 'icon' => 'swap', 'tone' => $requests ? 'warn' : '', 'url' => route('change-requests.index')])
    </div>

    @include('parts.arrivals-panel')

    <h2 class="gap">{{ __('Centers') }}</h2>
    <div class="centers">
        @foreach ($centers as $center)
            <section class="center">
                <header><div><h3>{{ __($center->office->name) }}</h3><span class="muted">{{ __('Center :number', ['number' => $center->office->number]) }} - <bdi>{{ $center->office->code }}</bdi></span></div>
                    @if ($center->list)<span class="tag stage {{ $center->list->stage->value }}">{{ $center->list->stage->label() }}</span>@endif</header>
                <div>@include('parts.people-split', ['summary' => $center])</div>
                <dl class="facts"><div><dt>{{ __('Settled records') }}</dt><dd>{{ $center->settledPercent() }}%</dd></div><div><dt>{{ __('Places') }}</dt><dd>{{ $center->places() }}</dd></div><div><dt>{{ __('Flights') }}</dt><dd>{{ $center->groups->count() }}</dd></div></dl>
                <div><a class="button" href="{{ route('centers.show', $center->office) }}">{{ __('Full details') }}</a> @if ($center->list)<a href="{{ route('imports.show', $center->list) }}">{{ __('Open list') }}</a>@endif</div>
            </section>
        @endforeach
    </div>

    <section><div class="head"><h2>{{ __('Approvals and finished matters') }}</h2><a href="{{ route('decisions.index') }}">{{ __('All') }}</a></div>@include('parts.feed', ['decisions' => $finished, 'withOffice' => true])</section>
@endsection
