export function clearChildFilters(form, order, changed) {
    const position = order.indexOf(changed);
    if (position < 0) return;
    for (const name of order.slice(position + 1)) {
        const field = form.elements.namedItem(name);
        if (field?.tagName === 'SELECT') {
            if (field.multiple) [...field.options].forEach(option => { option.selected = false; });
            else field.value = '';
        }
    }
}

export function initializeDependentFilters(form) {
    if (!form.dataset.dependentFilters) return;
    let order = ['date', 'date_from', 'date_to', 'program', 'year_level', 'course_id', 'offering_id', 'section_id', 'section', 'instructor_id', 'room_id', 'schedule_id'];
    let pending = null;
    let version = 0;
    let busy = false;
    const status = document.createElement('p');
    status.className = 'table-secondary';
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    form.append(status);
    const labels = new Map();
    for (const field of form.elements) {
        if (field.tagName === 'SELECT') labels.set(field.name, new Map([...field.options].map(option => [option.value, option.textContent])));
    }
    async function refresh() {
        pending?.abort();
        pending = new AbortController();
        const current = ++version;
        busy = true;
        form.setAttribute('aria-busy', 'true');
        status.textContent = 'Updating related filter options…';
        const url = new URL(form.dataset.filterUrl, location.href);
        url.searchParams.set('source', form.dataset.dependentFilters);
        const values = new Map();
        for (const [name, value] of new FormData(form)) {
            if (value) values.set(name, [...(values.get(name) || []), value]);
        }
        for (const [name, selected] of values) url.searchParams.set(`filters[${name.replace(/\[\]$/, '')}]`, selected.join(','));
        try {
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: pending.signal });
            if (!response.ok) throw new Error('Filter options could not load. Retry or refresh this page.');
            const result = await response.json();
            if (current !== version) return;
            order = ['date', 'date_from', 'date_to', ...result.order];
            for (const [name, choices] of Object.entries(result.options)) {
                const field = form.elements.namedItem(name);
                if (field?.tagName !== 'SELECT') continue;
                const existing = labels.get(name) || new Map();
                const selected = result.selected[name] || '';
                const placeholder = existing.get('') || 'All';
                const options = choices.map(choice => new Option(existing.get(choice.value) || choice.label, choice.value));
                field.replaceChildren(...(field.multiple ? [] : [new Option(placeholder, '')]), ...options);
                if (field.multiple) [...field.options].forEach(option => { option.selected = selected.includes(option.value); });
                else field.value = selected;
            }
            status.textContent = 'Related options updated. Apply filters to update the records.';
        } catch (error) {
            if (current === version && error.name !== 'AbortError') status.textContent = error.message;
        } finally {
            if (current === version) { busy = false; form.removeAttribute('aria-busy'); }
        }
    }
    form.addEventListener('change', event => {
        const field = event.target;
        if (!order.includes(field.name)) return;
        event.stopImmediatePropagation();
        clearChildFilters(form, order, field.name);
        refresh();
    }, true);
    form.addEventListener('submit', event => {
        if (!busy) return;
        event.preventDefault();
        status.textContent = 'Please wait for the related options to finish updating, then apply filters.';
    });
    refresh();
}
