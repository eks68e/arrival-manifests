@extends('layout')
@section('title', __('Pilgrim arrivals'))
@section('page', 'welcome')
@section('bar')<a class="button gold" href="{{ route('login') }}">{{ __('Log in') }}</a>@endsection
@section('content')
    <div class="start">
        <svg viewBox="0 0 1200 560" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <g class="grid"><path d="M0 90H1200M0 200H1200M0 310H1200M0 420H1200M150 0V560M350 0V560M550 0V560M750 0V560M950 0V560"/></g>
            <g class="side-map"><g class="paths"><path d="M80 90C200 110 280 190 330 300"/><path d="M590 80C490 90 390 170 330 300"/><path d="M560 500C520 400 430 330 330 300"/></g>
                <g class="from"><circle cx="80" cy="90" r="6"/><circle cx="590" cy="80" r="6"/><circle cx="560" cy="500" r="6"/></g>
                <g class="to"><circle cx="330" cy="300" r="34"/><circle cx="330" cy="300" r="20"/><circle cx="330" cy="300" r="7"/></g></g>
        </svg>
        <div class="start-text">
            <h1>{{ __('Every pilgrim on the right flight, every list on time') }}</h1>
            <p>{{ __('From the file of an office to the approved arrivals: JedX checks the lists, corrects what can be proved, and asks about the rest.') }}</p>
            <div class="buttons"><a class="button gold" href="{{ route('login') }}">{{ __('Go to your account') }}</a><a class="button ghost" href="#how">{{ __('How does it work?') }}</a></div>
        </div>
    </div>
    <div class="start-more" id="how">
        <h2>{{ __('Four steps from the file to the arrival') }}</h2>
        <ol class="path">
            <li><b>{{ __('The office uploads its file') }}</b><span>{{ __('The columns can be in any order, in Arabic or English.') }}</span></li>
            <li><b>{{ __('The system checks it') }}</b><span>{{ __('It corrects what the file itself proves, and writes down every change.') }}</span></li>
            <li><b>{{ __('The supervisor reviews it') }}</b><span>{{ __('The list goes to operations, or back with a written reason.') }}</span></li>
            <li><b>{{ __('Operations approves it') }}</b><span>{{ __('The list is locked, and the arrivals of each day and flight appear.') }}</span></li>
        </ol>
        <div class="start-two">
            <div>
                <h2>{{ __('A page for each role') }}</h2>
                <ul class="roles">
                    @foreach (['de' => ['Office data entry', 'Uploads the list and completes what is missing.'], 'sp' => ['Office supervisor', 'Reviews the list and answers the requests of the team.'], 'op' => ['Operations', 'Approves the lists and follows flights and places.']] as $code => [$role, $work])
                        <li><span class="avatar {{ $code }}" aria-hidden="true">{{ strtoupper($code) }}</span><div><b>{{ __($role) }}</b><span>{{ __($work) }}</span></div></li>
                    @endforeach
                </ul>
            </div>
            <div class="promise">
                <h2>{{ __('The data of pilgrims is protected') }}</h2>
                <ul>
                    <li>{{ __('An office sees only its own pilgrims.') }}</li>
                    <li>{{ __('Nothing changes without a record of who, when and why.') }}</li>
                    <li>{{ __('An approved list is locked, and changes only when operations agrees.') }}</li>
                </ul>
            </div>
        </div>
    </div>
    <footer class="start-foot"><span>JedX - {{ __('Pilgrim arrivals') }}</span><span>{{ __('All times are Makkah time') }}</span></footer>
@endsection
