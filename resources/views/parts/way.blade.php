{{-- The people a request passes, in order. --}}
<ol class="steps">@foreach ($steps as $index => $step)<li>{{ $index + 1 }}. {{ $step }}</li>@endforeach</ol>
