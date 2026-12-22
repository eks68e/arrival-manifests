@extends('layout')
@section('title', __('Change requests'))
@section('content')
    <h1>{{ __('Change requests') }}</h1>
    <p class="muted">{{ __('An approved list changes only when the office supervisor asks and operations agrees.') }}</p>
    @foreach ($requests as $change)
        <section class="scroll">
            <h2>{{ $change->kind->label() }} - {{ __($change->office->name) }} <span @class(['tag', 'waiting' => $change->status === 'open', 'accepted' => $change->status === 'agreed', 'refused' => $change->status === 'declined'])>{{ $change->statusLabel() }}</span></h2>
            <p>
                @if ($change->record)<a href="{{ route('records.show', $change->record) }}"><bdi>{{ $change->record->name }}</bdi></a> (<bdi>{{ $change->record->passport_no }}</bdi>)
                @else<a href="{{ route('imports.show', $change->manifest_import_id) }}">{{ __('Open list') }}</a>@endif
            </p>
            @if ($change->changes)
                @php($current = $corrector->current($change->record))
                <table>
                    <tr><th>{{ __('Value') }}</th>@if ($change->status === 'open')<th>{{ __('Now') }}</th>@endif<th>{{ __('Requested') }}</th></tr>
                    @foreach ($change->changes as $field => $value)<tr><td>{{ \App\Audit\RecordAudit::fields()[$field] }}</td>@if ($change->status === 'open')<td><bdi>{{ $current[$field] ?? __('empty') }}</bdi></td>@endif<td><bdi>{{ $value === '' ? __('empty') : $value }}</bdi></td></tr>@endforeach
                </table>
            @endif
            <p><strong>{{ __('Reason') }}:</strong> <bdi>{{ $change->reason }}</bdi> <span class="muted">(<bdi>{{ $change->requester->name }}</bdi>)</span></p>
            @if ($change->answerer)<p><strong>{{ __('Answer') }}:</strong> <bdi>{{ \App\Support\Phrase::show($change->answer_reason) }}</bdi> <span class="muted">(<bdi>{{ $change->answerer->name }}</bdi>)</span></p>@endif
            @if ($change->status === 'open' && auth()->user()->can('answer-change-requests'))
                <div class="actions">
                    @include('parts.action', ['action' => route('change-requests.agree', $change), 'button' => __('Agree and change')])
                    @include('parts.action', ['action' => route('change-requests.decline', $change), 'button' => __('Decline'), 'second' => true])
                </div>
            @endif
        </section>
    @endforeach
    @if ($requests->isEmpty())<section>{{ __('Nothing here.') }}</section>@endif
    {{ $requests->links('pagination') }}
@endsection
