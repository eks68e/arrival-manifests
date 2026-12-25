@extends('layout')
@section('title', __('Office lists'))
@section('content')
    <h1>{{ __('Office lists') }}</h1>
    @can('upload', \App\Models\ManifestImport::class)
        <section>
            <h2>{{ __('Upload a file') }}: {{ __(auth()->user()->office->name) }}</h2>
            @if ($onItsWay)
                <p>{{ __('This file is still being imported:') }} @if ($onItsWay->user_id === auth()->id())<a href="{{ route('uploads.show', $onItsWay) }}"><bdi>{{ $onItsWay->filename }}</bdi></a>@else<bdi>{{ $onItsWay->filename }}</bdi>@endif</p>
            @elseif ($uploadBlocked)
                <p>{{ __('This list cannot be changed now. Its stage is: :stage.', ['stage' => $uploadBlocked->label()]) }}</p>
            @else
                <p class="muted">{{ __('A new file replaces the whole current list of your office, so it must contain all of its pilgrims.') }}</p>
                <form class="row" method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="drop">@include('parts.icon', ['name' => 'upload'])
                        <label for="file">{{ __('File (CSV or JSON)') }}</label>
                        <input id="file" type="file" name="file" accept=".csv,.txt,.json" required>
                    </div>
                    @if ($hasManualWork)<label class="choice"><input type="checkbox" name="replace" value="1"> {{ __('Replace the corrections people made in the current list') }}</label>@endif
                    <button>{{ __('Import file') }}</button>
                </form>
                @if ($own)<p class="current-file">{{ __('Current file') }}: <a href="{{ route('imports.show', $own) }}"><bdi>{{ $own->filename }}</bdi></a></p>
                    @include('parts.delete-file', ['list' => $own])@endif
            @endif
        </section>
    @endcan

    <section class="scroll">
        <h2>{{ __('Current lists') }}</h2>
        <table>
            <tr><th>{{ __('Office') }}</th><th>{{ __('Approval') }}</th><th class="n">{{ __('Records') }}</th>@foreach ($statuses as $status)<th class="n">{{ $status->label() }}</th>@endforeach<th></th></tr>
            @foreach ($offices as $office)
                @php($import = $office->currentImport)
                <tr>
                    <td>{{ __($office->name) }}</td>
                    @if ($import)
                        <td><span class="tag stage {{ $import->stage->value }}">{{ $import->stage->label() }}</span></td>
                        <td class="n">{{ collect($statuses)->sum(fn ($s) => $import->{$s->value.'_count'}) }}</td>
                        @foreach ($statuses as $status)<td class="n">{{ $import->{$status->value.'_count'} }}</td>@endforeach
                        <td><a href="{{ route('imports.show', $import) }}">{{ __('Open list') }}</a></td>
                    @else
                        <td colspan="{{ count($statuses) + 3 }}" class="muted">{{ __('No file yet') }}</td>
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
                        <td><bdi>{{ $import->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></td>
                        <td>{{ $import->office->code }}</td>
                        <td><a href="{{ route('imports.show', $import) }}"><bdi>{{ $import->filename }}</bdi></a></td>
                        <td class="n">{{ $import->records_count }}</td>
                        <td class="muted">{{ $import->is_current ? __('Current') : $import->endedAs() }}</td>
                    </tr>
                @endforeach
            </table>
        </section>
    @endif
@endsection
