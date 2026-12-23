@extends('layout')
@section('title', __('Dashboard'))
@php
    use App\Enums\{ListStage, Role};
    $user = auth()->user();
    $list = $summary->list;
    $isEntry = $user->hasRole(Role::DataEntry);
    $nextFlight = $summary->groups->first(fn ($g) => $g->arrivalDate() >= now('Asia/Riyadh')->toDateString());
    [$title, $text] = match (true) {
        ! $list => $isEntry ? [__('Upload your first file'), __('The list of your center starts with a file.')] : [__('No file yet'), __('Data entry has not uploaded a file.')],
        $isEntry => match ($list->stage) {
            ListStage::Returned => [__('The list came back to you'), __('Read the reason, correct the records, then give the list to the supervisor again.')],
            ListStage::WithOffice => $summary->waiting() ? [__('Settle the open problems'), __('People waiting: :count.', ['count' => $summary->waiting()])] : [__('The list is ready'), __('Give it to the supervisor.')],
            ListStage::Approved => [__('The list is approved and locked'), __('To change something, ask your supervisor from the list or from a record.')],
            default => [$list->stage->label(), __('Nothing to do now. You get a notice when something changes.')],
        },
        default => match ($list->stage) {
            ListStage::SupervisorReview => [__('A list is waiting for your review'), __('Send it to operations or return it to data entry.')],
            ListStage::ReturnedToSupervisor => [__('Operations returned the list'), __('Read the reason and pass the list to data entry.')],
            default => $requests ? [__('Change requests wait for you'), __('Pass them to operations or decline them: :count.', ['count' => $requests])] : [$list->stage->label(), __('Nothing to do now. You get a notice when something changes.')],
        },
    };
    $target = $list ? ($requests && $list->stage === ListStage::Approved ? route('change-requests.index') : route('imports.show', $list)) : route('imports.index');
@endphp
@section('content')
    <h1>{{ __('Welcome, :name', ['name' => $user->name]) }}</h1>
    <p class="muted">{{ __($summary->office->name) }} - {{ $user->role->label() }}</p>

    <section class="next"><div><h2>{{ $title }}</h2><p>{{ $text }}</p></div><a class="button" href="{{ $target }}">{{ $list ? __('Open') : __('Lists') }}</a></section>

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed pilgrims'), 'number' => $summary->confirmed(), 'icon' => 'people', 'note' => __('of :count places', ['count' => $summary->places()])])
        @include('parts.tile', ['label' => __('Flights'), 'number' => $summary->groups->pluck('flight_no')->unique()->count(), 'icon' => 'plane', 'note' => $nextFlight ? __('Next arrival: :date', ['date' => $nextFlight->arrivalDate()]) : null])
        @include('parts.tile', ['label' => __('Open problems'), 'number' => $summary->waiting(), 'icon' => 'alert', 'tone' => $summary->waiting() ? 'warn' : 'good', 'url' => $list ? route('imports.show', [$list, 'status' => 'waiting']).'#records' : null, 'note' => $summary->waiting() ? __('People waiting for a person') : __('No problems')])
        @include('parts.tile', ['label' => __('Settled records'), 'number' => $summary->settledPercent().'%', 'icon' => 'check', 'note' => __(':count records in the file', ['count' => $summary->records()])])
    </div>

    @if ($list)<section><div class="head"><h2>{{ __('Where the list is') }}</h2><a href="{{ route('imports.show', $list) }}">{{ __('Open list') }}</a></div>@include('parts.steps', ['stage' => $list->stage]) @include('parts.people-split')</section>@endif

    <div class="wide-left">
        <div class="stacked">
            <section class="scroll"><h2>{{ __('Flights') }}</h2>@include('parts.flights')</section>
            <section><h2>{{ __('Problems') }}</h2>@include('parts.problems')</section>
        </div>
        <section><div class="head"><h2>{{ __('Latest updates') }}</h2><a href="{{ route('decisions.index') }}">{{ __('All') }}</a></div>@include('parts.feed', ['decisions' => $latest])</section>
    </div>
@endsection
