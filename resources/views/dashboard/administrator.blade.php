@extends('layout')
@section('title', __('Dashboard'))
@php use App\Enums\Role; $active = $users->where('is_active', true); @endphp
@section('content')
    <div class="head"><h1>{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</h1><a class="button" href="{{ route('users.create') }}">{{ __('Add a user') }}</a></div>
    <p class="muted">{{ __('Administrators manage accounts. They do not see pilgrims.') }}</p>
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
                <tr><th>{{ __('Center') }}</th><th>{{ Role::Supervisor->label() }}</th><th>{{ Role::DataEntry->label() }}</th></tr>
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
