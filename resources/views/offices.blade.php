@extends('layout')
@section('title', __('Offices'))
@section('content')
    <h1>{{ __('Offices') }}</h1>
    <div class="wide-left">
        <section class="scroll">
            <table>
                <thead><tr><th scope="col">{{ __('Center') }}</th><th scope="col">{{ __('Code') }}</th><th scope="col">{{ __('Country calling code') }}</th><th scope="col" class="n">{{ __('Active accounts') }}</th><th scope="col" class="n">{{ __('Groups') }}</th></tr></thead>
                @foreach ($offices as $office)
                    <tr><td><b>{{ $office->number }}</b> - {{ __($office->name) }}</td><td><bdi>{{ $office->code }}</bdi></td><td><bdi dir="ltr">{{ $office->dial_code ? '+'.$office->dial_code : '-' }}</bdi></td>
                        <td class="n">{{ $office->staff_count }}</td><td class="n">{{ $office->groups_count }}</td></tr>
                @endforeach
            </table>
        </section>
        <section>
            <h2>{{ __('Add an office') }}</h2>
            <form class="stack" method="post" action="{{ route('offices.store') }}">
                @csrf
                <div><label for="name">{{ __('Office name') }}</label><input id="name" name="name" value="{{ old('name') }}" minlength="3" maxlength="100" required></div>
                <div><label for="code">{{ __('Code (2 to 6 English letters)') }}</label><input id="code" name="code" dir="ltr" value="{{ old('code') }}" pattern="[A-Za-z]{2,6}" placeholder="MHO" autocomplete="off" required></div>
                <div><label for="dial_code">{{ __('Country calling code') }}</label><input id="dial_code" name="dial_code" dir="ltr" value="{{ old('dial_code') }}" inputmode="tel" placeholder="60" maxlength="6" required>
                    <small class="muted">{{ __('It completes mobile numbers that start with 0.') }}</small></div>
                <button>{{ __('Add the office') }}</button>
            </form>
            <p class="muted small">{{ __('Next: 1. add its groups in Groups. 2. An administrator adds its data entry person and supervisor. 3. Data entry uploads the file.') }}</p>
        </section>
    </div>
@endsection
