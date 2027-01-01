const eye = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 13s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 13 2 13Z"/><circle cx="12" cy="13" r="3"/><path d="M5 9 3 6m6 1-1-3m7 3 1-3m3 5 2-3" stroke-linecap="round"/></svg>';
const closedEye = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8c2 4 5 6 9 6s7-2 9-6M5 11l-2 3m6-1-1 4m7-4 1 4m3-6 2 3"/></svg>';

import { enhanceStudentPasswordForm } from './student-password-feedback.js';

export function enhancePasswordFields(root = document) {
    root.querySelectorAll('input[type="password"]').forEach(input => {
        if (input.dataset.passwordEnhanced) return;
        input.dataset.passwordEnhanced = 'true';
        let wrapper = input.parentElement;
        if (!wrapper.classList.contains('password-wrapper')) {
            wrapper = input.ownerDocument.createElement('span');
            input.before(wrapper);
            wrapper.append(input);
        }
        wrapper.classList.add('vx-password-field');
        const button = input.ownerDocument.createElement('button');
        button.type = 'button';
        button.className = 'vx-password-toggle';
        const update = () => {
            const visible = input.type === 'text';
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            button.setAttribute('aria-pressed', String(visible));
            button.innerHTML = visible ? eye : closedEye;
        };
        input.addEventListener('password-visibility-reset', () => { input.type = 'password'; update(); });
        update();
        button.addEventListener('click', () => {
            input.type = input.type === 'password' ? 'text' : 'password';
            update();
        });
        wrapper.append(button);
    });
}

if (typeof document !== 'undefined') {
    enhancePasswordFields();
    enhanceStudentPasswordForm();
    new MutationObserver(() => enhancePasswordFields()).observe(document.body, { childList: true, subtree: true });
}
