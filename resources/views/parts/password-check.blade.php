{{-- For every password field: a button that shows it, and a check while typing. The server always checks again. --}}
<template id="reveal"><button type="button" class="reveal" aria-pressed="false" aria-label="{{ __('Show the password') }}">@include('parts.icon', ['name' => 'eye'])</button></template>
<script nonce="{{ $nonce }}">
    document.querySelectorAll('input[type=password]').forEach(field => {
        const box = Object.assign(document.createElement('div'), { className: 'secret', dir: 'ltr' });
        const button = document.getElementById('reveal').content.firstElementChild.cloneNode(true);
        const hint = Object.assign(document.createElement('small'), { className: 'hint', hidden: true });
        hint.setAttribute('role', 'status');
        field.replaceWith(box); box.append(field, button); box.after(hint);
        button.addEventListener('click', () => {
            const show = field.type === 'password';
            field.type = show ? 'text' : 'password'; button.setAttribute('aria-pressed', show); field.focus();
        });

        const isRepeat = field.name === 'password_confirmation', isNew = field.name === 'password' && field.autocomplete === 'new-password';
        let capsLock = false;
        const check = () => {
            const value = field.value, differs = isRepeat && value !== field.form.elements.password.value;
            const missing = isNew ? [...field.form.querySelectorAll('[data-rule]')].filter(rule => !rule.classList.toggle('met', new RegExp(rule.dataset.rule, 'u').test(value))) : [];
            field.setCustomValidity(value && missing.length ? missing[0].textContent : differs ? @json(__('The two passwords are not the same.')) : '');
            hint.textContent = capsLock ? @json(__('Caps Lock is on.'))
                : /\p{Script=Arabic}/u.test(value) ? @json(__('You are typing in Arabic. Check the language of the keyboard.'))
                : value && differs ? @json(__('The two passwords are not the same.')) : '';
            hint.hidden = !hint.textContent;
        };
        field.form.addEventListener('input', check);
        ['keydown', 'keyup'].forEach(name => field.addEventListener(name, event => { capsLock = event.getModifierState?.('CapsLock') ?? false; check(); }));
        field.addEventListener('blur', () => { capsLock = false; check(); });
    });
</script>
