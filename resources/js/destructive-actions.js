const dialog = document.getElementById('destructiveActionDialog');
const candidates = /^\/(?:admin\/(?:data-management\/[a-z_]+(?:\/(?:archive|restore))?|students\/(?:\d+(?:\/reactivate)?|bulk-deactivate|bulk-reactivate)|faculty\/(?:\d+(?:\/reactivate)?|bulk-status)|(?:courses|rooms|schedules)\/\d+(?:\/(?:deactivate|reactivate))?|course-offerings\/\d+|enrollments\/\d+|face-enrollment\/\d+|face-reenrollment-requests\/\d+\/(?:approve|reject))|(?:instructor|admin\/teaching)\/(?:courses\/\d+(?:\/deactivate)?|schedules\/\d+\/(?:deactivate|reactivate)|enrollment(?:\/\d+)?|attendance-sessions\/\d+\/cancel))\/?$/;
let active = false;
const controls = dialog ? {
    form: document.getElementById('destructiveConfirmationForm'),
    cancel: document.getElementById('destructiveActionCancel'),
    accept: document.getElementById('destructiveActionAccept'),
    password: document.getElementById('destructivePassword'),
    phrase: document.getElementById('destructivePhrase'),
    error: document.getElementById('destructiveActionError'),
} : null;

function showError(message) {
    controls.error.textContent = message;
    controls.error.hidden = false;
}

function previewData(body) {
    const allowed = ['status', 'offering_id', 'student_ids', 'instructor_ids', 'remove_ids', 'record_ids'];
    if (!(body instanceof FormData)) return Object.fromEntries(Object.entries(body).filter(([key]) => allowed.includes(key)));
    const data = {};
    for (const key of allowed) {
        if (body.has(key + '[]')) data[key] = body.getAll(key + '[]');
        else if (body.has(key)) data[key] = body.get(key);
    }
    return data;
}

export async function guardedFetch(url, options, unprotected = null) {
    if (!dialog || !candidates.test(new URL(url, location.href).pathname)) return fetch(url, options);
    if (active) throw new Error('Finish the current confirmation first.');
    active = true;
    const body = options.body instanceof FormData ? options.body : JSON.parse(options.body || '{}');
    const csrf = options.headers?.['X-CSRF-TOKEN'] || body.get?.('_token') || document.querySelector('meta[name="csrf-token"]')?.content;
    try {
        const response = await fetch(dialog.dataset.previewUrl, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ url, method: String(body.get?.('_method') || options.method).toUpperCase(), data: previewData(body) }),
        });
        const preview = await response.json();
        if (!response.ok) throw new Error(Object.values(preview.errors || {}).flat()[0] || preview.message || 'Unable to review this action.');
        if (!preview.required) return unprotected ? unprotected() : fetch(url, options);
        // Retire an older page-specific confirmation before presenting the authoritative impact.
        document.querySelectorAll('.modal.show').forEach(modal => modal.classList.remove('show'));
        document.querySelectorAll('dialog[open]').forEach(modal => modal.close());
        const { plan } = preview;
        document.getElementById('destructiveActionTitle').textContent = plan.title;
        document.getElementById('destructiveActionRecord').textContent = plan.label;
        document.getElementById('destructiveActionSummary').textContent = plan.consequence;
        document.getElementById('destructiveActionCount').textContent = `${plan.count} record(s) affected from ${plan.selected_count} selected.`;
        const related = document.getElementById('destructiveActionRelated');
        const relatedLabels = { face_embeddings: 'Face templates', face_images: 'Reference images' };
        related.replaceChildren(...Object.entries(plan.related).map(([name, count]) => {
            const item = document.createElement('li');
            item.textContent = `${relatedLabels[name] || name.replaceAll('_', ' ')} · ${count} ${plan.related_effects?.[name] || 'preserved'}`;
            return item;
        }));
        document.getElementById('destructivePasswordLabel').hidden = !plan.password_required;
        controls.password.required = plan.password_required;
        document.getElementById('destructivePhraseLabel').hidden = !plan.confirmation_phrase;
        document.getElementById('destructivePhrasePrompt').textContent = plan.confirmation_phrase ? `Type ${plan.confirmation_phrase} to continue` : '';
        controls.phrase.required = Boolean(plan.confirmation_phrase);
        controls.accept.textContent = plan.title;
        const faceApproval = plan.action === 'admin.face-reenrollment-requests.approve';
        controls.accept.classList.toggle('btn-primary', faceApproval);
        controls.accept.classList.toggle('btn-danger', !faceApproval);
        controls.error.hidden = true;
        controls.accept.disabled = false;
        dialog.showModal();
        controls.cancel.focus();
        return await new Promise((resolve, reject) => {
            let submitting = false;
            const close = () => {
                controls.password.value = '';
                controls.phrase.value = '';
                controls.form.removeEventListener('submit', submit);
                reject(new Error('Action cancelled.'));
            };
            const submit = async event => {
                event.preventDefault();
                if (submitting) return;
                submitting = true;
                controls.accept.disabled = true;
                controls.cancel.disabled = true;
                const fields = { deletion_token: preview.token, current_password: controls.password.value, deletion_confirmation: controls.phrase.value };
                const payload = body instanceof FormData ? new FormData() : { ...body };
                if (body instanceof FormData) for (const [key, value] of body) payload.append(key, value);
                for (const [key, value] of Object.entries(fields)) {
                    if (payload instanceof FormData) payload.set(key, value);
                    else payload[key] = value;
                }
                controls.password.value = '';
                try {
                    const result = await fetch(url, { ...options, body: payload instanceof FormData ? payload : JSON.stringify(payload) });
                    if (!result.ok) {
                        const error = await result.clone().json().catch(() => ({}));
                        showError(Object.values(error.errors || {}).flat()[0] || error.message || 'Action failed. Review the records and try again.');
                        return;
                    }
                    dialog.removeEventListener('close', close);
                    controls.form.removeEventListener('submit', submit);
                    controls.phrase.value = '';
                    dialog.close();
                    resolve(result);
                } catch {
                    showError('Connection lost. Refresh the page to check whether the action completed before retrying.');
                } finally {
                    submitting = false;
                    controls.accept.disabled = false;
                    controls.cancel.disabled = false;
                }
            };
            controls.form.addEventListener('submit', submit);
            dialog.addEventListener('close', close, { once: true });
        });
    } finally {
        active = false;
        controls.password.value = '';
        controls.phrase.value = '';
    }
}

if (dialog) {
    const clearSecrets = () => {
        controls.password.value = '';
        controls.phrase.value = '';
    };
    controls.cancel.addEventListener('click', () => { clearSecrets(); dialog.close(); });
    dialog.addEventListener('cancel', event => {
        if (controls.cancel.disabled) event.preventDefault();
        else clearSecrets();
    });
    dialog.addEventListener('close', clearSecrets);
    document.addEventListener('click', event => {
        const bulk = event.target.closest('[data-open-modal="studentBulkDeactivateModal"], [data-open-modal="studentBulkReactivateModal"]');
        if (bulk) {
            event.preventDefault();
            event.stopImmediatePropagation();
            document.getElementById(bulk.dataset.openModal).querySelector('form').requestSubmit();
            return;
        }
        const trigger = event.target.closest('[data-app-confirm]');
        const form = trigger?.closest('form');
        if (form && candidates.test(new URL(form.action).pathname)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            form.requestSubmit();
        }
    }, true);
    document.addEventListener('submit', async event => {
        const form = event.target;
        if (form === controls.form || form.method.toLowerCase() === 'get' || !candidates.test(new URL(form.action).pathname)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (active) return;
        const body = new FormData(form, event.submitter);
        if (event.submitter?.name === '_method') body.set('_method', event.submitter.value);
        const target = event.submitter?.getAttribute('formaction') || form.action;
        try {
            const headers = { Accept: 'application/json' };
            if (form.hasAttribute('data-refresh-roster')) headers['X-Refresh-Roster'] = '1';
            const options = { method: form.method.toUpperCase(), headers, body };
            const response = await guardedFetch(target, options, () => {
                if (form.hasAttribute('data-refresh-roster')) return fetch(target, options);
                HTMLFormElement.prototype.submit.call(form);
                return null;
            });
            if (!response) return;
            const payload = await response.clone().json().catch(() => ({}));
            if (payload.redirect) location.assign(payload.redirect);
            else if (response.redirected) location.assign(response.url);
            else if (response.ok) location.reload();
            else throw new Error('The form was rejected. Check the values and try again.');
        } catch (error) {
            if (error.message !== 'Action cancelled.') {
                let message = form.querySelector('[data-safeguard-error]');
                if (!message) {
                    message = document.createElement('p');
                    message.dataset.safeguardError = '';
                    message.setAttribute('role', 'alert');
                    message.className = 'alert alert-error';
                    form.prepend(message);
                }
                message.textContent = error.message;
            }
        }
    }, true);
}
