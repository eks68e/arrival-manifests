@php
    use App\Enums\{ListStage, RecordStatus};
    $list = $record->import;
    $counted = ! in_array($record->status, [RecordStatus::Duplicate, RecordStatus::Removed], true);
@endphp
@if ($list->is_current && $list->stage->isEditable() && auth()->user()->can('correct', $record))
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
@elseif ($list->is_current && $list->stage === ListStage::Approved && $counted && auth()->user()->can('requestChange', $record))
    <section>
        <h2>{{ __('Ask for a change') }}</h2>
        <p class="muted">{{ __('This list is approved and locked. Your supervisor passes the request to operations, and nothing changes until operations agrees.') }}</p>
        <details><summary>{{ __('Correct this record') }}</summary>
            <form class="stack" method="post" action="{{ route('records.request-correction', $record) }}">
                @csrf
                @include('parts.record-fields')
                <div><label for="request-reason">{{ __('Reason') }}</label><textarea id="request-reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea></div>
                <button>{{ __('Ask the supervisor') }}</button>
            </form></details>
        @if ($record->status->isConfirmed())
            <details><summary>{{ __('Take this person off the list') }}</summary>
                @include('parts.action', ['action' => route('records.request-removal', $record), 'button' => __('Ask the supervisor'), 'second' => true])</details>
        @endif
    </section>
@endif
