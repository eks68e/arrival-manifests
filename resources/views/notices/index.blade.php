@extends('layout')
@section('title', __('Notices'))
@section('content')
    <h1>{{ __('Notices') }}</h1>
    <section>
        @if (auth()->user()->notices()->whereNull('read_at')->exists())<form method="post" action="{{ route('notices.read') }}">@csrf<button class="plain">{{ __('Mark all as read') }}</button></form>@endif
        @include('parts.notices')
        {{ $notices->links('pagination') }}
    </section>
@endsection
