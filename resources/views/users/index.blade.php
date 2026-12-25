@extends('layout')
@section('title', __('Users'))
@section('content')
    <div class="head"><h1>{{ __('Users') }}</h1><a class="button" href="{{ route('users.create') }}">{{ __('Add a user') }}</a></div>
    <section>
        <form class="row" method="get">
            <div><label for="q">{{ __('Name or username') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <div><label for="role">{{ __('Role') }}</label><select id="role" name="role"><option value="">{{ __('All') }}</option>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(($filters['role'] ?? '') === $role->value)>{{ $role->label() }}</option>@endforeach</select></div>
            <div><label for="office">{{ __('Center') }}</label><select id="office" name="office"><option value="">{{ __('All') }}</option>@foreach ($offices as $office)<option value="{{ $office->id }}" @selected(($filters['office'] ?? '') == $office->id)>{{ $office->number }} - {{ __($office->name) }}</option>@endforeach</select></div>
            <button>{{ __('Show') }}</button><a href="{{ route('users.index') }}">{{ __('Clear') }}</a>
        </form>
    </section>
    <section class="scroll">
        <table>
            <thead><tr><th scope="col">{{ __('Username') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Role') }}</th><th scope="col">{{ __('Center') }}</th><th scope="col">{{ __('Account') }}</th><th scope="col"><span class="unseen">{{ __('Actions') }}</span></th></tr></thead>
            @forelse ($users as $user)
                <tr><td><bdi class="short"><b>{{ $user->username }}</b></bdi></td><td><bdi>{{ $user->name }}</bdi></td><td>{{ $user->role?->label() ?? '-' }}</td><td>{{ $user->office ? $user->office->number.' - '.__($user->office->name) : '-' }}</td>
                    <td><span @class(['tag', 'accepted' => $user->is_active, 'refused' => ! $user->is_active])>{{ $user->is_active ? __('Active') : __('Stopped') }}</span></td>
                    <td>@if ($user->is(auth()->user()))<span class="muted">{{ __('You') }}</span>@else<a href="{{ route('users.edit', $user) }}">{{ __('Change') }}</a> - <a href="{{ route('messages.show', $user) }}">{{ __('Message') }}</a>@endif</td></tr>
            @empty<tr><td colspan="6">{{ __('Nothing here.') }}</td></tr>@endforelse
        </table>
        {{ $users->links('pagination') }}
    </section>
@endsection
