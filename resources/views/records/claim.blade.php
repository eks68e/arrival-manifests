{{-- For a pilgrim whom another office also lists: the request of this office. --}}
<section id="claim"@if (! $claim) class="callout"@endif>
    <h2>{{ __('Does this pilgrim travel with you?') }}</h2>
    @if ($claim)
        <p>{{ __('Your request was sent.') }} <span class="tag waiting">{{ $claim->statusLabel() }}</span></p>
        <p class="muted"><bdi>{{ $claim->requester->username }}</bdi>: <bdi>{{ $claim->reason }}</bdi>@if ($claim->document_path) - <a href="{{ route('change-requests.document', $claim) }}"><bdi>{{ $claim->document_name }}</bdi></a>@endif</p>
    @else
        <p>{{ __('Another office also lists this passport. Operations cannot choose your office until your request arrives.') }}</p>
        @include('parts.way', ['steps' => [__('Data entry checks the details and sends a request with the proof'), __('The supervisor passes it to operations'), __('Operations decides which office the pilgrim travels with')]])
        @can('claim', $record)
            <form class="stack action" method="post" action="{{ route('records.claim', $record) }}" enctype="multipart/form-data">
                @csrf
                <div><label for="claim-reason">{{ __('Why the pilgrim travels with your office') }}</label><textarea id="claim-reason" name="reason" rows="3" maxlength="500" required placeholder="{{ __('For example: contract number, date of payment, what the pilgrim said') }}">{{ old('reason') }}</textarea></div>
                <div><label for="document">{{ __('Document (optional)') }}</label><input id="document" name="document" type="file" accept=".pdf,.jpg,.jpeg,.png"><p class="muted">{{ __('Contract, receipt or passport copy. PDF or picture, 5 MB at most. Only your office and operations can open it.') }}</p></div>
                <button>{{ __('Ask the supervisor') }}</button>
            </form>
            <p class="muted">{{ __('Correct the details below first if they are wrong. If the pilgrim does not travel with you, take the person off the list.') }}</p>
        @endcan
    @endif
</section>
