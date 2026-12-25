@extends('layout')
@section('title', __('My account'))
@section('content')
    <h1>{{ __('My account') }}</h1>
    <div class="two">
        <section>
            <h2>{{ __('Your details') }}</h2>
            <table>
                <tr><th scope="row">{{ __('Username') }}</th><td><bdi>{{ $user->username }}</bdi></td></tr>
                <tr><th scope="row">{{ __('Name') }}</th><td><bdi>{{ $user->name }}</bdi></td></tr>
                <tr><th scope="row">{{ __('Role') }}</th><td>{{ $user->role?->label() }}</td></tr>
                @if ($user->office)<tr><th scope="row">{{ __('Office') }}</th><td>{{ __($user->office->name) }}</td></tr>@endif
            </table>
            <p class="muted">{{ __('Only an administrator can change these.') }}</p>
        </section>
        <section>
            <h2>{{ __('Change your password') }}</h2>
            <form class="stack" method="post" action="{{ route('account.update') }}">
                @csrf @method('put')
                <div><label for="current_password">{{ __('Current password') }}</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" dir="ltr" required></div>
                <div><label for="password">{{ __('New password') }}</label><input id="password" name="password" type="password" autocomplete="new-password" dir="ltr" aria-describedby="rules" required></div>
                @include('parts.password-rules')
                <div><label for="password_confirmation">{{ __('New password again') }}</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" dir="ltr" required></div>
                <button>{{ __('Change the password') }}</button>
            </form>
        </section>
    </div>
@endsection
