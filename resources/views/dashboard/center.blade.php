@extends('layout')
@section('title', __($summary->office->name))
@section('content')
    <p><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></p>
    <h1>{{ __($summary->office->name) }}</h1>
    <p class="muted">{{ __('Center :number', ['number' => $summary->office->number]) }} - <bdi>{{ $summary->office->code }}</bdi></p>
    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed pilgrims'), 'number' => $summary->confirmed(), 'icon' => 'people', 'note' => __('of :count places', ['count' => $summary->places()])])
        @include('parts.tile', ['label' => __('Open problems'), 'number' => $summary->waiting(), 'icon' => 'alert', 'tone' => $summary->waiting() ? 'warn' : 'good', 'url' => $summary->list ? route('imports.show', [$summary->list, 'status' => 'waiting']).'#records' : null])
        @include('parts.tile', ['label' => __('Settled records'), 'number' => $summary->settledPercent().'%', 'icon' => 'check', 'note' => __(':count records in the file', ['count' => $summary->records()])])
        @include('parts.tile', ['label' => __('Flights'), 'number' => $summary->groups->count(), 'icon' => 'plane'])
    </div>
    @if ($summary->list)<section><div class="head"><h2>{{ __('Where the list is') }}</h2><a href="{{ route('imports.show', $summary->list) }}">{{ __('Open list') }}</a></div>@include('parts.steps', ['stage' => $summary->list->stage]) @include('parts.people-split')</section>@endif
    <section><h2>{{ __('Flights') }}</h2>@include('parts.flights')</section>
    <div class="two">
        <section><h2>{{ __('Problems') }}</h2>@include('parts.problems')</section>
        <section><h2>{{ __('Staff') }}</h2>
            <table>@forelse ($staff as $person)<tr><td><a href="{{ route('messages.show', $person) }}"><bdi>{{ $person->username }}</bdi></a></td><td>{{ $person->role->label() }}</td></tr>@empty<tr><td>{{ __('Nothing here.') }}</td></tr>@endforelse</table></section>
        <section><h2>{{ __('Approvals and finished matters') }}</h2>@include('parts.feed', ['decisions' => $finished])</section>
        <section><h2>{{ __('Latest updates') }}</h2>@include('parts.feed', ['decisions' => $latest])</section>
    </div>
    <section class="scroll"><h2>{{ __('Files received') }}</h2>
        <table><thead><tr><th scope="col">{{ __('Received (Makkah time)') }}</th><th scope="col">{{ __('File') }}</th><th scope="col" class="n">{{ __('Records') }}</th><th scope="col">{{ __('Approval') }}</th></tr></thead>
            @foreach ($files as $file)<tr><td><bdi class="short">{{ $file->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></td><td><a href="{{ route('imports.show', $file) }}"><bdi>{{ $file->filename }}</bdi></a></td><td class="n">{{ $file->records_count }}</td><td>{{ $file->is_current ? $file->stage->label() : $file->endedAs() }}</td></tr>@endforeach</table></section>
@endsection
