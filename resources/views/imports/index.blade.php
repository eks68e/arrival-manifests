@extends('layout')
@section('title', 'Office lists')
@section('content')
    <h1>Office lists</h1>
    <p class="muted">Upload the file an office sent. A new file replaces that office's current list, so it must contain all of its pilgrims.</p>

    <section>
        <h2>Upload a file</h2>
        <form class="row" method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data">
            @csrf
            <div>
                <label for="office_id">Office</label>
                <select id="office_id" name="office_id" required>
                    <option value="">Choose an office</option>
                    @foreach ($offices as $office)
                        <option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ $office->name }} ({{ $office->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="file">File (CSV or JSON)</label>
                <input id="file" type="file" name="file" accept=".csv,.txt,.json" required>
            </div>
            <button>Import file</button>
        </form>
        @if ($offices->isEmpty())<p>No offices are loaded. Run <code>php artisan migrate --seed</code>.</p>@endif
    </section>

    <section class="scroll">
        <h2>Current lists</h2>
        <table>
            <tr><th>Office</th><th class="n">Records</th>@foreach ($statuses as $status)<th class="n">{{ $status->label() }}</th>@endforeach<th></th></tr>
            @foreach ($offices as $office)
                @php($import = $office->currentImport)
                <tr>
                    <td>{{ $office->name }}</td>
                    @if ($import)
                        <td class="n">{{ collect($statuses)->sum(fn ($s) => $import->{$s->value.'_count'}) }}</td>
                        @foreach ($statuses as $status)<td class="n">{{ $import->{$status->value.'_count'} }}</td>@endforeach
                        <td><a href="{{ route('imports.show', $import) }}">Open list</a></td>
                    @else
                        <td colspan="{{ count($statuses) + 2 }}" class="muted">No file yet</td>
                    @endif
                </tr>
            @endforeach
        </table>
    </section>

    @if ($history->isNotEmpty())
        <section class="scroll">
            <h2>Files received</h2>
            <table>
                <tr><th>Received (Makkah time)</th><th>Office</th><th>File</th><th class="n">Records</th><th></th></tr>
                @foreach ($history as $import)
                    <tr>
                        <td>{{ $import->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</td>
                        <td>{{ $import->office->code }}</td>
                        <td><a href="{{ route('imports.show', $import) }}">{{ $import->filename }}</a></td>
                        <td class="n">{{ $import->records_count }}</td>
                        <td class="muted">{{ $import->is_current ? 'Current' : 'Replaced' }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    @endif
@endsection
