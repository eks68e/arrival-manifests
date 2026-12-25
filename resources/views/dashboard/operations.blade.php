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
        @include('parts.tile', ['label' => __('Lists waiting for your approval'), 'number' => $waiting->count(), 'icon' => 'list', 'tone' => $waiting->isNotEmpty() ? 'warn' : '', 'url' => route('imports.index')])
        @include('parts.tile', ['label' => __('Passports listed by two offices'), 'number' => $disputes, 'icon' => 'split', 'tone' => $disputes ? 'warn' : '', 'url' => route('disputes.index')])
        @include('parts.tile', ['label' => __('Change requests'), 'number' => $requests, 'icon' => 'swap', 'tone' => $requests ? 'warn' : '', 'url' => route('change-requests.index')])
    </div>

    <h2 class="gap">{{ __('Performance') }}</h2>
    @include('parts.indicators')
    <div class="wide-left even">
        @include('parts.places-by-flight')
        <section class="scroll"><h2>{{ __('The offices side by side') }}</h2><table>
            <thead><tr><th scope="col">{{ __('Office') }}</th><th scope="col" class="n">{{ __('Ready') }}</th><th scope="col" class="n">{{ __('Waiting') }}</th><th scope="col" class="n">{{ __('Refused') }}</th></tr></thead>
            @foreach ($centers as $center)
                @php($all = $center->confirmed() + $center->waiting() + $center->counts['refused'])
                <tr><td><a href="{{ route('reports.quality', ['office' => $center->office->code]) }}">{{ __($center->office->name) }}</a></td><td class="n">{{ $all ? \App\Reports\Indicators::percent($center->confirmed(), $all).'%' : '-' }}</td><td class="n">{{ $center->waiting() }}</td><td class="n">{{ $center->counts['refused'] }}</td></tr>
            @endforeach
        </table></section>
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
