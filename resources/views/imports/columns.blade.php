@extends('layout')
@section('title', __('Confirm the columns'))
@php use App\Models\FileLayout; @endphp
@section('content')
    <p><a href="{{ route('imports.index') }}">{{ __('Office lists') }}</a></p>
    <h1>{{ __('Confirm the columns') }}</h1>
    <p class="muted">{{ __('This is the first file with these columns, so nothing is imported yet. Check that each value comes from the right column. We ask only once.') }}</p>
    <section class="scroll">
        <div class="head"><h2><bdi>{{ $filename }}</bdi></h2><span class="muted">{{ __('People in the file: :count.', ['count' => $guess->rows]) }}</span></div>
        <form method="post" action="{{ route('imports.columns.store') }}" id="columns">
            @csrf
            <table>
                <thead><tr><th scope="col">{{ __('Value') }}</th><th scope="col">{{ __('Column in your file') }}</th><th scope="col">{{ __('Examples from the file') }}</th><th scope="col">{{ __('Our reading') }}</th></tr></thead>
                @foreach ([...FileLayout::REQUIRED, ...FileLayout::OPTIONAL] as $field)
                    @php($chosen = old("columns.{$field}", $guess->columns[$field] ?? ''))
                    @php($needed = in_array($field, FileLayout::REQUIRED, true))
                    <tr>
                        <td><label for="c-{{ $field }}"><b>{{ $labels[$field] }}</b></label>@if ($needed)<br><small class="muted">{{ __('Required') }}</small>@endif</td>
                        <td><select id="c-{{ $field }}" name="columns[{{ $field }}]" @required($needed)><option value="">{{ __('Not in the file') }}</option>@foreach ($guess->titles as $title)<option value="{{ $title }}" @selected($chosen === $title)>{{ $title }}</option>@endforeach</select></td>
                        <td data-examples><bdi>{{ implode(' | ', $guess->samples[$chosen] ?? []) }}</bdi></td>
                        <td>@if (! isset($guess->columns[$field]))<span @class(['tag', 'refused' => $needed])>{{ __('Not found') }}</span>@elseif ($guess->sure[$field])<span class="tag accepted">{{ __('Clearly found') }}</span>@else<span class="tag waiting">{{ __('Please check') }}</span>@endif</td>
                    </tr>
                @endforeach
            </table>
            @if ($unused = array_diff($guess->titles, $guess->columns))<p class="muted">{{ __('Columns we do not use. They stay saved with each row:') }} <bdi>{{ implode(' | ', $unused) }}</bdi></p>@endif
            <button>{{ __('The columns are right, import the file') }}</button>
        </form>
    </section>
    <script nonce="{{ $nonce }}">
        (() => {
            const samples = @json($guess->samples);
            document.getElementById('columns').addEventListener('change', ({ target }) => {
                target.closest('tr').querySelector('[data-examples] bdi').textContent = (samples[target.value] || []).join(' | ');
            });
        })();
    </script>
@endsection
