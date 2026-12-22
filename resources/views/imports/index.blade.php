@extends('layout')
@section('title', __('Office lists'))
@section('content')
    <h1>{{ __('Office lists') }}</h1>
    <p class="muted">{{ __('Upload the file an office sent. A new file replaces the whole current list of that office, so it must contain all of its pilgrims.') }}</p>

    <section>
        <h2>{{ __('Upload a file') }}</h2>
        <form class="row" method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data">
            @csrf
            <div>
                <label for="office_id">{{ __('Office') }}</label>
                <select id="office_id" name="office_id" required>
                    <option value="">{{ __('Choose an office') }}</option>
                    @foreach ($offices as $office)
                        <option value="{{ $office->id }}" @selected(old('office_id') == $office->id)>{{ __($office->name) }} ({{ $office->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="file">{{ __('File (CSV or JSON)') }}</label>
                <input id="file" type="file" name="file" accept=".csv,.txt,.json" required>
            </div>
            <button>{{ __('Import file') }}</button>
        </form>
        @if ($offices->isEmpty())<p>{{ __('No offices are loaded. Run this command:') }} <code dir="ltr">php artisan migrate --seed</code></p>@endif
    </section>

    <section class="scroll">
        <h2>{{ __('Current lists') }}</h2>
        <table>
            <tr><th>{{ __('Office') }}</th><th class="n">{{ __('Records') }}</th>@foreach ($statuses as $status)<th class="n">{{ $status->label() }}</th>@endforeach<th></th></tr>
            @foreach ($offices as $office)
                @php($import = $office->currentImport)
                <tr>
                    <td>{{ __($office->name) }}</td>
                    @if ($import)
                        <td class="n">{{ collect($statuses)->sum(fn ($s) => $import->{$s->value.'_count'}) }}</td>
                        @foreach ($statuses as $status)<td class="n">{{ $import->{$status->value.'_count'} }}</td>@endforeach
                        <td><a href="{{ route('imports.show', $import) }}">{{ __('Open list') }}</a></td>
                    @else
                        <td colspan="{{ count($statuses) + 2 }}" class="muted">{{ __('No file yet') }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    </section>

    @if ($history->isNotEmpty())
        <section class="scroll">
            <h2>{{ __('Files received') }}</h2>
            <table>
                <tr><th>{{ __('Received (Makkah time)') }}</th><th>{{ __('Office') }}</th><th>{{ __('File') }}</th><th class="n">{{ __('Records') }}</th><th></th></tr>
                @foreach ($history as $import)
                    <tr>
                        <td>{{ $import->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</td>
                        <td>{{ $import->office->code }}</td>
                        <td><a href="{{ route('imports.show', $import) }}"><bdi>{{ $import->filename }}</bdi></a></td>
                        <td class="n">{{ $import->records_count }}</td>
                        <td class="muted">{{ $import->is_current ? __('Current') : __('Replaced') }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    @endif
@endsection
