{{-- The top of the first page: who you are and the next thing to do. --}}
<section class="hero">
    <svg class="route" viewBox="0 0 600 200" preserveAspectRatio="xMaxYMid slice" aria-hidden="true"><path d="M20 180C160 30 380 10 560 90"/><path d="M80 210C240 110 400 70 560 90"/><path d="M250 -10C380 10 480 40 560 90"/></svg>
    <div><p class="hello">{{ __('Welcome, :name', ['name' => auth()->user()->name]) }} - {{ $place }}</p><h1>{{ $title }}</h1><p>{{ $text }}</p></div>
    @isset($target)<a class="button" href="{{ $target }}">{{ $button ?? __('Open') }}</a>@endisset
</section>
