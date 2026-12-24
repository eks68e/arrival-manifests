@php
    use App\Enums\{ListStage, RecordStatus};
    $list = $record->import;
    $counted = ! in_array($record->status, [RecordStatus::Duplicate, RecordStatus::Removed], true);
@endphp
@if ($request)
    <section class="callout"><h2>{{ __('A request is waiting for an answer') }}</h2>
        <p>{{ $request->kind->label() }} - {{ $request->statusLabel() }}</p>
        <p class="muted"><bdi>{{ $request->requester->username }}</bdi>: <bdi>{{ $request->reason }}</bdi></p>
        <a class="button" href="{{ route('change-requests.index') }}">{{ __('Open the request') }}</a></section>
@elseif ($record->status !== RecordStatus::Refused && $list->is_current && $list->stage->isEditable() && auth()->user()->can('correct', $record))
    @if ($counted)
        <section>
            <h2>{{ __('Correct this record') }}</h2>
            <form class="stack" method="post" action="{{ route('records.correct', $record) }}">
                @csrf
                @include('parts.record-fields')
                <div><label for="correct-reason">{{ __('Reason') }}</label><textarea id="correct-reason" name="reason" rows="2" maxlength="500" required placeholder="{{ __('For example: checked against the passport copy') }}">{{ old('reason') }}</textarea></div>
                <button>{{ __('Save the correction') }}</button>
            </form>
            <details><summary>{{ __('Take this person off the list') }}</summary>
                <p class="muted">{{ __('The record is kept, but the person does not travel with this list.') }}</p>
                @include('parts.action', ['action' => route('records.remove', $record), 'button' => __('Take off the list'), 'second' => true])</details>
        </section>
    @elseif ($record->status === RecordStatus::Removed && ! $record->duplicate_of_id)
        <section><h2>{{ __('Put this person back on the list') }}</h2>@include('parts.action', ['action' => route('records.restore', $record), 'button' => __('Put back')])</section>
    @endif
@elseif ($list->is_current && $counted && $list->stage === ListStage::Approved && $record->group?->changesAreClosed())
    <section><h2>{{ __('Ask for a change') }}</h2><p class="notice bad">{{ __('Changes for this flight are closed since :time (Makkah time), :hours hours before it arrives.', ['time' => $record->group->closingTime(), 'hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}</p></section>
@elseif ($list->is_current && $counted && ($list->stage === ListStage::Approved || $list->stage->isEditable()) && auth()->user()->can('requestChange', $record))
    <section>
        <h2>{{ __('Ask for a change') }}</h2>
        <p class="muted">{{ $list->stage->isEditable() ? __('This person was refused, so the record is closed for direct correction. Send the right values to your supervisor. The supervisor agrees or declines, and the answer comes back to you.') : __('This list is approved and locked. Your supervisor passes the request to operations, and nothing changes until operations agrees.') }}@if ($list->stage === ListStage::Approved && $record->group) {{ __('Possible until :time (Makkah time), :hours hours before the flight arrives.', ['time' => $record->group->closingTime(), 'hours' => \App\Models\Group::CHANGES_CLOSE_HOURS]) }}@endif</p>
        <details @if ($list->stage->isEditable()) open @endif><summary>{{ __('Correct this record') }}</summary>
            <form class="stack" method="post" action="{{ route('records.request-correction', $record) }}">
                @csrf
                @include('parts.record-fields')
                <div><label for="request-reason">{{ __('Reason') }}</label><textarea id="request-reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
                <button>{{ __('Ask the supervisor') }}</button>
            </form></details>
        @if ($record->status->isConfirmed() || $record->status === RecordStatus::Refused)
            <details><summary>{{ __('Take this person off the list') }}</summary>
                @include('parts.action', ['action' => route('records.request-removal', $record), 'button' => __('Ask the supervisor'), 'second' => true])</details>
        @endif
    </section>
@endif
