export function matchingStudentRows(rows, selections) {
    return rows.filter(row => Object.entries(selections).every(([key, value]) => !value || row.dataset[key] === value));
}

export function initializeEnrollmentStudentFilters(root = document) {
    root.querySelectorAll('[data-enrollment-student-filters]').forEach(panel => {
        if (panel.dataset.initialized) return;
        panel.dataset.initialized = 'true';
        const form = panel.closest('form');
        const rows = [...form.querySelectorAll(panel.dataset.enrollmentStudentFilters || '[data-section-student]')];
        const fields = [...panel.querySelectorAll('[data-student-filter]')];
        function update(changed = -1) {
            fields.slice(changed + 1).forEach(field => { if (changed >= 0) field.value = ''; });
            const parents = {};
            for (const field of fields) {
                const key = field.dataset.studentFilter;
                const selected = field.value;
                const label = field.options[0].textContent;
                const values = [...new Set(matchingStudentRows(rows, parents).map(row => row.dataset[key]).filter(Boolean))]
                    .sort((a, b) => a.localeCompare(b, undefined, {numeric: true}));
                field.replaceChildren(new Option(label, ''), ...values.map(value => new Option(key === 'year' ? `Year ${value}` : value, value)));
                field.value = values.includes(selected) ? selected : '';
                parents[key] = field.value;
            }
            const matching = new Set(matchingStudentRows(rows, parents));
            rows.forEach(row => { row.dataset.filterExcluded = String(!matching.has(row)); });
            form.dispatchEvent(new Event('enrollment:filters-changed'));
        }
        fields.forEach((field, index) => field.addEventListener('change', () => update(index)));
        panel.querySelector('[data-clear-student-filters]').addEventListener('click', () => {
            fields.forEach(field => { field.value = ''; });
            update();
        });
        update();
    });
}
