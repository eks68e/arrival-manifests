@extends('layout')
@section('title', __('Users'))
@section('content')
    <h1>{{ __('Users') }}</h1>
    <p class="muted">{{ __('Administrators manage accounts. They do not see pilgrims.') }}</p>
    <p><a class="button" href="{{ route('users.create') }}">{{ __('Add a user') }}</a></p>
    <section class="scroll">
        <table>
            <tr><th>{{ __('Name') }}</th><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th><th>{{ __('Office') }}</th><th>{{ __('Account') }}</th><th></th></tr>
            @foreach ($users as $user)
                <tr><td><bdi>{{ $user->name }}</bdi></td><td><bdi>{{ $user->email }}</bdi></td><td>{{ $user->role?->label() ?? '-' }}</td><td>{{ $user->office ? __($user->office->name) : '-' }}</td><td>{{ $user->is_active ? __('Active') : __('Stopped') }}</td>
                    <td>@unless ($user->is(auth()->user()))<a href="{{ route('users.edit', $user) }}">{{ __('Change') }}</a>@endunless</td></tr>
            @endforeach
        </table>
    </section>
@endsection
