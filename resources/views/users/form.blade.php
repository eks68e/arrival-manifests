@extends('layout')
@section('title', $user->exists ? __('Change a user') : __('Add a user'))
@section('content')
    <p><a href="{{ route('users.index') }}">{{ __('Users') }}</a></p>
    <section class="narrow">
        <h1>{{ $user->exists ? __('Change a user') : __('Add a user') }}</h1>
        <form class="stack" method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
            @csrf
            @if ($user->exists) @method('put') @endif
            <div><label for="name">{{ __('Name') }}</label><input id="name" name="name" value="{{ old('name', $user->name) }}" required></div>
            <div><label for="email">{{ __('Email') }}</label><input id="email" name="email" type="email" dir="ltr" value="{{ old('email', $user->email) }}" required></div>
            <div><label for="password">{{ $user->exists ? __('New password (leave empty to keep the old one)') : __('Password (at least 10 characters)') }}</label><input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" @required(! $user->exists)></div>
            <div><label for="role">{{ __('Role') }}</label><select id="role" name="role" required>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>@endforeach</select></div>
            <div><label for="office_id">{{ __('Office (for office roles only)') }}</label><select id="office_id" name="office_id"><option value="">-</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(old('office_id', $user->office_id) == $office->id)>{{ __($office->name) }}</option>@endforeach</select></div>
            @if ($user->exists)<label class="choice"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> {{ __('This account can log in') }}</label>@endif
            <div><label for="reason">{{ __('Reason') }}</label><textarea id="reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
            <button>{{ __('Save') }}</button>
        </form>
    </section>
@endsection
