@extends('layout')
@section('title', __('Pilgrims of two offices'))
@section('content')
    <h1>{{ __('Pilgrims of two offices') }}</h1>
    <p class="muted">{{ __('These pilgrims are on your list and on the list of another office. You see only your own record, and the other office sees only its own.') }}</p>
    @include('parts.way', ['steps' => [__('Data entry checks the details and sends a request with the proof'), __('The supervisor passes it to operations'), __('Operations decides which office the pilgrim travels with')]])
    <section class="scroll">
        <table>
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Passport') }}</th><th scope="col">{{ __('Birth date') }}</th><th scope="col">{{ __('Group') }}</th><th scope="col">{{ __('Arrival (Makkah time)') }}</th><th scope="col">{{ __('Your request') }}</th></tr></thead>
            @forelse ($rows as $row)
                @php($claim = $claims[$row->passport_no] ?? null)
                <tr><td><a href="{{ route('records.show', $row) }}"><bdi>{{ $row->name ?? __('No name') }}</bdi></a></td><td><bdi class="short">{{ $row->passport_no }}</bdi></td><td><bdi class="short">{{ $row->birth_date ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->code ?? '-' }}</bdi></td><td><bdi class="short">{{ $row->group?->arrival() ?? '-' }}</bdi></td>
                    <td>@if ($claim)<span @class(['tag', 'waiting' => $claim->status !== 'declined', 'refused' => $claim->status === 'declined'])>{{ $claim->statusLabel() }}</span>@else<span class="tag refused">{{ __('Not sent yet') }}</span>@endif
                        @if (! $claim || $claim->status === 'declined')@can('claim', $row)<a href="{{ route('records.show', $row) }}#claim">{{ __('Check and send') }}</a>@endcan @endif</td></tr>
            @empty
                <tr><td colspan="6">{{ __('Nothing here.') }}</td></tr>
            @endforelse
        </table>
    </section>
@endsection
