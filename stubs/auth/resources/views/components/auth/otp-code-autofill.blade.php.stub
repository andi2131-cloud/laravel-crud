<script>
    (() => {
        const code = new URLSearchParams(window.location.hash.slice(1)).get('code');

        if (!/^\d{6}$/.test(code ?? '')) {
            return;
        }

        const input = document.querySelector('input[name="code"]');

        if (input) {
            input.value = code;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(code).catch(() => {});
        }

        window.history.replaceState(null, '', window.location.pathname + window.location.search);
    })();
</script>