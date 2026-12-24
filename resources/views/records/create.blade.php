@extends('layout')
@section('title', __('Add a pilgrim'))
@section('content')
    <p><a href="{{ route('flights.show', $group) }}">{{ __('Flight') }} <bdi>{{ $group->flight_no }}</bdi></a></p>
    <h1>{{ __('Add a pilgrim') }}</h1>
    <p class="muted">{{ __('Flight') }} <bdi>{{ $group->flight_no }}</bdi> - {{ __('Group') }} <bdi>{{ $group->code }}</bdi> - {{ __('Arrival (Makkah time)') }} <bdi>{{ $group->arrival() }}</bdi></p>
    <section>
        @if (! $list)
            <p>{{ __('Upload the list of your office first.') }}</p><a class="button" href="{{ route('imports.index') }}">{{ __('Office lists') }}</a>
        @elseif (! $approved && ! $list->stage->isEditable())
            <p>{{ __('This list cannot be changed now. Its stage is: :stage.', ['stage' => $list->stage->label()]) }}</p>
        @elseif ($closed)
            <p class="notice bad">{{ __('Changes for this flight are closed since :time (Makkah time), :hours hours before it arrives.', ['time' => $group->closingTime(), 'hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}</p>
        @elseif (! $hasPlace)
            <p>{{ __('Flight :flight is full. Ask for more places first.', ['flight' => $group->flight_no]) }}</p><a class="button" href="{{ route('flights.show', $group) }}#places">{{ __('Ask for more places') }}</a>
        @else
            <p class="muted">{{ $approved ? __('This list is approved and locked. Your supervisor passes the request to operations, and nothing changes until operations agrees.') : __('The values are checked by the same rules as a file. The person is added at once.') }}</p>
            <form class="stack" method="post" action="{{ route('flights.people.store', $group) }}">
                @csrf
                @include('parts.record-fields', ['current' => [], 'new' => true])
                <div><label for="add-reason">{{ __('Reason') }}</label><textarea id="add-reason" name="reason" rows="2" maxlength="500" required placeholder="{{ __('For example: registered after the file was sent') }}">{{ old('reason') }}</textarea></div>
                <button>{{ $approved ? __('Ask the supervisor') : __('Add a pilgrim') }}</button>
            </form>
        @endif
    </section>
@endsection
