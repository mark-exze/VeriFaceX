import { initializeEnrollmentStudentFilters } from './enrollment-student-filters.js';
import { createTablePrintController, initializeTableDetailDialogs } from './table-details.js';
import { initializeFilterForms } from './filter-forms.js';

const tablePrintController = createTablePrintController(document);
initializeTableDetailDialogs(document);
window.addEventListener('beforeprint', tablePrintController.expand);
window.addEventListener('afterprint', tablePrintController.restore);

const AUTO_SEARCH_SELECTOR = 'form[method="GET"], form[method="get"]';
const DEBOUNCE_DELAY = 450;
const SIDEBAR_SCROLL_KEY = 'verifacex.sidebar.scrollTop';
const initializedSearchInputs = new WeakSet();
let sidebarInitialized = false;

const initializeSidebarPosition = () => {
    const sidebar = document.querySelector('.sidebar .nav-menu');
    if (!sidebar || sidebarInitialized) return;
    sidebarInitialized = true;

    const savedPosition = Number.parseInt(sessionStorage.getItem(SIDEBAR_SCROLL_KEY) || '0', 10);
    let scrollTimer;
    if (Number.isFinite(savedPosition) && savedPosition > 0) {
        window.requestAnimationFrame(() => {
            sidebar.scrollTop = savedPosition;
        });
    }

    const saveSidebarPosition = () => {
        sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(Math.round(sidebar.scrollTop)));
    };
    sidebar.addEventListener('scroll', () => {
        window.clearTimeout(scrollTimer);
        scrollTimer = window.setTimeout(saveSidebarPosition, 80);
    }, { passive: true });
    sidebar.addEventListener('click', (event) => {
        if (event.target.closest('a[href]')) saveSidebarPosition();
    });
    window.addEventListener('pagehide', saveSidebarPosition);
};

const initializeAutoSearch = (container = document) => {
    container.querySelectorAll(AUTO_SEARCH_SELECTOR).forEach((form) => {
        // Search can be outside the collapsible form while retaining its HTML
        // form association, so use elements rather than descendant selectors.
        const input = form.elements.namedItem('search') || form.elements.namedItem('audit_search');
        if (!input || input.disabled || input.readOnly || initializedSearchInputs.has(input)) return;
        initializedSearchInputs.add(input);

        let timer;
        let composing = false;
        let submittedValue = input.value;
        const submitSearch = () => {
            window.clearTimeout(timer);
            if (input.value === submittedValue) return;
            if (!form.checkValidity()) return;
            submittedValue = input.value;
            form.requestSubmit();
        };

        input.setAttribute('autocomplete', 'off');
        input.setAttribute('aria-label', input.getAttribute('aria-label') || input.placeholder || 'Search');
        input.addEventListener('compositionstart', () => {
            composing = true;
        });
        input.addEventListener('compositionend', () => {
            composing = false;
            timer = window.setTimeout(submitSearch, DEBOUNCE_DELAY);
        });
        input.addEventListener('input', () => {
            if (composing) return;
            window.clearTimeout(timer);
            timer = window.setTimeout(submitSearch, DEBOUNCE_DELAY);
        });
        input.addEventListener('search', submitSearch);
        // An explicit Apply or select change supersedes a pending search timer.
        form.addEventListener('submit', () => window.clearTimeout(timer));
    });
};

const initializePageEnhancements = (container = document) => {
    initializeSidebarPosition();
    initializeFilterForms(container);
    initializeEnrollmentStudentFilters(container);
    initializeAutoSearch(container);
};

document.addEventListener('DOMContentLoaded', () => initializePageEnhancements());
document.addEventListener('verifacex:page-mounted', (event) => {
    initializePageEnhancements(event.detail?.container || document);
});
