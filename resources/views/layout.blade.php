<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - JedX</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="@guest guest @endguest @yield('page')">
<a class="skip" href="#main">{{ __('Skip to the content') }}</a>
<div @class(['shell' => auth()->check()])>
    @auth
        @php($me = auth()->user())
        <aside class="side" id="side">
            <div class="side-top">
                <a class="logo" href="{{ route('dashboard') }}">@include('parts.brand')</a>
                <button class="menu" type="button" aria-expanded="false" aria-controls="side">{{ __('Menu') }}</button>
            </div>
            <nav aria-label="{{ __('Menu') }}">
                @foreach ($navigation as $index => $item)
                    @if ($item['group'] && $item['group'] !== ($navigation[$index - 1]['group'] ?? null))<span class="nav-group">{{ $item['group'] }}</span>@endif
                    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif>@include('parts.icon', ['name' => $item['icon']]) <span>{{ $item['label'] }}</span>
                        <span class="count" @if ($item['key']) data-count="{{ $item['key'] }}" @endif @if (! $item['count']) hidden @endif>{{ $item['count'] }}</span></a>
                @endforeach
            </nav>
            <div class="me">
                <div class="who"><span class="avatar {{ substr($me->username, 0, 2) }}" aria-hidden="true">{{ strtoupper(substr($me->username, 0, 2)) }}</span>
                    <div><strong><bdi>{{ $me->username }}</bdi></strong>{{ $me->role?->label() }}@if ($me->office)<br>{{ __($me->office->name) }}@endif</div></div>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="plain">{{ __('Log out') }}</button></form>
            </div>
        </aside>
    @endauth
    <div>
        <header class="bar">
            @guest<span class="logo">@include('parts.brand')</span>@else<span class="muted clock">@include('parts.icon', ['name' => 'clock']){{ __('Makkah time') }}: <bdi>{{ now('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></span>@endguest
            <span class="push"></span>
            @auth
                @php($unreadNotices = collect($navigation)->firstWhere('key', 'notices')['count'])
                <a class="bell" href="{{ route('notices.index') }}" aria-label="{{ __('Notices') }}">@include('parts.icon', ['name' => 'bell'])<span class="count" data-count="notices" @if (! $unreadNotices) hidden @endif>{{ $unreadNotices }}</span></a>
            @endauth
            @foreach (\App\Http\Middleware\SetLocale::LOCALES as $code => $language)
                @if ($code !== app()->getLocale())<form method="post" action="{{ route('language', $code) }}">@csrf<button class="plain" lang="{{ $code }}">{{ $language }}</button></form>@endif
            @endforeach
            @yield('bar')
        </header>
        <main id="main" tabindex="-1">
            @if (session('message') && auth()->check())<div class="notice ok" role="status">{{ session('message') }}</div>@endif
            @if ($errors->any() && auth()->check())<div class="notice bad" role="alert">@if (count($errors->all()) > 1){{ __('Please correct these values:') }}<ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@else{{ $errors->first() }}@endif</div>@endif
            @yield('content')
        </main>
    </div>
</div>
@auth
    @if (session('just_logged_in'))
        @php($news = $me->notices()->whereNull('read_at')->latest('id')->limit(6)->get())
        @php($letters = $me->receivedMessages()->with('sender')->whereNull('read_at')->latest('id')->limit(4)->get())
        @if ($news->isNotEmpty() || $letters->isNotEmpty())
            <dialog id="news" aria-labelledby="news-title">
                <h2 id="news-title">{{ __('New for you, :name', ['name' => $me->name]) }}</h2>
                @include('parts.notices', ['notices' => $news])
                @if ($letters->isNotEmpty())
                    <h2 class="gap">{{ __('Messages') }}</h2>
                    <ul class="feed">@foreach ($letters as $letter)<li><a class="new" href="{{ route('messages.show', $letter->sender) }}"><bdi>{{ $letter->sender->username }}</bdi></a><q><bdi>{{ \Illuminate\Support\Str::limit($letter->body, 120) }}</bdi></q></li>@endforeach</ul>
                @endif
                <form method="dialog" class="gap"><button>{{ __('Continue') }}</button></form>
            </dialog>
            <script nonce="{{ $nonce }}">document.getElementById('news').showModal();</script>
        @endif
    @endif
    <script nonce="{{ $nonce }}">
        (() => {
            const side = document.getElementById('side'), menu = side.querySelector('.menu');
            menu.addEventListener('click', () => menu.setAttribute('aria-expanded', side.classList.toggle('open')));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && side.classList.contains('open')) { side.classList.remove('open'); menu.setAttribute('aria-expanded', false); menu.focus(); }
            });

            // New notices and messages appear without reloading the page.
            const shown = name => Number(document.querySelector(`[data-count=${name}]`)?.textContent) || 0;
            let seen = { notices: shown('notices'), messages: shown('messages') };
            const show = (name, total) => document.querySelectorAll(`[data-count=${name}]`).forEach(badge => { badge.textContent = total; badge.hidden = !total; });
            const check = async () => {
                if (document.hidden) return;
                const answer = await fetch(@json(route('notices.unread')), { headers: { Accept: 'application/json' } }).catch(() => null);
                if (answer?.status === 401) return clearInterval(timer); // logged out in another tab
                const now = answer?.ok ? await answer.json().catch(() => null) : null;
                if (!now) return;
                show('notices', now.notices); show('messages', now.messages);
                const text = now.notices > seen.notices ? now.latest : now.messages > seen.messages ? @json(__('You have a new message.')) : null;
                if (text) {
                    const toast = Object.assign(document.createElement('a'), { className: 'toast', textContent: text, href: now.notices > seen.notices ? @json(route('notices.index')) : @json(route('messages.index')) });
                    toast.setAttribute('role', 'status'); document.body.append(toast); setTimeout(() => toast.remove(), 8000);
                }
                seen = now;
            };
            const timer = setInterval(check, 20000);
        })();
    </script>
@endauth
@include('parts.password-check')
</body>
</html>
