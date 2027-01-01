export function passwordRequirements(password, confirmation, commonPasswords = []) {
    const normalized = password.toLowerCase().replace(/[^a-z0-9]/g, '');
    return {
        length: password.length >= 8,
        uppercase: /[A-Z]/.test(password),
        number: /[0-9]/.test(password),
        symbol: /[^A-Za-z0-9]/.test(password),
        uncommon: password.length > 0 && !commonPasswords.includes(normalized),
        match: password.length > 0 && password === confirmation,
    };
}

export function enhanceStudentPasswordForm(root = document) {
    const form = root.querySelector('#studentPasswordForm');
    if (!form || form.dataset.feedbackReady) return;
    form.dataset.feedbackReady = 'true';
    const password = form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="password_confirmation"]');
    const current = form.querySelector('[name="current_password"]');
    const match = form.querySelector('#passwordMatch');
    const status = form.querySelector('#passwordFormStatus');
    const submit = form.querySelector('[type="submit"]');
    const common = JSON.parse(form.dataset.commonPasswords || '[]');
    let submitting = false;
    const update = () => {
        const checks = passwordRequirements(password.value, confirmation.value, common);
        for (const item of form.querySelectorAll('[data-password-rule]')) {
            const checked = password.value.length > 0;
            const met = checks[item.dataset.passwordRule];
            item.dataset.state = checked ? (met ? 'met' : 'unmet') : 'empty';
            item.querySelector('[data-rule-state]').textContent = checked ? (met ? '✓' : '○') : '○';
            item.querySelector('.password-rule-status').textContent = checked ? (met ? 'Met' : 'Not met') : 'Not checked';
        }
        match.textContent = confirmation.value ? (checks.match ? 'Passwords match.' : 'Passwords do not match yet.') : 'Re-enter your new password.';
        match.dataset.state = confirmation.value ? (checks.match ? 'met' : 'unmet') : 'empty';
        const validPassword = Object.entries(checks).every(([name, met]) => name === 'match' || met);
        password.setCustomValidity(password.value && !validPassword ? 'Follow all password requirements listed below.' : '');
        confirmation.setCustomValidity(confirmation.value && !checks.match ? 'The new passwords must match.' : '');
        confirmation.setAttribute('aria-invalid', String(Boolean(confirmation.value && !checks.match)));
        if (!submitting) status.textContent = !password.value ? 'Enter your new password to check its requirements.'
            : !validPassword ? 'Some password requirements are not met yet.'
                : !checks.match ? 'Password requirements met. Confirm the same new password.'
                    : !current.value ? 'Requirements met. Enter your current password to continue.' : 'All requirements met. Ready to change password.';
        return validPassword && checks.match;
    };
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('invalid', () => { status.textContent = 'Password was not changed. Check the required fields and password checklist.'; }, true);
    form.addEventListener('submit', event => {
        if (submitting) { event.preventDefault(); return; }
        if (!update()) { event.preventDefault(); form.reportValidity(); return; }
        submitting = true;
        submit.disabled = true;
        submit.textContent = 'Changing password…';
        status.textContent = 'Changing your password. Please wait for confirmation.';
    });
    globalThis.addEventListener?.('pageshow', () => {
        submitting = false;
        submit.disabled = false;
        submit.textContent = 'Change Password';
        update();
    });
    update();
}
