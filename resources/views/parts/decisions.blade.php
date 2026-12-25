<table>
    <thead><tr><th scope="col">{{ __('When (Makkah time)') }}</th><th scope="col">{{ __('Who') }}</th><th scope="col">{{ __('Decision') }}</th><th scope="col">{{ __('Details') }}</th><th scope="col">{{ __('Reason') }}</th></tr></thead>
    @forelse ($decisions as $decision)
        <tr>
            <td><bdi class="short">{{ $decision->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></td>
            <td><bdi>{{ \App\Support\Phrase::show($decision->user_name) }}</bdi><br><span class="muted">{{ $decision->user_role?->label() }}</span></td>
            <td>{{ $decision->action->label() }}@if ($decision->office)<br><span class="muted">{{ __($decision->office->name) }}</span>@endif</td>
            <td>
                @if ($decision->record)<a href="{{ route('records.show', $decision->record) }}"><bdi>{{ $decision->record->name ?? \App\Support\SourceRef::label($decision->record->source_ref) }}</bdi></a><br>@endif
                @foreach ($decision->explained() as $detail)
                    <div>{{ $detail['label'] }}: @if ($detail['old'] !== null && $detail['old'] !== '')<bdi class="old">{{ $detail['old'] }}</bdi> @endif<bdi>{{ $detail['new'] ?: __('empty') }}</bdi></div>
                @endforeach
            </td>
            <td>{{ \App\Support\Phrase::show($decision->reason) ?: '-' }}</td>
        </tr>
    @empty
        <tr><td colspan="5">{{ __('No decisions yet.') }}</td></tr>
    @endforelse
</table>
