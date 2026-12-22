@extends('layout')
@section('title', __('Audit log'))
@section('content')
    <h1>{{ __('Audit log') }}</h1>
    <p class="muted">{{ __('Every record in the current lists: each value as the office sent it, the value after cleaning, what happened to it and why.') }}</p>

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
        <p>{{ __('Found: :count', ['count' => $records->total()]) }} - <a href="{{ route('audit.export', array_filter($filters)) }}">{{ __('Download these records as Excel') }}</a></p>
    </section>

    @foreach ($records as $record)
        <section class="scroll">
            <h2><a href="{{ route('records.show', $record) }}"><bdi>{{ $record->name ?? __('No name') }}</bdi></a> <span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></h2>
            <p class="muted">{{ __($record->office->name) }} - {{ \App\Support\SourceRef::label($record->source_ref) }}</p>
            <p><strong>{{ __('Why') }}:</strong> {{ $audit->why($record) }}</p>
            <table class="audit">
                <tr><th>{{ __('Value') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th><th>{{ __('What happened') }}</th><th>{{ __('Reason') }}</th></tr>
                @foreach ($audit->lines($record) as $line)
                    <tr>
                        <th>{{ $line->label }}</th>
                        <td><bdi class="short">{{ $line->before ?? __('empty') }}</bdi></td>
                        <td><bdi class="short">{{ $line->after ?? __('empty') }}</bdi></td>
                        <td><span class="tag {{ $line->outcome->value }}">{{ $line->outcome->label() }}</span></td>
                        <td>{{ implode(__('; '), $line->reasons) }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    @endforeach

    @if ($records->isEmpty())<section>{{ __('No records match.') }}</section>@endif
    {{ $records->links('pagination') }}
@endsection
