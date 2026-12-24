@php
    use App\Enums\ListStage;
    $stage = $import->stage;
    $firstFlight = $stage === ListStage::Approved ? $import->flights()->first() : null;
@endphp
<section>
    <h2>{{ __('Approval') }}: {{ $stage->label() }}@if ($import->assignee && $stage === ListStage::Returned) - <bdi>{{ $import->assignee->username }}</bdi>@endif</h2>
    @include('parts.steps')
    @foreach ($returns as $return)<div class="notice bad"><strong>{{ __('Returned by :name', ['name' => $return->user_name]) }}:</strong> <bdi>{{ $return->reason }}</bdi></div>@endforeach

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
            @if ($stage === ListStage::SupervisorReview)@include('parts.action', ['action' => route('lists.send', $import), 'button' => __('Send to operations'), 'optional' => true])@endif
            @if (in_array($stage, [ListStage::SupervisorReview, ListStage::ReturnedToSupervisor], true))
                <form class="stack action" method="post" action="{{ route('lists.return-to-data-entry', $import) }}">
                    @csrf
                    <div><label for="assigned_to">{{ __('Give it to') }}</label><select id="assigned_to" name="assigned_to"><option value="">{{ __('All data entry staff') }}</option>@foreach ($dataEntry as $person)<option value="{{ $person->id }}" @selected($dataEntry->count() === 1)>{{ $person->username }}</option>@endforeach</select></div>
                    <div><label for="return-reason">{{ __('What has to be corrected') }}</label><textarea id="return-reason" name="reason" rows="3" maxlength="500" required>{{ $stage === ListStage::ReturnedToSupervisor ? $returns->last()?->reason : '' }}</textarea></div>
                    <button class="second">{{ __('Return to data entry') }}</button>
                </form>
            @endif
        @endcan
        @can('requestChange', $import)
            @if ($stage === ListStage::Approved && $firstFlight?->changesAreClosed())
                <p class="muted">{{ __('The first flight of this list arrives in less than :hours hours, so the whole list can no longer be reopened. People on later flights can still be changed one by one.', ['hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}</p>
            @elseif ($stage === ListStage::Approved)
                <details><summary>{{ __('Ask to reopen the whole list') }}</summary>
                    <p class="muted">{{ __('For large changes, such as a new file. The list then needs the whole approval again. To change one person, open the record of that person.') }}@if ($firstFlight) {{ __('Possible until :time (Makkah time), :hours hours before the flight arrives.', ['time' => $firstFlight->closingTime(), 'hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}@endif</p>
                    @include('parts.action', ['action' => route('lists.request-reopen', $import), 'button' => __('Ask the supervisor'), 'second' => true])</details>
            @endif
        @endcan
        @can('approve', $import)
            @if ($stage === ListStage::OperationsReview)
                @unless ($openProblems) @include('parts.action', ['action' => route('lists.approve', $import), 'button' => __('Approve and lock')]) @endunless
                @include('parts.action', ['action' => route('lists.return-to-office', $import), 'button' => __('Return to the supervisor'), 'second' => true])
            @endif
        @endcan
    </div>
</section>
