@extends('layout')
@section('title', $group->flight_no)
@php
    $countries = \App\Importing\Countries::names();
    $sexNames = ['M' => __('Male'), 'F' => __('Female')];
    $free = $group->capacity - $confirmed;
@endphp
@section('content')
    <p><a href="{{ route('flights.index') }}">{{ __('Flights') }}</a></p>
    <div class="head"><h1>{{ __('Flight') }} <bdi>{{ $group->flight_no }}</bdi></h1>
        @can('addPeople', $group)<a class="button" href="{{ route('flights.people.create', $group) }}">{{ __('Add a pilgrim') }}</a>@endcan</div>
    <p class="muted">{{ __('Center :number', ['number' => $group->office->number]) }} - {{ __($group->office->name) }}</p>

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed travellers'), 'number' => $confirmed, 'icon' => 'people', 'note' => __('of :count places', ['count' => $group->capacity])])
        @include('parts.tile', ['label' => __('Travellers waiting for review'), 'number' => $waiting, 'icon' => 'alert', 'tone' => $waiting ? 'warn' : 'good'])
        @include('parts.tile', ['label' => __('Free places'), 'number' => max(0, $free), 'icon' => 'check', 'note' => $waiting > $free ? __('Not enough places for everyone waiting') : null])
    </div>

    <div class="two">
        <section><h2>{{ __('Flight details') }}</h2>
            <table>
                <tr><th scope="row">{{ __('Group') }}</th><td><bdi>{{ $group->code }}</bdi></td></tr>
                <tr><th scope="row">{{ __('Arrival (Makkah time)') }}</th><td><bdi>{{ $group->arrival() }}</bdi></td></tr>
                <tr><th scope="row">{{ __('Airport') }}</th><td>{{ $group->airportName() }}</td></tr>
                <tr><th scope="row">{{ __('Approval') }}</th><td>{{ $list?->stage->label() ?? __('No file yet') }}</td></tr>
                <tr><th scope="row">{{ __('Changes after approval until') }}</th><td><bdi>{{ $group->changesCloseAt()->format('Y-m-d H:i') }}</bdi></td></tr>
            </table>
        </section>
        <section><h2>{{ __('Travellers') }}</h2>
            <table>
                @foreach ($sexes as $sex => $total)<tr><th scope="row">{{ $sexNames[$sex] ?? $sex }}</th><td class="n">{{ $total }}</td></tr>@endforeach
                @foreach ($nationalities as $code => $total)<tr><th scope="row">{{ __('Nationality') }}: {{ $countries[$code] ?? $code }}</th><td class="n">{{ $total }}</td></tr>@endforeach
            </table>
            <p class="muted">{{ __('Confirmed and waiting people together. A person with a missing value is not counted in that line.') }}</p>
        </section>
    </div>

    @if ($heldBack || $asked || auth()->user()->can('requestPlaces', $group))
        <section id="places"><h2>{{ __('Places on this flight') }}</h2>
            @if ($heldBack)<p><span class="tag waiting">{{ __('Waiting') }}</span> {{ __('People waiting only because the group is too full: :count.', ['count' => $heldBack]) }}</p>@endif
            @if ($asked)
                <p>{{ __('A request for :count places has been sent.', ['count' => $asked->changes['capacity']]) }} <span class="tag waiting">{{ $asked->statusLabel() }}</span> <a href="{{ route('change-requests.index') }}">{{ __('Change requests') }}</a></p>
            @elsecan('requestPlaces', $group)
                @if ($closed)<p class="notice bad">{{ __('Changes for this flight are closed since :time (Makkah time), :hours hours before it arrives.', ['time' => $group->closingTime(), 'hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}</p>@else
                <p>{{ __('The number of places belongs to operations. To get more:') }}</p>
                @include('parts.way', ['steps' => [__('Data entry asks for more places, with the reason'), __('The supervisor passes it to operations or declines'), __('Operations agrees, and the waiting people are confirmed')]])
                <form class="stack action" method="post" action="{{ route('flights.request-places', $group) }}">
                    @csrf
                    <div><label for="capacity">{{ __('Places needed (now :count)', ['count' => $group->capacity]) }}</label><input id="capacity" name="capacity" type="number" required min="{{ $group->capacity + 1 }}" max="{{ \App\Importing\GroupList::MOST_PLACES }}" value="{{ old('capacity', max($group->capacity + 1, $confirmed + $heldBack)) }}"></div>
                    <div><label for="places-reason">{{ __('Reason') }}</label><textarea id="places-reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
                    <button>{{ __('Ask for more places') }}</button>
                </form>
                @endif
            @endif
        </section>
    @endif

    <section class="scroll" id="travellers">
        <h2>{{ __('Travellers on this flight') }}</h2>
        <form class="row" method="get" action="#travellers">
            <div><label for="q">{{ __('Name or passport') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <div><label for="state">{{ __('State') }}</label><select id="state" name="state"><option value="">{{ __('All') }}</option>@foreach (['confirmed' => __('Confirmed'), 'waiting' => __('Waiting')] as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <button>{{ __('Show') }}</button><a href="{{ route('flights.show', $group) }}#travellers">{{ __('Clear') }}</a>
        </form>
        <p class="muted">{{ __('Found: :count', ['count' => $travellers->total()]) }}</p>
        <table>
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Passport') }}</th><th scope="col">{{ __('Sex') }}</th><th scope="col">{{ __('Birth date') }}</th><th scope="col">{{ __('Nationality') }}</th><th scope="col">{{ __('Mobile') }}</th><th scope="col">{{ __('State') }}</th></tr></thead>
            @forelse ($travellers as $person)
                <tr>
                    <td><a href="{{ route('records.show', $person) }}"><bdi>{{ $person->name ?? \App\Support\SourceRef::label($person->source_ref) }}</bdi></a>@if ($person->name_ar)<br><bdi class="muted">{{ $person->name_ar }}</bdi>@endif</td>
                    <td><bdi class="short">{{ $person->passport_no ?? '-' }}</bdi></td>
                    <td>{{ $sexNames[$person->sex ?? ''] ?? '-' }}</td>
                    <td><bdi class="short">{{ $person->birth_date ?? '-' }}</bdi></td>
                    <td>{{ $countries[$person->nationality ?? ''] ?? $person->nationality ?? '-' }}</td>
                    <td><bdi class="short">{{ $person->mobile ?? '-' }}</bdi></td>
                    <td><span @class(['tag', 'accepted' => $person->status->isConfirmed(), 'waiting' => ! $person->status->isConfirmed()])>{{ $person->status->isConfirmed() ? __('Confirmed') : __('Waiting') }}</span>
                        @if (! $person->status->isConfirmed())<br><small>{{ $person->issues->map(fn ($i) => $i->code->label())->unique()->join(__('; ')) }}</small>@elseif ($group->passportWarning($person->passport_expires))<br><small>{{ __('Passport expires soon after arrival') }}: <bdi>{{ $person->passport_expires }}</bdi></small>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7">{{ __('Nobody on this flight matches.') }}</td></tr>
            @endforelse
        </table>
        {{ $travellers->fragment('travellers')->links('pagination') }}
    </section>
@endsection
