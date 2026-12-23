{{-- Decisions as a short list of news. --}}
<ul class="feed">
    @forelse ($decisions as $decision)
        <li><bdi>{{ \App\Support\Phrase::show($decision->user_name) }}</bdi>: {{ $decision->action->label() }}
            @if ($withOffice ?? false) @if ($decision->office)- {{ __($decision->office->name) }}@endif @endif
            @if ($decision->record)- <a href="{{ route('records.show', $decision->record) }}"><bdi>{{ $decision->record->name ?? \App\Support\SourceRef::label($decision->record->source_ref) }}</bdi></a>@endif
            @if ($decision->reason)<q><bdi>{{ \App\Support\Phrase::show($decision->reason) }}</bdi></q>@endif
            <div class="when"><bdi>{{ $decision->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></div></li>
    @empty
        <li class="muted">{{ __('No decisions yet.') }}</li>
    @endforelse
</ul>
