@extends('layout')
@section('title', $group->flight_no)
@php
    $countries = ['IDN' => __('Indonesia'), 'PAK' => __('Pakistan'), 'TUR' => __('Türkiye')];
    $sexNames = ['M' => __('Male'), 'F' => __('Female')];
    $free = $group->capacity - $confirmed;
@endphp
@section('content')
    <p><a href="{{ route('flights.index') }}">{{ __('Flights') }}</a></p>
    <h1>{{ __('Flight') }} <bdi>{{ $group->flight_no }}</bdi></h1>
    <p class="muted">{{ __('Center :number', ['number' => $group->office->number]) }} - {{ __($group->office->name) }}</p>

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed travellers'), 'number' => $confirmed, 'icon' => 'people', 'note' => __('of :count places', ['count' => $group->capacity])])
        @include('parts.tile', ['label' => __('Travellers waiting for review'), 'number' => $waiting, 'icon' => 'alert', 'tone' => $waiting ? 'warn' : 'good'])
        @include('parts.tile', ['label' => __('Free places'), 'number' => max(0, $free), 'icon' => 'check', 'note' => $waiting > $free ? __('Not enough places for everyone waiting') : null])
    </div>

    <div class="two">
        <section><h2>{{ __('Flight details') }}</h2>
            <table>
                <tr><th>{{ __('Group') }}</th><td><bdi>{{ $group->code }}</bdi></td></tr>
                <tr><th>{{ __('Arrival (Makkah time)') }}</th><td><bdi>{{ $group->arrival() }}</bdi></td></tr>
                <tr><th>{{ __('Airport') }}</th><td>{{ $group->airportName() }}</td></tr>
                <tr><th>{{ __('Approval') }}</th><td>{{ $list?->stage->label() ?? __('No file yet') }}</td></tr>
            </table>
        </section>
        <section><h2>{{ __('Travellers') }}</h2>
            <table>
                @foreach ($sexes as $sex => $total)<tr><th>{{ $sexNames[$sex] ?? $sex }}</th><td class="n">{{ $total }}</td></tr>@endforeach
                @foreach ($nationalities as $code => $total)<tr><th>{{ __('Nationality') }}: {{ $countries[$code] ?? $code }}</th><td class="n">{{ $total }}</td></tr>@endforeach
            </table>
            <p class="muted">{{ __('Confirmed and waiting people together. A person with a missing value is not counted in that line.') }}</p>
        </section>
    </div>

    <section class="scroll" id="travellers">
        <h2>{{ __('Travellers on this flight') }}</h2>
        <form class="row" method="get" action="#travellers">
            <div><label for="q">{{ __('Name or passport') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <div><label for="state">{{ __('State') }}</label><select id="state" name="state"><option value="">{{ __('All') }}</option>@foreach (['confirmed' => __('Confirmed'), 'waiting' => __('Waiting')] as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <button>{{ __('Show') }}</button><a href="{{ route('flights.show', $group) }}#travellers">{{ __('Clear') }}</a>
        </form>
        <p class="muted">{{ __('Found: :count', ['count' => $travellers->total()]) }}</p>
        <table>
            <tr><th>{{ __('Name') }}</th><th>{{ __('Passport') }}</th><th>{{ __('Sex') }}</th><th>{{ __('Birth date') }}</th><th>{{ __('Nationality') }}</th><th>{{ __('Mobile') }}</th><th>{{ __('State') }}</th></tr>
            @forelse ($travellers as $person)
                <tr>
                    <td><a href="{{ route('records.show', $person) }}"><bdi>{{ $person->name ?? \App\Support\SourceRef::label($person->source_ref) }}</bdi></a>@if ($person->name_ar)<br><bdi class="muted">{{ $person->name_ar }}</bdi>@endif</td>
                    <td><bdi class="short">{{ $person->passport_no ?? '-' }}</bdi></td>
                    <td>{{ $sexNames[$person->sex ?? ''] ?? '-' }}</td>
                    <td><bdi class="short">{{ $person->birth_date ?? '-' }}</bdi></td>
                    <td>{{ $countries[$person->nationality ?? ''] ?? $person->nationality ?? '-' }}</td>
                    <td><bdi class="short">{{ $person->mobile ?? '-' }}</bdi></td>
                    <td><span @class(['tag', 'accepted' => $person->status->isConfirmed(), 'waiting' => ! $person->status->isConfirmed()])>{{ $person->status->isConfirmed() ? __('Confirmed') : __('Waiting') }}</span>
                        @if (! $person->status->isConfirmed())<br><small>{{ $person->issues->map(fn ($i) => $i->code->label())->unique()->join(__('; ')) }}</small>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7">{{ __('Nobody on this flight matches.') }}</td></tr>
            @endforelse
        </table>
        {{ $travellers->fragment('travellers')->links('pagination') }}
    </section>
@endsection
