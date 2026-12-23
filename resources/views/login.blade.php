@extends('layout')
@section('title', __('Log in'))
@section('content')
    <section class="narrow">
        <h1>{{ __('Log in') }}</h1>
        <p class="muted">{{ __('Use the username your administrator gave you.') }}</p>
        <form class="stack" method="post" action="{{ route('login') }}">
            @csrf
            <div><label for="username">{{ __('Username') }}</label><input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="de-eyad-1" dir="ltr" required autofocus></div>
            <div><label for="password">{{ __('Password') }}</label><input id="password" name="password" type="password" autocomplete="current-password" dir="ltr" required></div>
            <button>{{ __('Log in') }}</button>
        </form>
    </section>
@endsection
