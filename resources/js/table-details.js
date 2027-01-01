// Preserve complete audit/report information in print without making the
// on-screen tables permanently expand after the print dialog closes.
export function createTablePrintController(root) {
    const temporarilyOpened = new Set();
    const temporarilyShownRows = new Set();

    return {
        expand() {
            root.querySelectorAll('details.table-row-details:not([open])').forEach((detail) => {
                temporarilyOpened.add(detail);
                detail.open = true;
            });
            root.querySelectorAll('[data-student-details-row][hidden], [data-schedule-details-row][hidden], .course-detail-row[hidden]').forEach((row) => {
                temporarilyShownRows.add(row);
                row.hidden = false;
            });
        },
        restore() {
            temporarilyOpened.forEach((detail) => { detail.open = false; });
            temporarilyOpened.clear();
            temporarilyShownRows.forEach((row) => { row.hidden = true; });
            temporarilyShownRows.clear();
        },
    };
}

export function initializeTableDetailDialogs(root) {
    const inlineTrigger = 'details.table-row-details > summary, details.evaluation-record > summary';
    const rowTrigger = '[data-detail-source]';
    let dialog;
    let content;
    let title;
    let restore;

    const restoreContent = () => {
        restore?.();
        restore = null;
    };

    const close = () => {
        if (dialog?.open) dialog.close();
        restoreContent();
    };

    const createDialog = () => {
        dialog = root.createElement('dialog');
        dialog.className = 'table-detail-dialog';
        dialog.setAttribute('aria-labelledby', 'table-detail-dialog-title');
        dialog.innerHTML = `
            <header class="table-detail-dialog-header">
                <h2 id="table-detail-dialog-title"></h2>
                <button type="button" class="btn btn-secondary" data-close-table-detail autofocus>Close</button>
            </header>
            <div class="table-detail-dialog-content"></div>`;
        title = dialog.querySelector('h2');
        content = dialog.querySelector('.table-detail-dialog-content');
        let pointerStartedOutside = false;
        const isOutside = (event) => {
            const bounds = dialog.getBoundingClientRect();
            return event.target === dialog && (event.clientX < bounds.left || event.clientX >= bounds.right
                || event.clientY < bounds.top || event.clientY >= bounds.bottom);
        };
        dialog.addEventListener('pointerdown', (event) => {
            pointerStartedOutside = isOutside(event);
        });
        dialog.addEventListener('click', (event) => {
            if (dialog.classList.contains('student-detail-dialog') && pointerStartedOutside && isOutside(event)) close();
            pointerStartedOutside = false;
        });
        dialog.addEventListener('close', () => { if (!dialog.open) restoreContent(); });
        root.body.append(dialog);
    };

    root.addEventListener('click', (event) => {
        if (event.defaultPrevented) return;
        if (event.target.closest('[data-close-table-detail]') && dialog?.contains(event.target)) {
            close();
            return;
        }

        let trigger = event.target.closest(`${inlineTrigger}, ${rowTrigger}`);
        if (!trigger && !event.target.closest('a,button,input,select,textarea,label,summary,details,[role="button"],[contenteditable="true"]')
            && !root.getSelection()?.toString()) {
            trigger = event.target.closest('[data-student-summary-row], [data-schedule-summary-row]')?.querySelector(rowTrigger);
        }
        if (!trigger) return;

        const sourceRow = trigger.dataset.detailSource && root.getElementById(trigger.dataset.detailSource);
        const source = sourceRow ? sourceRow.querySelector('td') : trigger.closest('details');
        if (!source) return;
        if (!dialog) createDialog();
        if (typeof dialog.showModal !== 'function') return;

        event.preventDefault();
        close();
        const nodes = Array.from(source.childNodes).filter(node => node !== trigger);
        content.className = 'table-detail-dialog-content';
        if (!sourceRow) content.classList.add(...source.classList);
        title.textContent = trigger.dataset.detailTitle || trigger.textContent.trim();
        // Move the actual elements so actions keep their form associations, IDs and listeners.
        content.append(...nodes);
        dialog.classList.toggle('report-detail-dialog', Boolean(trigger.closest('.report-page')));
        dialog.classList.toggle('student-detail-dialog', Boolean(content.querySelector('.student-detail-fields')));
        restore = () => source.append(...nodes);
        trigger.focus({ preventScroll: true });
        dialog.showModal();
    }, true);

    root.defaultView.addEventListener('beforeprint', close);
}
