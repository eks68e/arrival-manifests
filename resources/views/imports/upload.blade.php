@extends('layout')
@section('title', __('Your file is being imported'))
@section('content')
    <h1>{{ __('Your file is being imported') }}</h1>
    <section role="status">
        <p><b><bdi>{{ $upload->filename }}</bdi></b></p>
        <p>{{ $upload->status === \App\Models\Upload::WAITING ? __('The file arrived. Reading starts in a moment.') : __('The system reads the file, checks every row and compares it with the other lists.') }}</p>
        <div class="working" aria-hidden="true"><i></i></div>
        <p class="muted">{{ __('This page continues by itself. You can also go on working: you get a notice when it is finished.') }}</p>
        @if ($isLate)
            <form method="post" action="{{ route('uploads.now', $upload) }}">@csrf
                <p>{{ __('This is taking longer than usual. You can start it yourself. The page then stays busy until the file is finished.') }}</p>
                <button>{{ __('Start now') }}</button></form>
        @endif
        <a class="button plain" href="{{ route('uploads.show', $upload) }}">{{ __('Look again') }}</a>
    </section>
    <script nonce="{{ $nonce }}">
        // Ask only for the state, and load the page again when it is another one.
        const wait = setInterval(async () => {
            const answer = await fetch(@json(route('uploads.status', $upload)), { headers: { Accept: 'application/json' } }).catch(() => null);
            if (answer?.status === 401 || (answer?.ok && (await answer.json()).status !== @json($upload->status))) { clearInterval(wait); location.reload(); }
        }, 1500);
        @if ($upload->status === \App\Models\Upload::WAITING && ! $isLate) setTimeout(() => location.reload(), 21000); @endif
    </script>
@endsection
