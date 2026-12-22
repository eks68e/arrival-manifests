@extends('layout')
@section('title', __('Log in'))
@section('content')
    <section class="narrow">
        <h1>{{ __('Log in') }}</h1>
        <form class="stack" method="post" action="{{ route('login') }}">
            @csrf
            <div><label for="email">{{ __('Email') }}</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" dir="ltr" required autofocus></div>
            <div><label for="password">{{ __('Password') }}</label><input id="password" name="password" type="password" autocomplete="current-password" dir="ltr" required></div>
            <button>{{ __('Log in') }}</button>
        </form>
    </section>
@endsection
