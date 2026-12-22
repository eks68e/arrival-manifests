@extends('layout')
@section('title', __('Decisions'))
@section('content')
    <h1>{{ __('Decisions') }}</h1>
    <p class="muted">{{ __('Who decided what, when and why. Nothing here can be changed or deleted.') }}</p>
    <section class="scroll">@include('parts.decisions')</section>
    {{ $decisions->links('pagination') }}
@endsection
