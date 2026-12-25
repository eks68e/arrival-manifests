@extends('layout')
@section('title', __('Messages'))
@section('content')
    <h1>{{ __('Messages') }}</h1>
    <p class="muted">{{ auth()->user()->office_id ? __('You can write to your own center, operations and administrators.') : __('You can write to everyone in the system.') }}</p>
    <div class="chat">
        <section class="people">
            @foreach ($people as $person)
                <a href="{{ route('messages.show', $person) }}" @if ($with?->is($person)) aria-current="true" @endif>
                    <span class="avatar {{ $person->role->prefix() }}">{{ strtoupper($person->role->prefix()) }}</span>
                    <span><bdi>{{ $person->username }}</bdi><small>{{ $person->role->label() }}@if ($person->office) - {{ __($person->office->name) }}@endif</small></span>
                    @if ($count = $unread[$person->id] ?? 0)<span class="count">{{ $count }}</span>@endif
                </a>
            @endforeach
        </section>
        <section>
            @if ($with)
                <h2><bdi>{{ $with->username }}</bdi> <span class="muted">{{ $with->role->label() }}</span></h2>
                <div class="thread" id="thread">
                    @forelse ($messages as $message)
                        <div @class(['bubble', 'mine' => $message->sender_id === auth()->id()])><bdi>{{ $message->body }}</bdi><time>{{ $message->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}@if ($message->sender_id === auth()->id() && $message->read_at) - {{ __('Read') }}@endif</time></div>
                    @empty
                        <p class="muted">{{ __('No messages yet. Write the first one.') }}</p>
                    @endforelse
                </div>
                <form class="stack" method="post" action="{{ route('messages.store', $with) }}">
                    @csrf
                    <div><label for="body">{{ __('Your message') }}</label><textarea id="body" name="body" rows="3" maxlength="2000" required>{{ old('body') }}</textarea></div>
                    <button>{{ __('Send') }}</button>
                </form>
                <script nonce="{{ $nonce }}">document.getElementById('thread').scrollTop = 1e6;</script>
            @else
                <p>{{ __('Choose a person to read or write messages.') }}</p>
            @endif
        </section>
    </div>
@endsection
