<div class="buttons">
    <a class="button plain" href="{{ route($route, ['format' => 'csv'] + ($query ?? [])) }}">@include('parts.icon', ['name' => 'download']) {{ __('Download CSV') }}</a>
    <a class="button plain" href="{{ route($route, ['format' => 'xlsx'] + ($query ?? [])) }}">@include('parts.icon', ['name' => 'download']) {{ __('Download Excel') }}</a>
</div>
