@extends('layout')
@section('title', __('Forgot the password'))
@section('content')
    <div class="login">
        <div class="login-form">
            <h1>{{ __('Forgot the password') }}</h1>
            <p class="muted">{{ __('Tell the administrator who you are. The administrator checks it and gives you a new password.') }}</p>
            @if ($errors->any())<div class="notice bad" role="alert">{{ $errors->first() }}</div>@endif
            <form class="stack" id="forgot" method="post" action="{{ route('password-requests.store') }}">
                @csrf
                <div><label for="name">{{ __('Name') }}</label><input id="name" name="name" value="{{ old('name') }}" minlength="2" maxlength="100" autocomplete="name" required autofocus></div>
                <div><label for="role">{{ __('Job title') }}</label><select id="role" name="role" required><option value="">{{ __('Choose') }}</option>@foreach ($roles as $role)<option value="{{ $role->value }}" data-office="{{ (int) $role->belongsToOffice() }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>@endforeach</select></div>
                <div id="center"><label for="office_number">{{ __('Number of the center') }}</label><input id="office_number" name="office_number" type="number" min="1" max="99999" inputmode="numeric" dir="ltr" value="{{ old('office_number') }}">
                    <small class="muted">{{ __('It is the number at the end of your username: in de-eyad-1 it is 1.') }}</small></div>
                <button class="wide">{{ __('Send the request') }}</button>
            </form>
            <p class="small"><a href="{{ route('login') }}">{{ __('Back to log in') }}</a></p>
        </div>
        @include('parts.login-story')
    </div>
    <script nonce="{{ $nonce }}">
        (() => {
            // Operations and administrators belong to no center.
            const form = document.getElementById('forgot'), center = document.getElementById('center');
            const update = () => { const none = form.role.selectedOptions[0].dataset.office === '0'; center.hidden = none; form.office_number.required = !none; };
            form.role.addEventListener('change', update); update();
        })();
    </script>
@endsection
