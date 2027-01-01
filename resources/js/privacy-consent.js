export function enhancePrivacyConsent(root = document) {
    root.querySelectorAll('[data-privacy-consent]').forEach(form => {
        const checks = [...form.querySelectorAll('input[type="checkbox"][required]')];
        const button = form.querySelector('[data-consent-confirm]');
        const progress = form.querySelector('[data-consent-progress]');
        const update = () => {
            const checked = checks.filter(input => input.checked).length;
            const incomplete = checks.length === 0 || checked !== checks.length;
            button.setAttribute('aria-disabled', String(incomplete));
            progress.textContent = incomplete ? `${checked} of ${checks.length} statements confirmed.` : 'All statements confirmed. You can continue.';
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('submit', event => {
            update();
            if (checks.length === 0 || checks.some(input => !input.checked)) event.preventDefault();
        });
        window.addEventListener('pageshow', update);
        update();
    });
    const overlay = root.querySelector('#consentModalOverlay');
    if (overlay) {
        document.body.append(overlay);
        overlay.inert = false;
        const dialog = overlay.querySelector('[role="dialog"]');
        document.body.style.overflow = 'hidden';
        for (const sibling of document.body.children) {
            if (!sibling.contains(overlay) && !['SCRIPT', 'STYLE', 'LINK'].includes(sibling.tagName)) sibling.inert = true;
        }
        dialog.focus();
        dialog.addEventListener('keydown', event => {
            if (event.key !== 'Tab') return;
            const controls = [...dialog.querySelectorAll('button:not(:disabled), input, summary, a[href]')].filter(node => node.getClientRects().length);
            const first = controls[0], last = controls.at(-1);
            if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { event.preventDefault(); last?.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        });
    }
}

if (typeof document !== 'undefined') enhancePrivacyConsent();
