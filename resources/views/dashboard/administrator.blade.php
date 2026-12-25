@extends('layout')
@section('title', __('Home'))
@php use App\Enums\Role; $active = $users->where('is_active', true); @endphp
@section('content')
    @if ($passwordRequests)
        @include('parts.hero', ['place' => auth()->user()->role->label(), 'title' => __('Password requests wait for you'), 'text' => __('Check who asks, then set a new password: :count.', ['count' => $passwordRequests]), 'target' => route('password-requests.index')])
    @else
        @include('parts.hero', ['place' => auth()->user()->role->label(), 'title' => __('Users and roles'), 'text' => __('Administrators manage accounts. They do not see pilgrims.'), 'target' => route('users.create'), 'button' => __('Add a user')])
    @endif
    <div class="tiles">
        @foreach ([[Role::DataEntry, 'file'], [Role::Supervisor, 'check'], [Role::Reviewer, 'search'], [Role::Administrator, 'lock']] as [$role, $icon])
            @include('parts.tile', ['label' => $role->label(), 'number' => $active->where('role', $role)->count(), 'icon' => $icon, 'url' => route('users.index', ['role' => $role->value]), 'note' => __('Active accounts')])
        @endforeach
        @include('parts.tile', ['label' => __('Stopped accounts'), 'number' => $users->count() - $active->count(), 'icon' => 'alert'])
    </div>
    <div class="wide-left">
        <section class="scroll">
            <h2>{{ __('Staff of each center') }}</h2>
            <table>
                <thead><tr><th scope="col">{{ __('Center') }}</th><th scope="col">{{ Role::Supervisor->label() }}</th><th scope="col">{{ Role::DataEntry->label() }}</th></tr></thead>
                @foreach ($offices as $office)
                    <tr><td><b>{{ $office->number }}</b> - {{ __($office->name) }}</td>
                        @foreach ([Role::Supervisor, Role::DataEntry] as $role)
                            @php($staff = $active->where('office_id', $office->id)->where('role', $role))
                            <td>@forelse ($staff as $person)<div><a href="{{ route('users.edit', $person) }}"><bdi>{{ $person->username }}</bdi></a></div>@empty<span class="tag refused">{{ __('Nobody') }}</span>@endforelse</td>
                        @endforeach</tr>
                @endforeach
            </table>
        </section>
        <section><div class="head"><h2>{{ __('Latest updates') }}</h2><a href="{{ route('decisions.index') }}">{{ __('All') }}</a></div>@include('parts.feed', ['decisions' => $latest])</section>
    </div>
@endsection
