@extends('layout')
@section('title', $import->office->name)
@section('content')
    <h1>{{ $import->office->name }}</h1>
    <p class="muted">{{ $import->filename }}, received {{ $import->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }} Makkah time</p>
    @unless ($import->is_current)<div class="notice bad">A newer file replaced this list. It is kept for the record.</div>@endunless

    <section class="scroll">
        <h2>{{ $import->records_count }} records arrived</h2>
        <table>
            <tr>@foreach ($statuses as $status)<th>{{ $status->label() }}</th>@endforeach</tr>
            <tr>@foreach ($statuses as $status)<td><a href="{{ route('imports.show', [$import, 'status' => $status->value]) }}#records">{{ $import->{$status->value.'_count'} }}</a></td>@endforeach</tr>
        </table>
        @if ($import->declared_total !== null)
            <p>The office's own total is {{ $import->declared_total }}{{ $import->declared_total === $import->records_count ? ', which matches.' : ". This does not match the {$import->records_count} records we read." }}</p>
        @endif
        @if ($import->people_summary)
            <p>Confirmed pilgrims when this file was imported: {{ $import->people_summary['added'] }} added, {{ $import->people_summary['updated'] }} updated, {{ $import->people_summary['removed'] }} removed, {{ $import->people_summary['unchanged'] }} unchanged.</p>
        @endif
        @if ($import->skipped_lines)
            <details><summary>{{ count($import->skipped_lines) }} lines are not people</summary>
                <ul>@foreach ($import->skipped_lines as $line)<li>Line {{ $line['line'] }}: {{ $line['reason'] }}</li>@endforeach</ul>
            </details>
        @endif
    </section>

    <div class="two">
        <section>
            <h2>Waiting or refused, and why</h2>
            <table>
                <tr><th>Problem</th><th>Who settles it</th><th class="n">Records</th></tr>
                @forelse ($issues as $issue)
                    <tr><td><a href="{{ route('imports.show', [$import, 'issue' => $issue->code->value]) }}#records">{{ $issue->code->label() }}</a></td><td>{{ $issue->code->whoSettles() }}</td><td class="n">{{ $issue->total }}</td></tr>
                @empty
                    <tr><td colspan="3">No problems</td></tr>
                @endforelse
            </table>
        </section>
        <section>
            <h2>Fixed by the system, and how</h2>
            <table>
                <tr><th>Fix</th><th class="n">Times</th></tr>
                @forelse ($fixes as $fix)
                    <tr><td>{{ $fix->reason }}</td><td class="n">{{ $fix->total }}</td></tr>
                @empty
                    <tr><td colspan="2">No fixes</td></tr>
                @endforelse
            </table>
            <p class="muted">This includes fixes on rows that are repeated, waiting or refused. Changes of format only, such as "Male" to "M", are on each record's page.</p>
        </section>
    </div>

    @if ($groups)
        <section class="scroll">
            <h2>Groups</h2>
            <table>
                <tr><th>Group</th><th>Flight</th><th>Arrival (Makkah time)</th><th class="n">Places</th><th class="n">Confirmed</th><th class="n">Waiting</th></tr>
                @foreach ($groups as $group)
                    <tr><td>{{ $group->code }}</td><td>{{ $group->flight_no }}</td><td>{{ $group->arrival() }}</td><td class="n">{{ $group->capacity }}</td><td class="n">{{ $group->confirmed }}</td><td class="n">{{ $group->waiting }}</td></tr>
                @endforeach
            </table>
        </section>
    @endif

    <section class="scroll" id="records">
        <h2>Records</h2>
        <form class="row" method="get" action="#records">
            <div><label for="status">State</label>
                <select id="status" name="status"><option value="">All</option>
                    @foreach ($statuses as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select></div>
            <div><label for="issue">Problem</label>
                <select id="issue" name="issue"><option value="">All</option>
                    @foreach ($issues as $issue)<option value="{{ $issue->code->value }}" @selected(($filters['issue'] ?? '') === $issue->code->value)>{{ $issue->code->label() }}</option>@endforeach
                </select></div>
            <div><label for="q">Name or passport</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}"></div>
            <button>Show</button>
            <a href="{{ route('imports.show', $import) }}#records">Clear</a>
        </form>
        <p class="muted">{{ $records->total() }} found</p>
        <table>
            <tr><th>In file</th><th>Passport</th><th>Name</th><th>Group</th><th>State</th><th>Why</th></tr>
            @forelse ($records as $record)
                <tr>
                    <td><a href="{{ route('records.show', $record) }}">{{ $record->source_ref }}</a></td>
                    <td>{{ $record->passport_no ?? '-' }}</td>
                    <td>{{ $record->name ?? '-' }}</td>
                    <td>{{ $record->group?->code ?? '-' }}</td>
                    <td><span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></td>
                    <td>
                        @if ($record->duplicateOf)
                            Same person as {{ $record->duplicateOf->source_ref }}
                        @elseif ($record->issues->isNotEmpty())
                            {{ $record->issues->map(fn ($i) => $i->code->label())->join('; ') }}
                        @else
                            {{ $record->changes->where('kind', 'correction')->pluck('reason')->join('; ') }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">No records match.</td></tr>
            @endforelse
        </table>
        {{ $records->fragment('records')->links('pagination') }}
    </section>
@endsection
