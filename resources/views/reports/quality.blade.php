@extends('layout')
@use('App\Enums\RecordStatus')
@use('App\Reports\QualityReport')
@section('title', __('Data quality'))
@php($fields = \App\Audit\RecordAudit::fields())
@section('content')
    <div class="head"><h1>{{ __('Data quality') }}</h1>@include('reports.downloads', ['route' => 'reports.quality.download'])</div>
    <p class="muted">{{ __('For each office, from the last file it sent: what was changed, what waits for a person and what was refused. Row numbers are those of the file as it was sent.') }}</p>
    @if ($reports->count() > 1)
        <p class="muted">{{ __('Click an office to see its details.') }}</p>
        <nav class="office-cards" aria-label="{{ __('Offices') }}">
            @foreach ($reports as $report)
                @php($isOpen = $chosen === $report)
                <a class="office-card" @if ($isOpen) aria-current="true" @endif href="{{ $isOpen ? route('reports.quality') : route('reports.quality', ['office' => $report->office->code]).'#details' }}">
                    <span class="name">{{ __($report->office->name) }}</span>
                    @if ($report->list)
                        <span class="muted">{{ __('Records in the file: :count.', ['count' => array_sum($report->onArrival)]) }}</span>
                        <span class="split" aria-hidden="true">@foreach (array_filter($report->now) as $state => $total)<i class="c-{{ $state }}" style="flex: {{ $total }}"></i>@endforeach</span>
                        <span class="card-counts">@foreach ([RecordStatus::Fixed, RecordStatus::Waiting, RecordStatus::Refused] as $status)<span><b>{{ $report->now[$status->value] }}</b><i class="dot c-{{ $status->value }}"></i>{{ $status->label() }}</span>@endforeach</span>
                    @else
                        <span class="muted">{{ __('No file yet') }}</span>
                    @endif
                    <span class="go">{{ $isOpen ? __('Hide the details') : __('Show the details') }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    @if ($report = $chosen)
        <section id="details" class="quality">
            @if (! $list = $report->list)
                <h2>{{ __($report->office->name) }}</h2><p class="muted">{{ __('No file yet') }}</p>
            @else
                <div class="head"><h2>{{ __($report->office->name) }}</h2>
                    <span class="muted"><a href="{{ route('imports.show', $list) }}"><bdi>{{ $list->filename }}</bdi></a> - <bdi>{{ $list->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi></span></div>
                <div class="two">
                    @include('reports.states', ['title' => __('When the file arrived'), 'counts' => $report->onArrival])
                    @include('reports.states', ['title' => __('Now'), 'counts' => $report->now])
                </div>
                <p class="muted">{{ __('Records in the file: :count.', ['count' => array_sum($report->onArrival)]) }}
                    {{ $list->declared_total === null ? __('The file does not state a total.') : __('The office wrote a total of :total.', ['total' => $list->declared_total]) }}</p>

                @php($changes = $report->changes())
                <h3><i class="dot c-fixed"></i>{{ __('Values that were changed') }} <span class="muted">{{ $changes->sum(fn ($c) => count($c['rows'])) }}</span></h3>
                <ul class="found">
                    @forelse ($changes as $change)
                        <li><div><b>{{ $fields[$change['field']] }}:</b> <bdi>{{ $change['reason'] }}</bdi> <span class="tag {{ ['correction' => 'fixed', 'manual' => 'manual', 'format' => 'format'][$change['kind']] }}">{{ QualityReport::kinds()[$change['kind']] }}</span>
                            <small>{{ __('Example') }}: <bdi class="value">{{ $change['old'] ?? '-' }}</bdi> {{ app()->getLocale() === 'ar' ? '←' : '→' }} <bdi class="value">{{ $change['new'] ?? '-' }}</bdi></small>
                            <small>{{ QualityReport::rows($change['rows'], 30) }}</small></div><b class="n">{{ count($change['rows']) }}</b></li>
                    @empty
                        <li>{{ __('Nothing was changed.') }}</li>
                    @endforelse
                </ul>

                @foreach ([RecordStatus::Waiting, RecordStatus::Refused] as $status)
                    <h3><i class="dot c-{{ $status->value }}"></i>{{ $status->label() }} <span class="muted">{{ $report->now[$status->value] }}</span></h3>
                    <ul class="found">
                        @forelse ($report->problems($status) as $problem)
                            <li><div><b>{{ $problem['label'] }}</b> <span class="tag format">{{ __('Who settles it') }}: {{ $problem['settles'] }}</span>
                                <small>{{ $problem['message'] }}</small>
                                <small>@foreach ($problem['records'] as $record)<a class="short" href="{{ route('records.show', $record) }}"><bdi>{{ \App\Support\SourceRef::label($record->source_ref) }}</bdi></a>@if (! $loop->last){{ __(', ') }}@endif @endforeach</small></div><b class="n">{{ $problem['records']->count() }}</b></li>
                        @empty
                            <li>{{ __('Nobody') }}</li>
                        @endforelse
                    </ul>
                @endforeach
                <p class="muted">{{ __('One person can have more than one problem, so these lines can add up to more than the number of people.') }}</p>

                @php($warnings = $report->warnings())
                @if ($warnings->isNotEmpty())
                    <h3><i class="dot c-waiting"></i>{{ __('Accepted with a warning') }} <span class="muted">{{ $warnings->count() }}</span></h3>
                    <ul class="found">
                        @foreach ($warnings as $record)<li><div><b>{{ __('Passport expires soon after arrival') }}</b> <small>{{ $record->passportWarning() }}</small><small><a href="{{ route('records.show', $record) }}">{{ \App\Support\SourceRef::label($record->source_ref) }}</a></small></div></li>@endforeach
                    </ul>
                @endif

                @php($repeated = $report->records(RecordStatus::Duplicate))
                @php($removed = $report->records(RecordStatus::Removed))
                @if ($repeated->isNotEmpty())
                    <details><summary>{{ RecordStatus::Duplicate->label() }}: {{ $repeated->count() }}</summary><ul>@foreach ($repeated as $record)<li>{{ \App\Support\SourceRef::label($record->source_ref) }}: {{ __('Same person as :row', ['row' => \App\Support\SourceRef::label($record->duplicateOf->source_ref ?? '-')]) }}</li>@endforeach</ul></details>
                @endif
                @if ($removed->isNotEmpty())
                    <details><summary>{{ RecordStatus::Removed->label() }}: {{ $removed->count() }}</summary><ul>@foreach ($removed as $record)<li>{{ \App\Support\SourceRef::label($record->source_ref) }}: <bdi>{{ $record->removed_reason }}</bdi></li>@endforeach</ul></details>
                @endif
                @if ($list->skipped_lines)
                    <details><summary>{{ __('Lines that are not people: :count', ['count' => count($list->skipped_lines)]) }}</summary><ul>@foreach ($list->skipped_lines as $line)<li>{{ __('Line :number', ['number' => $line['line']]) }}: {{ __($line['reason'], $line['params'] ?? []) }}</li>@endforeach</ul></details>
                @endif
            @endif
        </section>
    @endif
@endsection
