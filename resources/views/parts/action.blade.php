{{-- One recorded step: a reason and a button. --}}
@php($id = 'reason-'.\Illuminate\Support\Str::random(6))
<form class="stack action" method="post" action="{{ $action }}">
    @csrf
    @foreach ($hidden ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    <div><label for="{{ $id }}">{{ ($optional ?? false) ? __('Note (optional)') : __('Reason') }}</label>
        <textarea id="{{ $id }}" name="reason" rows="2" maxlength="500" @required(! ($optional ?? false))></textarea></div>
    <button @class(['second' => $second ?? false])>{{ $button }}</button>
</form>
