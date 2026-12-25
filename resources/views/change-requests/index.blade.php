@extends('layout')
@section('title', __('Change requests'))
@section('content')
    <h1>{{ __('Change requests') }}</h1>
    <p class="muted">{{ __('For a person the system refused, the supervisor answers. For an approved list, more places on a flight or a pilgrim of two offices, the supervisor passes the request on and operations answers. An approved list can be changed until :hours hours before the flight arrives.', ['hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}</p>
    @foreach ($requests as $change)
        <section class="scroll">
            <h2>{{ $change->kind->label() }} - {{ __($change->office->name) }} <span @class(['tag', 'waiting' => in_array($change->status, \App\Models\ChangeRequest::UNANSWERED, true), 'accepted' => $change->status === 'agreed', 'refused' => $change->status === 'declined'])>{{ $change->statusLabel() }}</span></h2>
            <p>
                @if ($change->record)<a href="{{ route('records.show', $change->record) }}"><bdi>{{ $change->record->name }}</bdi></a> (<bdi>{{ $change->record->passport_no }}</bdi>)
                @elseif ($change->group){{ __('Flight') }} <a href="{{ route('flights.show', $change->group) }}"><bdi>{{ $change->group->flight_no }}</bdi></a> (<bdi>{{ $change->group->code }}</bdi>)
                @else<a href="{{ route('imports.show', $change->manifest_import_id) }}">{{ __('Open list') }}</a>@endif
            </p>
            @if ($change->record && $change->status === 'with_supervisor')
                @foreach ($change->record->issues as $issue)<p><span class="tag refused">{{ $issue->code->label() }}</span> {{ $issue->message() }}</p>@endforeach
            @endif
            @if ($change->changes && $change->kind !== \App\Enums\ChangeKind::Claim)
                @php($isNew = $change->kind === \App\Enums\ChangeKind::Add)
                @php($current = match (true) { $isNew => [], $change->kind === \App\Enums\ChangeKind::Places => ['capacity' => $change->group->capacity], default => $corrector->current($change->record) })
                <table>
                    <thead><tr><th scope="col">{{ __('Value') }}</th>@if ($change->answerer === null && ! $isNew)<th scope="col">{{ __('Now') }}</th>@endif<th scope="col">{{ __('Requested') }}</th></tr></thead>
                    @foreach ($change->changes as $field => $value)<tr><td>{{ \App\Audit\RecordAudit::labels()[$field] }}</td>@if ($change->answerer === null && ! $isNew)<td><bdi>{{ $current[$field] ?? __('empty') }}</bdi></td>@endif<td><bdi>{{ $value === '' || $value === null ? __('empty') : ($field === 'passport_confirmed' ? __('Yes') : $value) }}</bdi></td></tr>@endforeach
                </table>
            @endif
            <p><strong>{{ __('Reason') }}:</strong> <bdi>{{ $change->reason }}</bdi> <span class="muted">(<bdi>{{ $change->requester->username }}</bdi>)</span></p>
            @if ($change->document_path)<p><strong>{{ __('Document') }}:</strong> <a href="{{ route('change-requests.document', $change) }}"><bdi>{{ $change->document_name }}</bdi></a></p>@endif
            @if ($change->forwarder)<p><strong>{{ __('Supervisor') }}:</strong> <bdi>{{ $change->forward_reason }}</bdi> <span class="muted">(<bdi>{{ $change->forwarder->username }}</bdi>)</span></p>@endif
            @if ($change->answer_reason)<p><strong>{{ __('Answer') }}:</strong> <bdi>{{ \App\Support\Phrase::show($change->answer_reason) }}</bdi>@if ($change->answerer) <span class="muted">(<bdi>{{ $change->answerer->username }}</bdi>)</span>@endif</p>@endif
            @if ($change->status === 'with_supervisor' && auth()->user()->can('forward', $change))
                <div class="actions">
                    @if ($change->needsOperations()) @include('parts.action', ['action' => route('change-requests.forward', $change), 'button' => __('Pass to operations')])
                    @else @include('parts.action', ['action' => route('change-requests.supervisor-agree', $change), 'button' => __('Agree and change')]) @endif
                    @include('parts.action', ['action' => route('change-requests.supervisor-decline', $change), 'button' => __('Decline'), 'second' => true])
                </div>
            @elseif ($change->status === 'open' && $change->kind === \App\Enums\ChangeKind::Claim && auth()->user()->can('settle-disputes'))
                <a class="button" href="{{ route('disputes.index') }}">{{ __('Compare both sides and decide') }}</a>
            @elseif ($change->status === 'open' && auth()->user()->can('answer', $change))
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
