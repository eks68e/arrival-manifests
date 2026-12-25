@extends('layout')
@section('title', __($import->office->name))
@section('content')
    <h1>{{ __($import->office->name) }}</h1>
    <p class="muted"><bdi>{{ $import->filename }}</bdi> - {{ __('Received (Makkah time)') }}: <bdi>{{ $import->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></p>
    @unless ($import->is_current)<div class="notice bad">{{ $import->withdrawn_at ? __('This file was deleted. It is kept for the record, and its people count nowhere.') : __('A newer file replaced this list. It is kept for the record.') }}</div>@endunless
    @if ($import->is_current) @include('imports.stage') @endif
    @if ($mayDelete)<section>@include('parts.delete-file', ['list' => $import])</section>@endif

    <section class="scroll">
        <h2>{{ __('Records that arrived: :count', ['count' => $import->arrived_count]) }}</h2>
        <table>
            <thead><tr>@foreach ($statuses as $status)<th scope="col">{{ $status->label() }}</th>@endforeach</tr></thead>
            <tr>@foreach ($statuses as $status)<td><a href="{{ route('imports.show', [$import, 'status' => $status->value]) }}#records">{{ $import->{$status->value.'_count'} }}</a></td>@endforeach</tr>
        </table>
        @if ($import->added_count)<p>{{ __('Added by hand afterwards: :count.', ['count' => $import->added_count]) }}</p>@endif
        @if ($import->declared_total !== null)
            <p>{{ $import->declared_total === $import->arrived_count
                ? __('The total written in the file is :total, which matches.', ['total' => $import->declared_total])
                : __('The total written in the file is :total. This does not match the :count records we read.', ['total' => $import->declared_total, 'count' => $import->arrived_count]) }}</p>
        @endif
        @if ($check = $import->second_check)
            <p class="notice ok">{{ __('Second check: separate code read the file again and compared :values values of :records people with what was saved. No differences.', ['values' => number_format($check['values']), 'records' => $check['records']]) }}@if ($check['unproven']) {{ __(':count values could not be told by the second check. Look at them yourself.', ['count' => $check['unproven']]) }}@endif</p>
        @endif
        @if ($import->people_summary)
            <p>{{ __('Confirmed pilgrims when this file was imported: :added added, :updated updated, :removed removed, :unchanged unchanged.', $import->people_summary) }}</p>
        @endif
        @if ($import->skipped_lines)
            <details><summary>{{ __('Lines that are not people: :count', ['count' => count($import->skipped_lines)]) }}</summary>
                <ul>@foreach ($import->skipped_lines as $line)<li>{{ __('Line :number', ['number' => $line['line']]) }}: {{ __($line['reason'], $line['params'] ?? []) }}</li>@endforeach</ul>
            </details>
        @endif
    </section>

    <div class="two">
        <section>
            <h2>{{ __('Waiting or refused, and why') }}</h2>
            <table>
                <thead><tr><th scope="col">{{ __('Problem') }}</th><th scope="col">{{ __('Who settles it') }}</th><th scope="col" class="n">{{ __('Records') }}</th></tr></thead>
                @forelse ($issues as $issue)
                    <tr><td><a href="{{ route('imports.show', [$import, 'issue' => $issue->code->value]) }}#records">{{ $issue->code->label() }}</a></td><td>{{ $issue->code->whoSettles() }}</td><td class="n">{{ $issue->total }}</td></tr>
                @empty
                    <tr><td colspan="3">{{ __('No problems') }}</td></tr>
                @endforelse
            </table>
        </section>
        <section>
            <h2>{{ __('Fixed by the system, and how') }}</h2>
            <table>
                <thead><tr><th scope="col">{{ __('Fix') }}</th><th scope="col" class="n">{{ __('Times') }}</th></tr></thead>
                @forelse ($fixes as $fix)
                    <tr><td>{{ __($fix->reason) }}</td><td class="n">{{ $fix->total }}</td></tr>
                @empty
                    <tr><td colspan="2">{{ __('No fixes') }}</td></tr>
                @endforelse
            </table>
            <p class="muted">{{ __('This includes fixes on rows that are repeated, waiting or refused. Changes of format only, such as "Male" to "M", are on the page of each record.') }}</p>
        </section>
    </div>

    @if ($groups)
        <section class="scroll">
            <h2>{{ __('Groups') }}</h2>
            <table>
                <thead><tr><th scope="col">{{ __('Group') }}</th><th scope="col">{{ __('Flight') }}</th><th scope="col">{{ __('Arrival (Makkah time)') }}</th><th scope="col" class="n">{{ __('Places') }}</th><th scope="col" class="n">{{ __('Confirmed') }}</th><th scope="col" class="n">{{ __('Waiting') }}</th></tr></thead>
                @foreach ($groups as $group)
                    <tr><td>{{ $group->code }}</td><td>{{ $group->flight_no }}</td><td><bdi>{{ $group->arrival() }}</bdi></td><td class="n">{{ $group->capacity }}</td><td class="n">{{ $group->confirmed }}</td><td class="n">{{ $group->waiting }}</td></tr>
                @endforeach
            </table>
        </section>
    @endif

    <section class="scroll" id="records">
        <h2>{{ __('Records') }}</h2>
        <form class="row" method="get" action="#records">
            <div><label for="status">{{ __('State') }}</label>
                <select id="status" name="status"><option value="">{{ __('All') }}</option>
                    @foreach ($statuses as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select></div>
            <div><label for="issue">{{ __('Problem') }}</label>
                <select id="issue" name="issue"><option value="">{{ __('All') }}</option>
                    @foreach ($issues as $issue)<option value="{{ $issue->code->value }}" @selected(($filters['issue'] ?? '') === $issue->code->value)>{{ $issue->code->label() }}</option>@endforeach
                </select></div>
            <div><label for="q">{{ __('Name or passport') }}</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <button>{{ __('Show') }}</button>
            <a href="{{ route('imports.show', $import) }}#records">{{ __('Clear') }}</a>
        </form>
        <p class="muted">{{ __('Found: :count', ['count' => $records->total()]) }}</p>
        <table>
            <thead><tr><th scope="col">{{ __('In file') }}</th><th scope="col">{{ __('Passport') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Group') }}</th><th scope="col">{{ __('State') }}</th><th scope="col">{{ __('Why') }}</th></tr></thead>
            @forelse ($records as $record)
                <tr>
                    <td><a href="{{ route('records.show', $record) }}">{{ \App\Support\SourceRef::label($record->source_ref) }}</a></td>
                    <td>{{ $record->passport_no ?? '-' }}</td>
                    <td>{{ $record->name ?? '-' }}</td>
                    <td>{{ $record->group?->code ?? '-' }}</td>
                    <td><span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></td>
                    <td>
                        @if ($record->duplicateOf)
                            {{ __('Same person as :row', ['row' => \App\Support\SourceRef::label($record->duplicateOf->source_ref)]) }}
                        @elseif ($record->status === \App\Enums\RecordStatus::Removed)
                            <bdi>{{ $record->removed_reason }}</bdi>
                        @elseif ($record->issues->isNotEmpty())
                            {{ $record->issues->map(fn ($i) => $i->code->label())->join(__('; ')) }}
                        @else
                            {{ $record->changes->where('kind', '!=', 'format')->map(fn ($c) => \App\Support\Phrase::show($c->reason))->unique()->join(__('; ')) }}
                            @if ($record->passportWarning())<br><span class="tag waiting">{{ __('Warning') }}</span> {{ __('Passport expires soon after arrival') }}@endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">{{ __('No records match.') }}</td></tr>
            @endforelse
        </table>
        {{ $records->fragment('records')->links('pagination') }}
    </section>

    <section class="scroll"><h2>{{ __('Latest decisions on this list') }}</h2>@include('parts.decisions')</section>
@endsection
