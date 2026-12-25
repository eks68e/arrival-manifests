{{-- What a new password needs. parts/password-check marks each line while typing, and the server checks again. --}}
<ul class="rules" id="{{ $id ?? 'rules' }}">
    <li data-rule=".{10}">{{ __('At least 10 characters') }}</li>
    <li data-rule="\p{L}">{{ __('At least one letter') }}</li>
    <li data-rule="\p{N}">{{ __('At least one number') }}</li>
</ul>
