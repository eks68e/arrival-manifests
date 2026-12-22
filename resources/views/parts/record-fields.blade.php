{{-- The values a person may correct, filled with what we have now. --}}
@php($labels = \App\Audit\RecordAudit::fields())
<div class="fields">
    @foreach (['passport_no' => 'text', 'passport_expires' => 'date', 'name' => 'text', 'name_ar' => 'text', 'birth_date' => 'date', 'mobile' => 'text'] as $field => $type)
        <div><label for="f-{{ $field }}">{{ $labels[$field] }}</label>
            <input id="f-{{ $field }}" name="{{ $field }}" type="text" @if ($type === 'date') placeholder="YYYY-MM-DD" pattern="\d{4}-\d{2}-\d{2}" inputmode="numeric" @endif value="{{ old($field, $current[$field]) }}" dir="{{ $field === 'name_ar' ? 'rtl' : 'ltr' }}"></div>
    @endforeach
    @foreach (['sex' => ['M' => __('Male'), 'F' => __('Female')], 'nationality' => ['IDN' => __('Indonesia'), 'PAK' => __('Pakistan'), 'TUR' => __('Türkiye')], 'group' => $record->office->groups->mapWithKeys(fn ($g) => [$g->code => "{$g->code} - {$g->arrivalDate()}"])] as $field => $options)
        <div><label for="f-{{ $field }}">{{ $labels[$field] }}</label>
            <select id="f-{{ $field }}" name="{{ $field }}"><option value="">-</option>
                @foreach ($options as $value => $label)<option value="{{ $value }}" @selected(old($field, $current[$field]) === $value)>{{ $label }}</option>@endforeach
            </select></div>
    @endforeach
</div>
