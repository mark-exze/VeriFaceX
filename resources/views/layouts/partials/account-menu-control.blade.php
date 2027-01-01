<script>
    (() => {
        const menu = document.querySelector('[data-account-menu]');
        const summary = menu.querySelector('summary');
        summary.addEventListener('pointerenter', event => {
            if (event.pointerType === 'mouse') menu.open = true;
        });
        summary.addEventListener('click', event => {
            if (event.detail === 0) return;
            event.preventDefault();
            menu.open = true;
        });
        menu.addEventListener('pointerleave', event => {
            if (event.pointerType === 'mouse' && !menu.contains(document.activeElement)) menu.open = false;
        });
        menu.addEventListener('click', event => {
            if (event.target.closest('a')) menu.open = false;
        });
        document.addEventListener('click', event => {
            if (!menu.contains(event.target)) menu.open = false;
        });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    })();
</script>
