@extends('layout')
@section('title', __('Dashboard'))
@section('content')
    <h1>{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</h1>
    <p class="muted">{{ __('All centers, their numbers and what waits for you.') }}</p>

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed pilgrims'), 'number' => $centers->sum(fn ($c) => $c->confirmed()), 'icon' => 'people', 'note' => __('of :count places', ['count' => $centers->sum(fn ($c) => $c->places())])])
        @include('parts.tile', ['label' => __('Lists waiting for your approval'), 'number' => $waiting->count(), 'icon' => 'list', 'tone' => $waiting->isNotEmpty() ? 'warn' : '', 'url' => route('imports.index')])
        @include('parts.tile', ['label' => __('Approved lists'), 'number' => $approved, 'icon' => 'lock', 'tone' => 'good', 'note' => __('of :count centers', ['count' => $centers->count()])])
        @include('parts.tile', ['label' => __('Passports listed by two offices'), 'number' => $disputes, 'icon' => 'split', 'tone' => $disputes ? 'warn' : '', 'url' => route('disputes.index')])
        @include('parts.tile', ['label' => __('Change requests'), 'number' => $requests, 'icon' => 'swap', 'tone' => $requests ? 'warn' : '', 'url' => route('change-requests.index')])
    </div>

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

    <div class="wide-left">
        <section>
            <h2>{{ __('Confirmed pilgrims by arrival day') }}</h2>
            @php($top = max(1, $arrivals->max() ?? 1))
            <div class="columns">@foreach ($arrivals as $day => $total)<div data-tip="{{ $day }}: {{ $total }}" tabindex="0"><b>{{ $total }}</b><i style="height: {{ $total * 85 / $top }}%"></i></div>@endforeach</div>
            <div class="column-names">@foreach ($arrivals as $day => $total)<span><bdi>{{ substr($day, 5) }}</bdi></span>@endforeach</div>
            <p class="muted">{{ __('Month and day in Makkah time. Confirmed people are counted before their list is approved too.') }}</p>
        </section>
        <section><div class="head"><h2>{{ __('Approvals and finished matters') }}</h2><a href="{{ route('decisions.index') }}">{{ __('All') }}</a></div>@include('parts.feed', ['decisions' => $finished, 'withOffice' => true])</section>
    </div>
@endsection
