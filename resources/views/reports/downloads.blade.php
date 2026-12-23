<div class="buttons">
    <a class="button plain" href="{{ route($route, 'csv') }}">@include('parts.icon', ['name' => 'download']) {{ __('Download CSV') }}</a>
    <a class="button plain" href="{{ route($route, 'xlsx') }}">@include('parts.icon', ['name' => 'download']) {{ __('Download Excel') }}</a>
</div>
