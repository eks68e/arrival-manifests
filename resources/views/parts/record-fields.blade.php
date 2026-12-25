{{-- The values of one person in three cards: filled with what we have now, or empty for a new person, whose group is known already. --}}
@php
    $new ??= false;
    $lines ??= [];
    $labels = \App\Audit\RecordAudit::fields();
    $value = fn (string $field) => old($field, $current[$field] ?? '');
    $isNeeded = fn (string $field) => ! $new && ($lines[$field]->outcome ?? null) === \App\Enums\FieldOutcome::Problem;
    $isRequired = fn (string $field) => $new && ! in_array($field, ['name_ar', 'mobile'], true);
    $groups = $new ? collect([$group]) : $record->office->groups;
    $cards = [
        __('Passport details') => ['passport_no', 'passport_expires'],
        __('Pilgrim') => ['name', 'name_ar', 'birth_date', 'sex', 'nationality', 'mobile'],
        __('Trip') => $new ? [] : ['group'],
    ];
@endphp
<div class="cards" @if ($new) data-arrival="{{ $group->arrivalDate() }}" data-until="{{ $group->passportValidUntil() }}" data-safe="{{ $group->passportSafeFrom() }}" @endif>
    @foreach (array_filter($cards) as $title => $names)
        <section>
            <h2>{{ $title }}</h2>
            <div class="fields">
                @foreach ($names as $field)
                    <div @class(['value-field', 'need' => $isNeeded($field)]) data-label="{{ $labels[$field] }}" data-now="{{ $current[$field] ?? '' }}">
                        @if ($field === 'sex')
                            <fieldset><legend>{{ $labels[$field] }} @if ($isNeeded($field))<span class="tag waiting">{{ __('Check this') }}</span>@endif</legend>
                                <input type="hidden" name="sex" value="">
                                <div class="segments">@foreach (['M' => __('Male'), 'F' => __('Female')] as $code => $label)<label><input type="radio" name="sex" value="{{ $code }}" @checked($value('sex') === $code) @required($new)> {{ $label }}</label>@endforeach</div></fieldset>
                        @else
                            <label for="f-{{ $field }}">{{ $labels[$field] }} @if ($isNeeded($field))<span class="tag waiting">{{ __('Check this') }}</span>@endif</label>
                            @if ($field === 'nationality')
                                <select id="f-{{ $field }}" name="{{ $field }}" @required($new)><option value="">-</option>@foreach (\App\Importing\Countries::names() as $code => $label)<option value="{{ $code }}" @selected($value($field) === $code)>{{ $label }}</option>@endforeach</select>
                            @elseif ($field === 'group')
                                <select id="f-{{ $field }}" name="{{ $field }}"><option value="">-</option>@foreach ($groups as $choice)<option value="{{ $choice->code }}" data-arrival="{{ $choice->arrivalDate() }}" data-until="{{ $choice->passportValidUntil() }}" data-safe="{{ $choice->passportSafeFrom() }}" @selected($value($field) === $choice->code)>{{ $choice->code }} - {{ $choice->flight_no }} - {{ $choice->arrivalDate() }}</option>@endforeach</select>
                            @else
                                @php($isDate = in_array($field, ['passport_expires', 'birth_date'], true))
                                <input id="f-{{ $field }}" name="{{ $field }}" type="text" @if ($isDate) placeholder="YYYY-MM-DD" pattern="\d{4}-\d{2}-\d{2}" inputmode="numeric" @endif value="{{ $value($field) }}" @required($isRequired($field)) dir="{{ $field === 'name_ar' ? 'rtl' : 'ltr' }}">
                            @endif
                        @endif
                        @isset($lines[$field])<small>{{ $record->is_added ? __('Typed') : __('In the file') }}: <bdi class="value">{{ $lines[$field]->before ?? __('empty') }}</bdi></small>@endisset
                        @if (in_array($field, ['passport_expires', 'birth_date'], true))<small data-check="{{ $field }}" role="status"></small>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
