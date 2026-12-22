@extends('layout')
@section('title', $record->name ?? $record->source_ref)
@section('content')
    <p><a href="{{ route('imports.show', $record->import) }}">Back to {{ $record->import->office->name }}</a></p>
    <h1>{{ $record->name ?? 'No name' }} <span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></h1>
    <p class="muted">{{ $record->source_ref }} in {{ $record->import->filename }}</p>

    @if ($record->duplicateOf)
        <section><h2>Repeated row</h2>This is the same person as <a href="{{ route('records.show', $record->duplicateOf) }}">{{ $record->duplicateOf->source_ref }}</a>, so it is not counted again.</section>
    @elseif ($record->issues->isNotEmpty())
        <section class="scroll">
            <h2>What needs attention</h2>
            <table>
                <tr><th>Problem</th><th>Details</th><th>Who settles it</th></tr>
                @foreach ($record->issues as $issue)<tr><td>{{ $issue->code->label() }}</td><td>{{ $issue->detail }}</td><td>{{ $issue->code->whoSettles() }}</td></tr>@endforeach
            </table>
        </section>
    @endif
    @if ($record->duplicates->isNotEmpty())
        <section><h2>Also repeated in the file</h2>@foreach ($record->duplicates as $row)<a href="{{ route('records.show', $row) }}">{{ $row->source_ref }}</a> @endforeach</section>
    @endif

    <div class="two">
        <section>
            <h2>What arrived</h2>
            <table>
                @foreach ($record->raw as $column => $value)
                    <tr><th>{{ $column }}</th><td class="value" dir="auto">{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : ($value ?? 'null') }}</td></tr>
                @endforeach
            </table>
        </section>
        <section>
            <h2>What the system made of it</h2>
            <table>
                @foreach ([
                    'Passport' => $record->passport_no, 'Passport expiry' => $record->passport_expires, 'Name' => $record->name, 'Arabic name' => $record->name_ar,
                    'Sex' => $record->sex, 'Birth date' => $record->birth_date, 'Nationality' => $record->nationality, 'Mobile (optional)' => $record->mobile,
                    'Group' => $record->group?->code, 'Flight' => $record->group?->flight_no, 'Arrival (Makkah time)' => $record->group?->arrival(),
                ] as $label => $value)
                    <tr><th>{{ $label }}</th><td dir="auto">{{ $value ?? '-' }}</td></tr>
                @endforeach
            </table>
        </section>
    </div>

    <section class="scroll">
        <h2>What changed, and why</h2>
        <table>
            <tr><th>Value</th><th>Before</th><th>After</th><th>Type</th><th>Reason</th></tr>
            @forelse ($record->changes as $change)
                <tr><td>{{ str_replace('_', ' ', ucfirst($change->field)) }}</td><td class="value">{{ $change->old_value ?? 'empty' }}</td><td class="value">{{ $change->new_value ?? 'empty' }}</td><td>{{ $change->kind === 'correction' ? 'Fix' : 'Format only' }}</td><td>{{ $change->reason }}</td></tr>
            @empty
                <tr><td colspan="5">Nothing was changed.</td></tr>
            @endforelse
        </table>
    </section>

    <section class="scroll">
        <h2>State history</h2>
        <table>
            <tr><th>When (Makkah time)</th><th>From</th><th>To</th></tr>
            @foreach ($record->statusChanges as $change)
                <tr><td>{{ $change->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</td><td>{{ $change->from_status?->label() ?? 'New' }}</td><td>{{ $change->to_status->label() }}</td></tr>
            @endforeach
        </table>
    </section>
@endsection
