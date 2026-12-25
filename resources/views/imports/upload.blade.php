@extends('layout')
@section('title', __('Your file is being imported'))
@section('content')
    <h1>{{ __('Your file is being imported') }}</h1>
    <section role="status">
        <p><b><bdi>{{ $upload->filename }}</bdi></b></p>
        <p>{{ $upload->status === \App\Models\Upload::WAITING ? __('The file arrived. Reading starts in a moment.') : __('The system reads the file, checks every row and compares it with the other lists.') }}</p>
        <div class="working" aria-hidden="true"><i></i></div>
        <p class="muted">{{ __('This page continues by itself. You can also go on working: you get a notice when it is finished.') }}</p>
        <a class="button plain" href="{{ route('uploads.show', $upload) }}">{{ __('Look again') }}</a>
    </section>
    <script>setTimeout(() => location.reload(), 1500)</script>
@endsection
