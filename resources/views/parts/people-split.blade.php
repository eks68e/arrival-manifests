{{-- The people of one list by state. The legend carries every number. --}}
@php($names = ['confirmed' => __('Confirmed'), 'waiting' => __('Waiting'), 'refused' => __('Refused'), 'removed' => __('Taken off the list')])
@if ($people = $summary->people())
    <div class="split" aria-hidden="true">@foreach ($people as $state => $total)<i class="c-{{ $state }}" style="flex: {{ $total }}" data-tip="{{ $names[$state] }}: {{ $total }}"></i>@endforeach</div>
    <ul class="legend">@foreach ($people as $state => $total)<li><i class="c-{{ $state }}"></i>{{ $names[$state] }} <b>{{ $total }}</b></li>@endforeach</ul>
@else
    <p class="muted">{{ __('No file yet') }}</p>
@endif
