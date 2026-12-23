<ul class="feed">
    @forelse ($notices as $notice)
        <li><a @class(['new' => ! $notice->read_at]) href="{{ route('notices.open', $notice) }}">{{ $notice->title() }}</a>
            @if ($notice->body)<q><bdi>{{ \App\Support\Phrase::show($notice->body) }}</bdi></q>@endif
            <div class="when"><bdi>{{ $notice->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></div></li>
    @empty
        <li class="muted">{{ __('Nothing here.') }}</li>
    @endforelse
</ul>
