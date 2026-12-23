{{-- Shows which rules are met while typing. The server checks them again. --}}
<ul class="rules" id="rules">
    <li data-rule=".{10}">{{ __('At least 10 characters') }}</li>
    <li data-rule="\p{L}">{{ __('At least one letter') }}</li>
    <li data-rule="\p{N}">{{ __('At least one number') }}</li>
</ul>
<script>
    document.getElementById('password').addEventListener('input', event => document.querySelectorAll('[data-rule]').forEach(rule =>
        rule.classList.toggle('met', new RegExp(rule.dataset.rule, 'u').test(event.target.value))));
</script>
