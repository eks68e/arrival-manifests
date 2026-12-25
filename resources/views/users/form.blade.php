@extends('layout')
@section('title', $user->exists ? __('Change a user') : __('Add a user'))
@section('content')
    <p><a href="{{ route('users.index') }}">{{ __('Users') }}</a></p>
    <h1>{{ $user->exists ? __('Change a user') : __('Add a user') }}</h1>
    <div class="wide-left">
        <section>
            <form class="stack" id="user-form" method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
                @csrf
                @if ($user->exists) @method('put') @endif
                <div class="fields">
                    <div><label for="role">{{ __('Role') }}</label><select id="role" name="role" required>@foreach ($roles as $role)<option value="{{ $role->value }}" data-prefix="{{ $role->prefix() }}" data-office="{{ (int) $role->belongsToOffice() }}" @selected(old('role', $user->role?->value) === $role->value)>{{ $role->label() }}</option>@endforeach</select></div>
                    <div id="office-field"><label for="office_id">{{ __('Center') }}</label><select id="office_id" name="office_id"><option value="">-</option>@foreach ($offices as $office)<option value="{{ $office->id }}" data-number="{{ $office->number }}" @selected(old('office_id', $user->office_id) == $office->id)>{{ $office->number }} - {{ __($office->name) }}</option>@endforeach</select></div>
                    <div><label for="handle">{{ __('Name in English letters') }}</label><input id="handle" name="handle" dir="ltr" value="{{ old('handle', $user->handle()) }}" pattern="[a-z]{2,20}" placeholder="eyad" autocomplete="off" required></div>
                    <div><label for="name">{{ __('Full name') }}</label><input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="100" required></div>
                </div>
                <div class="quote">{{ __('Username') }}: <b><bdi id="preview">{{ $user->username ?? '-' }}</bdi></b></div>
                <div><label for="password">{{ $user->exists ? __('New password (leave empty to keep the old one)') : __('Password') }}</label><input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" @required(! $user->exists)></div>
                @include('parts.password-rules')
                @if ($user->exists)<label class="choice"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> {{ __('This account can log in') }}</label>@endif
                <div><label for="reason">{{ __('Reason') }}</label><textarea id="reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
                <button>{{ __('Save') }}</button>
            </form>
        </section>
        <section>
            <h2>{{ __('How usernames are made') }}</h2>
            <p>{{ __('The role, the name, then the number of the center.') }}</p>
            <table>
                @foreach (['de-elyas-2', 'sp-eyad-1', 'op-eyad', 'ad-eyad'] as $index => $example)<tr><td><bdi class="short">{{ $example }}</bdi></td><td>{{ $roles[$index]->label() }}</td></tr>@endforeach
            </table>
            <p class="muted">{{ __('Changing the role or the center also changes the username.') }}</p>
        </section>
    </div>
    <script nonce="{{ $nonce }}">
        (() => {
            const form = document.getElementById('user-form'), preview = document.getElementById('preview');
            const update = () => {
                const role = form.role.selectedOptions[0].dataset, number = form.office_id.selectedOptions[0].dataset.number;
                form.handle.value = form.handle.value.toLowerCase().replace(/[^a-z]/g, '');
                document.getElementById('office-field').hidden = role.office === '0';
                preview.textContent = [role.prefix, form.handle.value || '...', role.office === '1' ? number || '?' : null].filter(Boolean).join('-');
            };
            form.addEventListener('input', update); update();
        })();
    </script>
@endsection
