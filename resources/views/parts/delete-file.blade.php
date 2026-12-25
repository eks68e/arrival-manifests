{{-- For a file that was uploaded by mistake. Needs $list and $previous, the file it replaced. --}}
<details class="delete-file"><summary>{{ __('Wrong file? Delete it') }}</summary>
    <p>{{ __('The people of this file disappear from the lists, flights and reports. The file and your reason stay in the history.') }}</p>
    @if ($hasManualWork)<p class="notice bad">{{ __('People have corrected, added or taken off records in this file. Deleting it takes that work away too.') }}</p>@endif
    <form class="stack action" method="post" action="{{ route('imports.destroy', $list) }}">
        @csrf @method('delete')
        @if ($previous)
            <label class="choice"><input type="checkbox" name="restore" value="1" checked> {{ __('Go back to the file before it:') }} <bdi>{{ $previous->filename }}</bdi> (<bdi>{{ $previous->created_at->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}</bdi>)</label>
        @endif
        <div><label for="delete-reason">{{ __('Why is this file wrong?') }}</label><textarea id="delete-reason" name="reason" rows="2" maxlength="500" required placeholder="{{ __('For example: this is the file of another office') }}"></textarea></div>
        <button class="second">{{ __('Delete the file') }}: <bdi>{{ $list->filename }}</bdi></button>
    </form>
</details>
