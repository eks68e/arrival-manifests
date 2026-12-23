{{-- One file by state. The legend carries every number. --}}
@php($shown = array_filter($counts))
<div><h3>{{ $title }}</h3>
    <div class="split" aria-hidden="true">@foreach ($shown as $state => $total)<i class="c-{{ $state }}" style="flex: {{ $total }}" data-tip="{{ \App\Enums\RecordStatus::from($state)->label() }}: {{ $total }}"></i>@endforeach</div>
    <ul class="legend">@foreach ($shown as $state => $total)<li><i class="c-{{ $state }}"></i>{{ \App\Enums\RecordStatus::from($state)->label() }} <b>{{ $total }}</b></li>@endforeach</ul>
</div>
