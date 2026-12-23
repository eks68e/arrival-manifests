@extends('layout')
@section('title', __('Home'))
@php
    use App\Enums\{ListStage, Role};
    $user = auth()->user();
    $list = $summary->list;
    $isEntry = $user->hasRole(Role::DataEntry);
    [$title, $text] = match (true) {
        ! $list => $isEntry ? [__('Upload your first file'), __('The list of your center starts with a file.')] : [__('No file yet'), __('Data entry has not uploaded a file.')],
        $isEntry => match ($list->stage) {
            ListStage::Returned => [__('The list came back to you'), __('Read the reason, correct the records, then give the list to the supervisor again.')],
            ListStage::WithOffice => $summary->waiting() ? [__('Settle the open problems'), __('People waiting: :count.', ['count' => $summary->waiting()])] : [__('The list is ready'), __('Give it to the supervisor.')],
            ListStage::Approved => [__('The list is approved and locked'), __('To change something, ask your supervisor from the list or from a record.')],
            default => [$list->stage->label(), __('Nothing to do now. You get a notice when something changes.')],
        },
        $requests > 0 => [__('Change requests wait for you'), __('Read each one and answer it: :count.', ['count' => $requests])],
        default => match ($list->stage) {
            ListStage::SupervisorReview => [__('A list is waiting for your review'), __('Send it to operations or return it to data entry.')],
            ListStage::ReturnedToSupervisor => [__('Operations returned the list'), __('Read the reason and pass the list to data entry.')],
            default => [$list->stage->label(), __('Nothing to do now. You get a notice when something changes.')],
        },
    };
    $target = $list ? ($requests ? route('change-requests.index') : route('imports.show', $list)) : route('imports.index');
@endphp
@section('content')
    @include('parts.hero', ['place' => __($summary->office->name), 'button' => $list ? __('Open') : __('Lists')])

    <div class="tiles">
        @include('parts.tile', ['label' => __('Confirmed pilgrims'), 'number' => $summary->confirmed(), 'icon' => 'people', 'percent' => $summary->places() ? $summary->confirmed() * 100 / $summary->places() : 0, 'note' => __('of :count places', ['count' => $summary->places()]), 'url' => route('flights.index')])
        @include('parts.tile', ['label' => __('Open problems'), 'number' => $summary->waiting(), 'icon' => 'alert', 'tone' => $summary->waiting() ? 'warn' : 'good', 'url' => $list ? route('imports.show', [$list, 'status' => 'waiting']).'#records' : null, 'note' => $summary->waiting() ? __('People waiting for a person') : __('No problems')])
        @include('parts.tile', ['label' => __('Refused by the system'), 'number' => $summary->counts['refused'], 'icon' => 'lock', 'tone' => $summary->counts['refused'] ? 'stop' : 'good', 'url' => $list ? route('imports.show', [$list, 'status' => 'refused']).'#records' : null, 'note' => __('Changed only through a request to the supervisor')])
        @include('parts.tile', ['label' => __('Settled records'), 'number' => $summary->settledPercent().'%', 'icon' => 'check', 'percent' => $summary->settledPercent(), 'note' => __(':count records in the file', ['count' => $summary->records()]), 'url' => route('reports.quality')])
    </div>

    @include('parts.arrivals-panel')

    @if ($list)<section><div class="head"><h2>{{ __('Where the list is') }}</h2><a href="{{ route('imports.show', $list) }}">{{ __('Open list') }}</a></div>@include('parts.steps', ['stage' => $list->stage]) @include('parts.people-split')</section>@endif

    <div class="wide-left">
        <div class="stacked">
            <section><h2>{{ __('Problems') }}</h2>@include('parts.problems')</section>
        </div>
        <section><div class="head"><h2>{{ __('Latest updates') }}</h2><a href="{{ route('decisions.index') }}">{{ __('All') }}</a></div>@include('parts.feed', ['decisions' => $latest])</section>
    </div>
@endsection
