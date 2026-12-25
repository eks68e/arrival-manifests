@extends('layout')
@section('title', __('Password requests'))
@section('content')
    <h1>{{ __('Password requests') }}</h1>
    <p class="muted">{{ __('Anyone can send this form without logging in. Before you set a password, contact the person on a number you already know.') }}</p>
    @forelse ($open as $item)
        @php($accounts = $item->accounts()->get()->reject(fn ($user) => $user->is(auth()->user())))
        <section>
            <div class="head"><h2><bdi>{{ $item->name }}</bdi> <span class="tag waiting">{{ $item->statusLabel() }}</span></h2><span class="muted"><bdi>{{ $item->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></span></div>
            <dl class="facts asked"><div><dt>{{ __('Job title') }}</dt><dd>{{ $item->role->label() }}</dd></div>
                <div><dt>{{ __('Center') }}</dt><dd>{{ $item->role->belongsToOffice() ? $item->office_number.' - '.($item->office ? __($item->office->name) : __('There is no center with this number')) : '-' }}</dd></div></dl>
            @if ($accounts->isEmpty())
                <p class="notice waiting">{{ __('No active account has this job title and center.') }} <a href="{{ route('users.index') }}">{{ __('Users') }}</a></p>
            @else
                <form class="stack action" method="post" action="{{ route('password-requests.update', $item) }}">
                    @csrf @method('put')
                    <div><label for="user-{{ $item->id }}">{{ __('Account') }}</label><select id="user-{{ $item->id }}" name="user_id" required><option value="">{{ __('Choose') }}</option>@foreach ($accounts as $user)<option value="{{ $user->id }}" @selected($item->looksLike($user))>{{ $user->username }} - {{ $user->name }}</option>@endforeach</select></div>
                    <div><label for="password-{{ $item->id }}">{{ __('New password') }}</label><input id="password-{{ $item->id }}" name="password" type="password" dir="ltr" autocomplete="new-password" aria-describedby="rules-{{ $item->id }}" required></div>
                    @include('parts.password-rules', ['id' => 'rules-'.$item->id])
                    <div><label for="reason-{{ $item->id }}">{{ __('Reason') }}</label><textarea id="reason-{{ $item->id }}" name="reason" rows="2" maxlength="500" required placeholder="{{ __('For example: I called and checked who it is') }}"></textarea></div>
                    <button>{{ __('Set the new password') }}</button>
                </form>
            @endif
            <details><summary>{{ __('Decline the request') }}</summary>@include('parts.action', ['action' => route('password-requests.decline', $item), 'button' => __('Decline'), 'second' => true])</details>
        </section>
    @empty
        <section>{{ __('No request is waiting.') }}</section>
    @endforelse
    @if ($answered->isNotEmpty())
        <section class="scroll"><h2>{{ __('Answered') }}</h2>
            <table><thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Job title') }}</th><th scope="col">{{ __('Center') }}</th><th scope="col">{{ __('Answer') }}</th><th scope="col">{{ __('Account') }}</th><th scope="col">{{ __('Reason') }}</th><th scope="col">{{ __('Administrator') }}</th></tr></thead>
                @foreach ($answered as $item)<tr><td><bdi>{{ $item->name }}</bdi></td><td>{{ $item->role->label() }}</td><td>{{ $item->office_number ?? '-' }}</td><td><span class="tag {{ $item->status === 'done' ? 'accepted' : 'refused' }}">{{ $item->statusLabel() }}</span></td><td><bdi class="short">{{ $item->user->username ?? '-' }}</bdi></td><td><bdi>{{ $item->answer_reason }}</bdi></td><td><bdi class="short">{{ $item->handler->username ?? '-' }}</bdi><br><small class="muted short"><bdi>{{ $item->handled_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></small></td></tr>@endforeach</table></section>
    @endif
@endsection
