@extends('layout')
@section('title', __('Between offices'))
@section('content')
    <h1>{{ __('Pilgrims of two offices') }}</h1>
    <p class="muted">{{ __('Only operations sees both sides. Each office sees its own record and that another office also listed the passport, never which office or its data.') }}</p>
    @include('parts.way', ['steps' => [__('Data entry checks the details and sends a request with the proof'), __('The supervisor passes it to operations'), __('Operations decides which office the pilgrim travels with')]])
    @foreach ([[__('Not decided yet'), $open, false], [__('Settled'), $settled, true]] as [$title, $disputes, $isSettled])
        <h2 class="gap">{{ $title }}: {{ $disputes->count() }}</h2>
        @foreach ($disputes as $passport => $rows)
            @php($received = ($claims[$passport] ?? collect())->keyBy('office_id'))
            <section class="scroll">
                <h2><bdi>{{ $passport }}</bdi></h2>
                <table>
                    <thead><tr><th scope="col">{{ __('Office') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Birth date') }}</th><th scope="col">{{ __('Mobile (optional)') }}</th><th scope="col">{{ __('Group') }}</th><th scope="col">{{ __('Arrival (Makkah time)') }}</th><th scope="col">{{ __('Approval') }}</th><th scope="col">{{ __('State') }}</th></tr></thead>
                    @foreach ($rows as $row)
                        <tr><td>{{ __($row->office->name) }}</td><td><a href="{{ route('records.show', $row) }}"><bdi>{{ $row->name }}</bdi></a></td><td><bdi class="short">{{ $row->birth_date ?? '-' }}</bdi></td><td><bdi>{{ $row->mobile ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->code ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->arrival() ?? '-' }}</bdi></td><td>{{ $row->import->stage->label() }}</td><td><span class="tag {{ $row->status->value }}">{{ $row->status->label() }}</span></td></tr>
                    @endforeach
                </table>
                <h3>{{ __('Requests of the offices') }}</h3>
                @foreach ($rows->unique('office_id') as $row)
                    @php($claim = $received[$row->office_id] ?? null)
                    <p><strong>{{ __($row->office->name) }}:</strong>
                        @if ($claim)<bdi>{{ $claim->reason }}</bdi> <span class="muted">(<bdi>{{ $claim->requester->username }}</bdi>)</span> - {{ __('Supervisor') }}: <bdi>{{ $claim->forward_reason }}</bdi>@if ($claim->document_path) - <a href="{{ route('change-requests.document', $claim) }}">{{ __('Document') }}: <bdi>{{ $claim->document_name }}</bdi></a>@endif
                        @else<span class="tag waiting">{{ __('No request yet') }}</span>@endif</p>
                @endforeach
                @if ($received->isEmpty())<p class="muted">{{ $isSettled ? __('The decision can be changed once the other office sends a request.') : __('You can decide as soon as one office has sent its request. Until then the pilgrim waits.') }}</p>
                @else
                <details @if (! $isSettled) open @endif><summary>{{ $isSettled ? __('Change the decision') : __('Decide which office the pilgrim travels with') }}</summary>
                    <form class="stack action" method="post" action="{{ route('disputes.settle') }}">
                        @csrf
                        <input type="hidden" name="passport_no" value="{{ $passport }}">
                        <fieldset><legend>{{ __('Travels with') }}</legend>
                            @foreach ($rows->unique('office_id') as $row)<label class="choice"><input type="radio" name="office_id" value="{{ $row->office_id }}" required @disabled(! $received->has($row->office_id))> {{ __($row->office->name) }}@unless ($received->has($row->office_id)) <span class="muted">({{ __('No request yet') }})</span>@endunless</label>@endforeach
                        </fieldset>
                        <div><label for="r-{{ $passport }}">{{ __('Reason') }}</label><textarea id="r-{{ $passport }}" name="reason" rows="2" maxlength="500" required></textarea><p class="muted">{{ __('The offices do not see this reason.') }}</p></div>
                        <button>{{ __('Record the decision') }}</button>
                    </form></details>
                @endif
            </section>
        @endforeach
        @if ($disputes->isEmpty())<section>{{ __('Nothing here.') }}</section>@endif
    @endforeach
@endsection
