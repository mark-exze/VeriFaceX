import { initializeDependentFilters } from './dependent-filters.js';

// Read-only GET filters only. Context fields such as offering_id and report
// remain intact; only pagination is restarted when applying new criteria.
export function initializeFilterForms(root = document) {
    root.querySelectorAll('form[method="GET"], form[method="get"]').forEach(form => {
        if (form.dataset.filterEnhanced) return;
        form.dataset.filterEnhanced = 'true';
        initializeDependentFilters(form);
        const start = form.elements.namedItem('date_from');
        const end = form.elements.namedItem('date_to');
        const syncDates = () => {
            if (!start || !end) return;
            end.min = start.value || '';
            start.max = end.value || '';
            end.setCustomValidity(start.value && end.value && end.value < start.value
                ? 'Choose an end date on or after the start date.' : '');
        };
        start?.addEventListener('input', syncDates);
        end?.addEventListener('input', syncDates);
        syncDates();
        form.addEventListener('submit', event => {
            syncDates();
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
                return;
            }
            Array.from(form.elements).forEach(field => {
                if (field.type === 'hidden' && field.name !== 'per_page' && /^(?:page|.*_page)$/.test(field.name)) field.disabled = true;
            });
        });
    });
}
