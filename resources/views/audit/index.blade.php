@extends('layout')
@section('title', __('Audit log'))
@section('content')
    <h1>{{ __('Audit log') }}</h1>
    <p class="muted">{{ __('What was corrected and what a person still has to look at: the value as the office sent it, the value after cleaning, and why.') }} {{ __('Values that did not change are left out. Open a person to see every value.') }}</p>

    <section>
        <form class="row" method="get">
            <div><label for="office">{{ __('Office') }}</label>
                <select id="office" name="office"><option value="">{{ __('All') }}</option>
                    @foreach ($offices as $office)<option value="{{ $office->code }}" @selected(($filters['office'] ?? '') === $office->code)>{{ __($office->name) }}</option>@endforeach
                </select></div>
            <div><label for="status">{{ __('State') }}</label>
                <select id="status" name="status"><option value="">{{ __('All') }}</option>
                    @foreach ($statuses as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select></div>
            <div><label for="kind">{{ __('Type of change') }}</label>
                <select id="kind" name="kind"><option value="">{{ __('All') }}</option>
                    <option value="correction" @selected(($filters['kind'] ?? '') === 'correction')>{{ __('Fix') }}</option>
                    <option value="manual" @selected(($filters['kind'] ?? '') === 'manual')>{{ __('Corrected by a person') }}</option>
                    <option value="format" @selected(($filters['kind'] ?? '') === 'format')>{{ __('Format only') }}</option>
                </select></div>
            <div><label for="field">{{ __('Changed value') }}</label>
                <select id="field" name="field"><option value="">{{ __('All') }}</option>
                    @foreach ($fields as $field => $label)<option value="{{ $field }}" @selected(($filters['field'] ?? '') === $field)>{{ $label }}</option>@endforeach
                </select></div>
            <div><label for="q">{{ __('Name or passport') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <button>{{ __('Show') }}</button>
            <a href="{{ route('audit.index') }}">{{ __('Clear') }}</a>
        </form>
        <p>{{ __('Found: :count', ['count' => $records->total()]) }} - <a href="{{ route('audit.export', array_filter($filters)) }}">{{ $isChosen || ($filters['office'] ?? null) ? __('Download these records as Excel') : __('Download every record as Excel') }}</a></p>
    </section>

    @foreach ($records as $record)
        <section class="scroll">
            <h2><a href="{{ route('records.show', $record) }}"><bdi>{{ $record->name ?? __('No name') }}</bdi></a> <span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></h2>
            <p class="muted">{{ __($record->office->name) }} - {{ \App\Support\SourceRef::label($record->source_ref) }}</p>
            <p><strong>{{ __('Why') }}:</strong> {{ $audit->why($record) }}</p>
            @php($lines = array_filter($audit->lines($record), fn ($line) => $line->outcome->needsReading() || ($withFormat && $line->outcome === \App\Enums\FieldOutcome::Format)))
            @if (! $lines)<p class="muted">{{ __('Nothing was corrected here and nothing needs a review.') }}</p>@else
            <table class="audit">
                <thead><tr><th scope="col">{{ __('Value') }}</th><th scope="col">{{ __('Before') }}</th><th scope="col">{{ __('After') }}</th><th scope="col">{{ __('What happened') }}</th><th scope="col">{{ __('Reason') }}</th></tr></thead>
                @foreach ($lines as $line)
                    <tr>
                        <th scope="row">{{ $line->label }}</th>
                        <td><bdi class="short">{{ $line->before ?? __('empty') }}</bdi></td>
                        <td><bdi class="short">{{ $line->after ?? __('empty') }}</bdi></td>
                        <td><span class="tag {{ $line->outcome->value }}">{{ $line->outcome->label() }}</span></td>
                        <td>{{ implode(__('; '), $line->reasons) }}</td>
                    </tr>
                @endforeach
            </table>
            @endif
        </section>
    @endforeach

    @if ($records->isEmpty())<section>{{ __('No records match.') }}</section>@endif
    {{ $records->links('pagination') }}
@endsection
