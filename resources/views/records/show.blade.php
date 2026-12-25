@extends('layout')
@section('title', $record->name ?? \App\Support\SourceRef::label($record->source_ref))
@section('content')
    @php
        $fields = [
            'passport_no' => __('Passport'), 'passport_expires' => __('Passport expiry'), 'name' => __('Name'), 'name_ar' => __('Arabic name'),
            'sex' => __('Sex'), 'birth_date' => __('Birth date'), 'nationality' => __('Nationality'), 'mobile' => __('Mobile (optional)'),
            'group' => __('Group'), 'flight' => __('Flight'), 'arrival' => __('Arrival (Makkah time)'),
        ];
        $values = array_combine($fields, [
            $record->passport_no, $record->passport_expires, $record->name, $record->name_ar,
            $record->sex, $record->birth_date, $record->nationality, $record->mobile,
            $record->group?->code, $record->group?->flight_no, $record->group?->arrival(),
        ]);
    @endphp
    @php
        $isArabic = app()->getLocale() === 'ar';
        $title = ($isArabic ? $record->name_ar : null) ?? $record->name ?? $record->name_ar;
        $other = $title === $record->name ? $record->name_ar : $record->name;
        $initials = collect(preg_split('/\s+/u', trim((string) $title)))->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->join(' ');
        $needsField = $record->issues->contains(fn ($issue) => $issue->code->field() !== null);
    @endphp
    <div class="walk"><a href="{{ route('imports.show', $record->import) }}">{{ __('Back to :office', ['office' => __($record->import->office->name)]) }}</a><span class="push"></span>
        @if ($record->import->is_current && $waiting['total'])
            <span class="muted">{{ $waiting['place'] ? __('Waiting: :place of :total', ['place' => $waiting['place'], 'total' => $waiting['total']]) : __('People waiting: :count.', ['count' => $waiting['total']]) }}</span>
            @if ($waiting['previous'])<a class="button plain" href="{{ route('records.show', $waiting['previous']) }}">{{ __('Previous') }}</a>@endif
            @if ($waiting['next'])<a class="button plain" href="{{ route('records.show', $waiting['next']) }}">{{ __('Next') }}</a>@endif
        @endif</div>
    <section class="person">
        <span class="face" aria-hidden="true">{{ $initials ?: '?' }}</span>
        <div><h1><bdi>{{ $title ?? __('No name') }}</bdi> <span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></h1>
            <p class="muted">@if ($other)<bdi>{{ $other }}</bdi> - @endif{{ \App\Support\SourceRef::label($record->source_ref) }}@unless ($record->is_added) - <bdi>{{ $record->import->filename }}</bdi>@endunless</p></div>
        @if ($record->group)<dl class="trip"><div><dt>{{ __('Flight') }}</dt><dd><a href="{{ route('flights.show', $record->group) }}"><bdi>{{ $record->group->flight_no }}</bdi></a></dd></div><div><dt>{{ __('Group') }}</dt><dd><bdi>{{ $record->group->code }}</bdi></dd></div><div><dt>{{ __('Arrival (Makkah time)') }}</dt><dd><bdi>{{ $record->group->arrival() }}</bdi></dd></div></dl>@endif
    </section>

    @if ($record->status === \App\Enums\RecordStatus::Removed)
        <section><h2>{{ __('Taken off the list') }}</h2><bdi>{{ $record->removed_reason }}</bdi></section>
    @elseif ($record->duplicateOf)
        <section><h2>{{ __('Repeated row') }}</h2>{{ __('This is the same person as the row below, so it is not counted again.') }} <a href="{{ route('records.show', $record->duplicateOf) }}">{{ \App\Support\SourceRef::label($record->duplicateOf->source_ref) }}</a></section>
    @elseif ($record->issues->isNotEmpty())
        <section @class(['ask', 'stop' => $record->status === \App\Enums\RecordStatus::Refused])>
            @include('parts.icon', ['name' => 'alert'])
            <div>@foreach ($record->issues as $issue)<div><b>{{ $issue->code->label() }}</b> {{ $issue->message() }}@if ($issue->code === \App\Enums\IssueCode::GroupOverCapacity && $record->group) <a href="{{ route('flights.show', $record->group) }}#places">{{ __('Places on this flight') }}</a>@endif
                <small>{{ __('Who settles it') }}: {{ $issue->code->whoSettles() }}</small></div>@endforeach</div>
            @if ($needsField)<button type="button" data-jump hidden>{{ __('Go to the value') }}</button>@endif
        </section>
    @endif
    @if ($warning = $record->passportWarning())
        <section><h2>{{ __('Passport expires soon after arrival') }} <span class="tag waiting">{{ __('Warning') }}</span></h2>{{ $warning }}</section>
    @endif
    @if ($record->duplicates->isNotEmpty())
        <section><h2>{{ __('Also repeated in the file') }}</h2>@foreach ($record->duplicates as $row)<a href="{{ route('records.show', $row) }}">{{ \App\Support\SourceRef::label($row->source_ref) }}</a> @endforeach</section>
    @endif

    @if ($claim || $canClaim) @include('records.claim') @endif
    @include('records.actions')

    <details class="everything" @unless (auth()->user()->can('correct', $record)) open @endunless><summary>{{ __('All values, as they arrived and now') }}</summary>
    <div class="two">
        <section>
            <h2>{{ $record->is_added ? __('What was typed') : __('What arrived') }}</h2>
            <table>
                @foreach ($record->raw as $column => $value)
                    <tr><th><bdi>{{ $record->is_added ? $fields[$column] : $column }}</bdi></th><td><bdi class="value">{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : ($value ?? 'null') }}</bdi></td></tr>
                @endforeach
            </table>
        </section>
        <section>
            <h2>{{ __('Values now') }}</h2>
            <table>
                @foreach ($values as $label => $value)
                    <tr><th>{{ $label }}</th><td><bdi>{{ $value ?? '-' }}</bdi></td></tr>
                @endforeach
            </table>
        </section>
    </div></details>

    <section class="scroll">
        <h2>{{ __('What changed, and why') }}</h2>
        <table>
            <tr><th>{{ __('Value') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th><th>{{ __('Type') }}</th><th>{{ __('Reason') }}</th></tr>
            @forelse ($record->changes as $change)
                <tr><td>{{ $fields[$change->field] ?? $change->field }}</td><td><bdi class="short">{{ $change->old_value ?? __('empty') }}</bdi></td><td><bdi class="short">{{ $change->new_value ?? __('empty') }}</bdi></td><td>{{ match ($change->kind) { 'manual' => __('Corrected by a person'), 'correction' => __('Fix'), default => __('Format only') } }}</td><td>{{ \App\Support\Phrase::show($change->reason) }}</td></tr>
            @empty
                <tr><td colspan="5">{{ __('Nothing was changed.') }}</td></tr>
            @endforelse
        </table>
    </section>

    <section class="scroll"><h2>{{ __('Decisions about this person') }}</h2>@include('parts.decisions')</section>

    <section class="scroll">
        <h2>{{ __('State history') }}</h2>
        <table>
            <tr><th>{{ __('When (Makkah time)') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th></tr>
            @foreach ($record->statusChanges as $change)
                <tr><td><bdi>{{ $change->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></td><td>{{ $change->from_status?->label() ?? __('New') }}</td><td>{{ $change->to_status->label() }}</td></tr>
            @endforeach
        </table>
    </section>
@endsection
