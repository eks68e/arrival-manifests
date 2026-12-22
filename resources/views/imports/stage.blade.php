@php
    use App\Enums\ListStage;
    $stage = $import->stage;
    $steps = [ListStage::WithOffice, ListStage::SupervisorReview, ListStage::OperationsReview, ListStage::Approved];
    $at = $stage === ListStage::Returned ? 0 : array_search($stage, $steps, true);
    $return = $stage === ListStage::Returned ? $decisions->first(fn ($d) => in_array($d->action, [\App\Enums\DecisionAction::ListReturnedBySupervisor, \App\Enums\DecisionAction::ListReturnedByOperations])) : null;
@endphp
<section>
    <h2>{{ __('Approval') }}: {{ $stage->label() }}</h2>
    <ol class="steps">
        @foreach ($steps as $index => $step)<li @class(['done' => $index < $at || $stage === ListStage::Approved, 'now' => $index === $at]) @if ($index === $at) aria-current="step" @endif>{{ $step->label() }}</li>@endforeach
    </ol>
    @if ($return)<div class="notice bad">{{ __('Returned by :name', ['name' => $return->user_name]) }}: <bdi>{{ $return->reason }}</bdi></div>@endif

    @if ($openProblems)
        <p>{{ __('People with an open problem: :count. The list cannot be approved until they are settled.', ['count' => $openProblems]) }}
            @if ($openProblems > $officeProblems){{ __('Settled by operations only: :count.', ['count' => $openProblems - $officeProblems]) }}@endif</p>
    @elseif ($stage !== ListStage::Approved)
        <p>{{ __('No open problems. The list can move to the next step.') }}</p>
    @endif

    <div class="actions">
        @can('submit', $import)
            @if ($stage->isEditable())
                @if ($officeProblems)<p class="muted">{{ __('Before the supervisor can receive the list, correct each waiting person below or take them off with a reason.') }} <a href="{{ route('imports.show', [$import, 'status' => 'waiting']) }}#records">{{ __('Show the waiting people') }}</a></p>
                @else @include('parts.action', ['action' => route('lists.submit', $import), 'button' => __('Give to the supervisor'), 'optional' => true]) @endif
            @endif
        @endcan
        @can('send', $import)
            @if ($stage === ListStage::SupervisorReview)
                @include('parts.action', ['action' => route('lists.send', $import), 'button' => __('Send to operations'), 'optional' => true])
                @include('parts.action', ['action' => route('lists.return-to-data-entry', $import), 'button' => __('Return to data entry'), 'second' => true])
            @elseif ($stage === ListStage::Approved)
                <details><summary>{{ __('Ask to reopen the whole list') }}</summary>
                    <p class="muted">{{ __('For large changes, such as a new file. The list then needs the whole approval again. To change one person, open the record of that person.') }}</p>
                    @include('parts.action', ['action' => route('lists.request-reopen', $import), 'button' => __('Ask operations'), 'second' => true])</details>
            @endif
        @endcan
        @can('approve', $import)
            @if ($stage === ListStage::OperationsReview)
                @unless ($openProblems) @include('parts.action', ['action' => route('lists.approve', $import), 'button' => __('Approve and lock')]) @endunless
                @include('parts.action', ['action' => route('lists.return-to-office', $import), 'button' => __('Return to the office'), 'second' => true])
            @endif
        @endcan
    </div>
</section>
