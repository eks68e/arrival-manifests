@php($tag = isset($url) ? 'a' : 'div')
<{{ $tag }} class="tile {{ $tone ?? '' }}" @isset($url) href="{{ $url }}" @endisset>
    <span class="label">{{ $label }}</span><span class="badge">@include('parts.icon', ['name' => $icon])</span>
    <span class="number">{{ is_int($number) ? number_format($number) : $number }}</span>
    <span class="note">{{ $note ?? '' }}</span>
</{{ $tag }}>
