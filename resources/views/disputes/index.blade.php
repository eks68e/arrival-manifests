@extends('layout')
@section('title', __('Between offices'))
@section('content')
    <h1>{{ __('Passports listed by two offices') }}</h1>
    <p class="muted">{{ __('Only operations sees both sides. Each office sees its own record and that another office also listed the passport, never which office or its data.') }}</p>
    @foreach ([[__('Waiting for your decision'), $open, false], [__('Settled'), $settled, true]] as [$title, $disputes, $isSettled])
        <h2 class="gap">{{ $title }}: {{ $disputes->count() }}</h2>
        @foreach ($disputes as $passport => $rows)
            <section class="scroll">
                <h2><bdi>{{ $passport }}</bdi></h2>
                <table>
                    <tr><th>{{ __('Office') }}</th><th>{{ __('Name') }}</th><th>{{ __('Birth date') }}</th><th>{{ __('Mobile (optional)') }}</th><th>{{ __('Group') }}</th><th>{{ __('Arrival (Makkah time)') }}</th><th>{{ __('Approval') }}</th><th>{{ __('State') }}</th></tr>
                    @foreach ($rows as $row)
                        <tr><td>{{ __($row->office->name) }}</td><td><a href="{{ route('records.show', $row) }}"><bdi>{{ $row->name }}</bdi></a></td><td><bdi class="short">{{ $row->birth_date ?? '-' }}</bdi></td><td><bdi>{{ $row->mobile ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->code ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->arrival() ?? '-' }}</bdi></td><td>{{ $row->import->stage->label() }}</td><td><span class="tag {{ $row->status->value }}">{{ $row->status->label() }}</span></td></tr>
                    @endforeach
                </table>
                <details @if (! $isSettled) open @endif><summary>{{ $isSettled ? __('Change the decision') : __('Decide which office the pilgrim travels with') }}</summary>
                    <form class="stack action" method="post" action="{{ route('disputes.settle') }}">
                        @csrf
                        <input type="hidden" name="passport_no" value="{{ $passport }}">
                        <fieldset><legend>{{ __('Travels with') }}</legend>
                            @foreach ($rows->unique('office_id') as $row)<label class="choice"><input type="radio" name="office_id" value="{{ $row->office_id }}" required> {{ __($row->office->name) }}</label>@endforeach
                        </fieldset>
                        <div><label for="r-{{ $passport }}">{{ __('Reason') }}</label><textarea id="r-{{ $passport }}" name="reason" rows="2" maxlength="500" required></textarea><p class="muted">{{ __('The offices do not see this reason.') }}</p></div>
                        <button>{{ __('Record the decision') }}</button>
                    </form></details>
            </section>
        @endforeach
        @if ($disputes->isEmpty())<section>{{ __('Nothing here.') }}</section>@endif
    @endforeach
@endsection
