@extends('layout')
@use('App\Enums\IssueCode')
@use('App\Enums\RecordStatus')
@use('App\Models\RecordChange')
@use('App\Reports\Indicators')
@use('App\Reports\QualityPeople')
@use('App\Reports\QualityReport')
@use('App\Support\SourceRef')
@section('title', __('Data quality'))
@section('content')
    <div class="head"><h1>{{ __('Data quality') }}</h1>@include('reports.downloads', ['route' => 'reports.quality.download'])</div>
    <p class="muted">{{ __('From the last file of each office: who is ready, what is wrong and who has it. Choose an office to see also what was changed in its file.') }}</p>
    @php
        $fields = \App\Audit\RecordAudit::fields();
        $sum = fn (RecordStatus ...$of) => $reports->sum(fn ($report) => array_sum(array_map(fn ($status) => $report->now[$status->value], $of)));
        $ready = $sum(RecordStatus::Accepted, RecordStatus::Fixed);
        $everybody = $ready + $sum(RecordStatus::Waiting, RecordStatus::Refused);
        $readyShare = Indicators::percent($ready, $everybody);
        $offices = $reports->map(fn ($report) => $report->office);
        [$all, $right, $problemsBefore] = [$indicators->people(), $indicators->rightAtOnce(), $indicators->problemsOnArrival()];
        $refusedNow = $all - $indicators->confirmed() - $indicators->waiting();
        $share = fn (int $count) => __(':percent% of the pilgrims', ['percent' => Indicators::percent($count, $all)]);
        $solved = Indicators::percent($problemsBefore['settled'], $problemsBefore['all']);
        $stateUrl = fn (string $state) => $people->url(['state' => $state, 'problem' => null, 'flight' => null, 'q' => null]);
    @endphp
    <section class="rate">
        <div class="rate-main"><span class="ring" style="--v: {{ $readyShare }}" aria-hidden="true"><b>{{ $readyShare }}%</b></span>
            <div><h2>{{ __('Ready to travel') }}</h2><p class="muted">{{ __(':ready of :all pilgrims. Repeated rows left out: :repeated.', ['ready' => $ready, 'all' => $everybody, 'repeated' => $sum(RecordStatus::Duplicate)]) }}</p></div></div>
        <nav class="rate-offices" aria-label="{{ __('Offices') }}">
            @foreach ($reports as $report)
                @php([$good, $wait, $refused] = [$report->now['accepted'] + $report->now['fixed'], $report->now['waiting'], $report->now['refused']])
                <{{ $reports->count() > 1 ? 'a' : 'div' }} class="rate-office" @if ($reports->count() > 1) href="{{ $people->url(['office' => $chosen === $report ? null : $report->office->code, 'flight' => null]) }}" @if ($chosen === $report) aria-current="true" @endif @endif>
                    <b>{{ __($report->office->name) }}</b>
                    @if ($report->list)
                        <span class="split" aria-hidden="true">@foreach (array_filter(['confirmed' => $good, 'waiting' => $wait, 'refused' => $refused]) as $state => $total)<i class="c-{{ $state }}" style="flex: {{ $total }}"></i>@endforeach</span>
                        <small>{{ __(':percent% ready, :waiting waiting, :refused refused', ['percent' => Indicators::percent($good, $good + $wait + $refused), 'waiting' => $wait, 'refused' => $refused]) }}</small>
                    @else<span></span><small>{{ __('No file yet') }}</small>@endif
                </{{ $reports->count() > 1 ? 'a' : 'div' }}>
            @endforeach
        </nav>
    </section>

    <h2 class="gap">{{ __('Performance') }}: {{ $chosen ? __($chosen->office->name) : __('All offices') }}</h2>
    <div class="tiles three">
        @include('parts.tile', ['label' => __('Right the first time'), 'number' => Indicators::percent($right, $all).'%', 'icon' => 'check', 'tone' => 'good', 'percent' => Indicators::percent($right, $all), 'note' => __(':count needed no correction', ['count' => $right])])
        @include('parts.tile', ['label' => __('Problems solved'), 'number' => $solved.'%', 'icon' => 'swap', 'percent' => $solved, 'note' => __(':settled of the :all people who had a problem when the file arrived', $problemsBefore)])
        @include('parts.tile', ['label' => __('Corrected by the system'), 'number' => $indicators->fixed(), 'icon' => 'shield', 'note' => $share($indicators->fixed()), 'url' => $stateUrl('fixed')])
        @include('parts.tile', ['label' => __('Corrected by a person'), 'number' => $byPeople = $indicators->correctedByPeople(), 'icon' => 'user', 'note' => $share($byPeople)])
        @include('parts.tile', ['label' => __('Open problems'), 'number' => $indicators->waiting(), 'icon' => 'alert', 'tone' => $indicators->waiting() ? 'warn' : 'good', 'note' => $share($indicators->waiting()), 'url' => $stateUrl('waiting')])
        @include('parts.tile', ['label' => __('Refused by the system'), 'number' => $refusedNow, 'icon' => 'lock', 'tone' => $refusedNow ? 'stop' : 'good', 'note' => $share($refusedNow), 'url' => $stateUrl('refused')])
    </div>

    @php($problems = $people->allProblems())
    @if ($problems->isNotEmpty())
        <section><div class="head"><h2>{{ __('Where are the problems?') }}</h2><span class="muted">{{ __('Click a problem to see its people.') }}</span></div>
            <nav class="problem-bars" aria-label="{{ __('Problems') }}">
                @foreach ($problems as $code => $total)
                    @php([$issue, $isChosen] = [IssueCode::from($code), $people->problem === $code])
                    <a href="{{ $people->url(['state' => null, 'flight' => null, 'q' => null, 'problem' => $isChosen ? null : $code]) }}" @class(['stop' => $issue->isRefusal()]) @if ($isChosen) aria-current="true" @endif>
                        <span>{{ $issue->label() }}</span><b>{{ $total }}</b><i aria-hidden="true"><u style="width: {{ $total * 100 / $problems->max() }}%"></u></i></a>
                @endforeach
            </nav></section>
    @endif

    <section id="people">
        <form class="filters" method="get" action="{{ route('reports.quality') }}#people">
            @if ($people->state !== QualityPeople::NEEDS_WORK)<input type="hidden" name="state" value="{{ $people->state }}">@endif
            <input type="search" name="q" value="{{ $people->search }}" maxlength="100" placeholder="{{ __('Search by name, passport or line') }}" aria-label="{{ __('Search') }}">
            @if ($offices->count() > 1)
                @php($counts = $people->byOffice())
                <select name="office" aria-label="{{ __('Office') }}"><option value="">{{ __('All offices') }}</option>@foreach ($offices as $office)<option value="{{ $office->code }}" @selected($people->office === $office)>{{ __($office->name) }} ({{ $counts[$office->id] ?? 0 }})</option>@endforeach</select>
            @endif
            <select name="flight" aria-label="{{ __('Flight') }}"><option value="">{{ __('All flights') }}</option>@foreach ($people->byFlight()->union($people->flight ? [$people->flight => 0] : []) as $flight => $total)<option value="{{ $flight }}" @selected($people->flight === (string) $flight)>{{ $flight }} ({{ $total }})</option>@endforeach</select>
            <select name="problem" aria-label="{{ $people->state === 'fixed' ? __('Correction') : __('Problem') }}"><option value="">{{ $people->state === 'fixed' ? __('All corrections') : __('All problems') }}</option>@foreach ($people->byProblem()->union($people->problem ? [$people->problem => 0] : []) as $code => $total)<option value="{{ $code }}" @selected($people->problem === $code)>{{ $people->names()[$code] ?? $code }} ({{ $total }})</option>@endforeach</select>
            <button>{{ __('Search') }}</button>
        </form>
        @php([$found, $counts] = [$people->page(), $people->byState()])
        <nav class="chips" aria-label="{{ __('State') }}">@foreach (QualityPeople::states() as $state => $label)<a class="chip" href="{{ $people->url(['state' => $state === QualityPeople::NEEDS_WORK ? null : $state, 'problem' => null]) }}" @if ($people->state === $state) aria-current="true" @endif>{{ $label }} <b>{{ $counts[$state] }}</b></a>@endforeach</nav>
        <p class="found-count"><b>{{ __('Found: :count', ['count' => $found->total()]) }}</b> @if ($people->isNarrowed())<a href="{{ route('reports.quality') }}#people">{{ __('Clear the filters') }}</a>@endif</p>
        @if ($found->isEmpty())
            <p class="muted">{{ $people->isNarrowed() ? __('Nobody fits these filters. Clear one of them.') : __('Nobody is waiting or refused.') }}</p>
        @else
            <div class="scroll"><table class="people-table">
                <thead><tr><th scope="col">{{ __('Pilgrim') }}</th>@if ($offices->count() > 1)<th scope="col">{{ __('Office') }}</th>@endif<th scope="col">{{ __('Flight') }}</th><th scope="col">{{ __('State') }}</th><th scope="col">{{ $people->state === 'fixed' ? __('Correction') : __('Problem') }}</th><th scope="col"><span class="unseen">{{ __('Actions') }}</span></th></tr></thead>
                @foreach ($found as $record)
                    <tr><td><bdi>{{ $record->name ?? $record->name_ar ?? __('No name') }}</bdi><small>@if ($record->passport_no)<bdi>{{ $record->passport_no }}</bdi> - @endif<span class="short">{{ SourceRef::label($record->source_ref) }}</span></small></td>
                        @if ($offices->count() > 1)<td class="short">{{ __($record->import->office->name) }}</td>@endif
                        <td class="short"><bdi>{{ $record->group->flight_no ?? '-' }}</bdi></td>
                        <td><span class="tag {{ $record->status->value }}">{{ $record->status->label() }}</span></td>
                        <td>@if ($record->status === RecordStatus::Fixed)
                                @foreach ($record->changes->where('kind', RecordChange::CORRECTION) as $change)<div>{{ $fields[$change->field] }}: <bdi class="value">{{ $change->old_value ?? __('empty') }}</bdi> {{ app()->getLocale() === 'ar' ? '←' : '→' }} <bdi class="value">{{ $change->new_value ?? __('empty') }}</bdi></div>@endforeach
                            @else
                                @foreach ($record->issues as $issue)<div>{{ $issue->code->label() }}<small>{{ $issue->message() }}</small></div>@endforeach
                            @endif</td>
                        <td class="short"><a href="{{ route('records.show', $record) }}">{{ $record->status === RecordStatus::Waiting && $record->import->stage->isEditable() && auth()->user()->can('correct', $record) ? __('Correct') : __('Show') }}</a></td></tr>
                @endforeach
            </table></div>
            {{ $found->links('pagination') }}
        @endif
    </section>
    @include('reports.choose-at-once')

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
