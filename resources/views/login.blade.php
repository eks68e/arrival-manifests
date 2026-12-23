@extends('layout')
@section('title', __('Log in'))
@section('content')
    <div class="login">
        <div class="login-form">
            <h1>{{ __('Log in') }}</h1>
            <p class="muted">{{ __('Use the username your administrator gave you.') }}</p>
            @if (session('message'))<div class="notice ok" role="status">{{ session('message') }}</div>@endif
            @if ($errors->any())<div class="notice bad" role="alert">{{ $errors->first() }}</div>@endif
            <form class="stack" method="post" action="{{ route('login') }}">
                @csrf
                <div><label for="username">{{ __('Username') }}</label><input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="de-eyad-1" dir="ltr" required autofocus></div>
                <div><label for="password">{{ __('Password') }}</label>
                    <div class="secret" dir="ltr"><input id="password" name="password" type="password" autocomplete="current-password" dir="ltr" required><button type="button" class="reveal" aria-pressed="false" aria-label="{{ __('Show the password') }}">@include('parts.icon', ['name' => 'eye'])</button></div></div>
                <button class="wide">{{ __('Log in') }}</button>
            </form>
            <a class="button plain wide forgot" href="{{ route('password-requests.create') }}">{{ __('Forgot the password?') }}</a>
        </div>
        @include('parts.login-story')
    </div>
    <script>
        document.querySelector('.reveal').addEventListener('click', event => {
            const field = document.getElementById('password'), show = field.type === 'password';
            field.type = show ? 'text' : 'password'; event.currentTarget.setAttribute('aria-pressed', show); field.focus();
        });
    </script>
@endsection
