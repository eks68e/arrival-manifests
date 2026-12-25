<script nonce="{{ $nonce }}">
    // Choosing is enough. The button stays for typed text and dates, and for browsers without scripts.
    document.querySelector('.filters').addEventListener('change', event => event.target.matches('select') && event.currentTarget.requestSubmit());
</script>
