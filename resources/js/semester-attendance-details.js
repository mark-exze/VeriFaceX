export function initializeAttendanceDetails(root = document, viewport = window, fetcher = fetch) {
    const dialog = root.getElementById('attendanceDetailsDialog');
    if (!dialog || dialog.dataset.initialized) return;
    dialog.dataset.initialized = 'true';
    const rows = root.getElementById('attendanceDetailsRows');
    const message = root.getElementById('attendanceDetailsMessage');
    const previous = root.getElementById('attendanceDetailsPrevious');
    const next = root.getElementById('attendanceDetailsNext');
    let opener, savedScroll, url, pending, page = 1, generation = 0;

    async function load(targetPage) {
        pending?.abort();
        pending = new AbortController();
        const requestGeneration = ++generation;
        previous.disabled = next.disabled = true;
        rows.replaceChildren();
        message.textContent = 'Loading attendance records…';
        const endpoint = new URL(url, viewport.location.href);
        endpoint.searchParams.set('page', String(targetPage));
        try {
            const response = await fetcher(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: pending.signal });
            if (!response.ok) throw new Error(response.status === 401 ? 'Sign in again to view attendance details.' : 'Attendance details could not be loaded. Close this window and try again.');
            const payload = await response.json();
            if (!dialog.open || requestGeneration !== generation) return;
            for (const record of payload.records) {
                const row = root.createElement('tr');
                for (const value of [record.date, record.time, record.status, `${record.course} · ${record.section}\nSession ${record.session} · ${record.room}`]) {
                    const cell = root.createElement('td');
                    cell.textContent = value;
                    row.append(cell);
                }
                rows.append(row);
            }
            page = payload.page;
            message.textContent = `${payload.total} recorded attendance entries. Times use ${payload.timezone}.`;
            root.getElementById('attendanceDetailsPage').textContent = `Page ${page} of ${payload.last_page}`;
            previous.disabled = page <= 1;
            next.disabled = page >= payload.last_page;
        } catch (error) {
            if (error.name !== 'AbortError' && dialog.open && requestGeneration === generation) message.textContent = error.message;
        }
    }
    root.querySelectorAll('[data-attendance-details]').forEach(button => button.addEventListener('click', () => {
        opener = button;
        savedScroll = { left: viewport.scrollX, top: viewport.scrollY };
        url = button.dataset.detailsUrl;
        root.getElementById('attendanceDetailsStudent').textContent = button.dataset.student;
        root.getElementById('attendanceDetailsPage').textContent = '';
        dialog.showModal();
        load(1);
    }));
    dialog.querySelector('[data-close-attendance-details]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        ++generation;
        pending?.abort();
        opener?.focus({ preventScroll: true });
        if (savedScroll) viewport.scrollTo({ ...savedScroll, behavior: 'instant' });
    });
    previous.addEventListener('click', () => load(page - 1));
    next.addEventListener('click', () => load(page + 1));
}

if (typeof document !== 'undefined') initializeAttendanceDetails();
