@extends('layout')
@section('title', __('Groups'))
@section('content')
    <h1>{{ __('Groups') }}</h1>
    <p class="muted">{{ __('This list is the truth for capacity, flight and arrival. Groups can be added here, not changed.') }}</p>
    <div class="two">
        <section>
            <h2>{{ __('Add groups from a file') }}</h2>
            <p class="muted">{{ __('A CSV file with the same columns as groups.csv:') }} <bdi dir="ltr">{{ implode(', ', \App\Importing\GroupList::COLUMNS) }}</bdi></p>
            <form class="stack" method="post" action="{{ route('groups.store') }}" enctype="multipart/form-data">
                @csrf
                <div><label for="file">{{ __('File') }}</label><input id="file" type="file" name="file" accept=".csv,.txt" required></div>
                <button>{{ __('Add the groups') }}</button>
            </form>
        </section>
        <section>
            <h2>{{ __('Add one group') }}</h2>
            <form class="stack" method="post" action="{{ route('groups.store') }}">
                @csrf
                <div class="fields">
                    <div><label for="office_code">{{ __('Office') }}</label><select id="office_code" name="office_code" required>@foreach ($offices as $office)<option value="{{ $office->code }}" @selected(old('office_code') === $office->code)>{{ __($office->name) }}</option>@endforeach</select></div>
                    <div><label for="group_code">{{ __('Group code') }}</label><input id="group_code" name="group_code" dir="ltr" value="{{ old('group_code') }}" placeholder="MHO-G1" maxlength="20" required></div>
                    <div><label for="capacity">{{ __('Capacity') }}</label><input id="capacity" name="capacity" type="number" min="1" max="1000" value="{{ old('capacity') }}" required></div>
                    <div><label for="flight_no">{{ __('Flight') }}</label><input id="flight_no" name="flight_no" dir="ltr" value="{{ old('flight_no') }}" placeholder="MH156" maxlength="10" required></div>
                    <div><label for="arrival_makkah_time">{{ __('Arrival (Makkah time)') }}</label><input id="arrival_makkah_time" name="arrival_makkah_time" type="datetime-local" value="{{ old('arrival_makkah_time') }}" required></div>
                    <div><label for="airport">{{ __('Airport') }}</label><select id="airport" name="airport"><option value="JED">{{ __('Jeddah (JED)') }}</option><option value="MED" @selected(old('airport') === 'MED')>{{ __('Madinah (MED)') }}</option></select></div>
                </div>
                <button>{{ __('Add the group') }}</button>
            </form>
        </section>
    </div>
    @foreach ($offices as $office)
        <section class="scroll"><h2>{{ __($office->name) }}</h2>
            @if ($office->groups->isEmpty())<p><span class="tag waiting">{{ __('No groups yet') }}</span> {{ __('This office cannot upload its file before it has groups.') }}</p>@else
            <table><thead><tr><th scope="col">{{ __('Group') }}</th><th scope="col" class="n">{{ __('Capacity') }}</th><th scope="col">{{ __('Flight') }}</th><th scope="col">{{ __('Arrival (Makkah time)') }}</th><th scope="col">{{ __('Airport') }}</th></tr></thead>
                @foreach ($office->groups as $group)<tr><td><bdi>{{ $group->code }}</bdi></td><td class="n">{{ $group->capacity }}</td><td><bdi>{{ $group->flight_no }}</bdi></td><td><bdi>{{ $group->arrival() }}</bdi></td><td>{{ $group->airportName() }}</td></tr>@endforeach</table>@endif
        </section>
    @endforeach
@endsection
