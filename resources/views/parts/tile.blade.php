{{-- One number. With a url it opens the people or lists behind the number. With a percent it also shows a bar. --}}
@php($tag = isset($url) ? 'a' : 'div')
<{{ $tag }} class="tile {{ $tone ?? '' }}" @isset($url) href="{{ $url }}" @endisset>
    <span class="label">{{ $label }}</span><span class="badge">@include('parts.icon', ['name' => $icon])</span>
    <span class="number">{{ is_int($number) ? number_format($number) : $number }}</span>
    @isset($percent)<span class="meter" aria-hidden="true"><i style="width: {{ max(0, min(100, $percent)) }}%"></i></span>@endisset
    <span class="note">{{ $note ?? '' }}</span>
    @isset($url)<span class="go">{{ __('Show') }}</span>@endisset
</{{ $tag }}>
