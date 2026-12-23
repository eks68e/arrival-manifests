@php($problems = $summary->problems())
@if ($problems->isEmpty())
    <p>{{ __('No problems') }}</p>
@else
    <dl class="bars">
        @foreach ($problems as $problem)
            <div><dt><a href="{{ route('imports.show', [$summary->list, 'issue' => $problem->code->value]) }}#records">{{ $problem->code->label() }}</a><b>{{ $problem->total }}</b></dt>
                <dd><div class="bar-line" style="width: {{ $problem->total * 100 / $problems->max('total') }}%"></div></dd></div>
        @endforeach
    </dl>
@endif
