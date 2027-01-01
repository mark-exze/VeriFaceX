export function uniqueEvents(events) {
    return [...new Map(events.map(event => [event.id, event])).values()]
        .sort((a, b) => String(b.occurred_at).localeCompare(String(a.occurred_at)) || b.id.localeCompare(a.id));
}

export function displayTime(value) {
    if (!value) return 'Not recorded';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? 'Not recorded' : date.toLocaleString();
}

export function initializeAdminMonitor(root, { fetcher = fetch, interval = 5000 } = {}) {
    let page = 1, busy = false, stopped = false, lastSuccess = 0;
    const connection = root.querySelector('#monitorConnection');
    const previous = root.querySelector('#monitorPrevious');
    const next = root.querySelector('#monitorNext');
    const tbody = root.querySelector('#monitorEvents');
    let eventSignature = '';
    let responseEtag = null;
    let responseUrl = null;
    const set = (element, value) => {
        const text = value === null || value === undefined ? 'No data' : String(value);
        if (element && element.textContent !== text) element.textContent = text;
    };
    function render(state) {
        set(root.querySelector('#monitorUpdated'), displayTime(state.updated_at));
        set(root.querySelector('#monitorActivity'), state.activity_status);
        set(root.querySelector('#monitorReceived'), displayTime(state.last_received_at));
        set(root.querySelector('#monitorComparison'), state.comparison?.occupancy === null || !state.comparison ? 'No data' : `${state.comparison.attendance} attendance / ${state.comparison.occupancy} occupancy · ${state.comparison.status}`);
        set(root.querySelector('#monitorAttention'), state.attention?.label ?? 'No Data');
        const reasons = root.querySelector('#monitorAttentionReasons');
        if (reasons && reasons.dataset.signature !== JSON.stringify(state.attention?.reasons)) {
            reasons.dataset.signature = JSON.stringify(state.attention?.reasons);
            reasons.replaceChildren(...(state.attention?.reasons ?? []).map(reason => { const item = document.createElement('li'); item.textContent = reason; return item; }));
        }
        set(root.querySelector('#monitorScope'), state.scope);
        set(root.querySelector('#monitorPage'), `Page ${page} · latest 100 events maximum`);
        for (const element of root.querySelectorAll('[data-context]')) {
            const key = element.dataset.context;
            set(element, key === 'room' ? state.room : key.startsWith('camera')
                ? `${state[key === 'cameraA' ? 'camera_a' : 'camera_b'].registered ? 'Registered' : 'Not registered'} · connectivity: No data`
                : state.context[key]);
        }
        for (const element of root.querySelectorAll('[data-metric]')) {
            const key = element.dataset.metric;
            set(element, key === 'recorded' ? state.metrics.recorded : key === 'alerts' ? (state.attention?.status === 'needs_review' ? 'Needs Review' : state.attention?.label ?? 'No Data') : key === 'attendance' ? `${state.metrics.present} / ${state.metrics.late}` : key === 'crossings' ? `${state.metrics.entries} / ${state.metrics.exits}` : state.metrics[key]);
        }
        for (const element of root.querySelectorAll('[data-camera-a]')) {
            const key = element.dataset.cameraA;
            set(element, key === 'last_activity' ? displayTime(state.camera_a[key]) : state.camera_a[key]);
        }
        for (const element of root.querySelectorAll('[data-camera-b]')) {
            const key = element.dataset.cameraB;
            set(element, key === 'last_activity' ? displayTime(state.camera_b[key]) : (state.camera_b[key] ?? state.metrics[key]));
        }
        for (const element of root.querySelectorAll('[data-comparison]')) set(element, state.comparison ? state.comparison[element.dataset.comparison] : 'No active session data');
        const events = uniqueEvents(state.events);
        const signature = JSON.stringify(events);
        if (eventSignature !== signature) {
            eventSignature = signature;
            tbody.replaceChildren();
            for (const event of events) {
                const row = document.createElement('tr');
                for (const text of [displayTime(event.occurred_at), event.event, event.student ?? '—', event.source === 'Camera B' ? (event.event === 'Person entered' ? 'Entry' : 'Exit') : event.result === 'Accepted' ? 'Verified' : event.result]) {
                    const cell = document.createElement('td');
                    cell.textContent = text;
                    if (row.children.length === 3) { const badge = document.createElement('span'); badge.className = 'status-badge ' + (['Rejected','Error'].includes(text) ? 'status-inactive' : 'status-active'); badge.textContent = text; cell.replaceChildren(badge); }
                    row.append(cell);
                }
                const note = document.createElement('small');
                note.className = 'live-feed-note';
                note.textContent = event.delayed ? `Delayed event · ${event.delay_seconds}s` : event.provenance;
                note.title = `${event.provenance} · received ${displayTime(event.received_at)}`;
                row.firstElementChild.append(note);
                tbody.append(row);
            }
            if (!events.length) {
                const row = document.createElement('tr'), cell = document.createElement('td');
                cell.colSpan = 4; cell.className = 'empty-state'; cell.textContent = 'No operational events recorded for this selection.';
                row.append(cell); tbody.append(row);
            }
        }
        previous.disabled = page <= 1;
        next.disabled = !state.has_more;
    }
    async function refresh() {
        if (busy || stopped || document.hidden) return;
        busy = true;
        root.setAttribute('aria-busy', 'true');
        try {
            const url = new URL(root.dataset.url, location.origin);
            url.searchParams.set('page', String(page));
            const headers = { Accept: 'application/json' };
            if (responseEtag && responseUrl === url.href) headers['If-None-Match'] = responseEtag;
            const response = await fetcher(url, { credentials: 'same-origin', headers, cache: 'no-store', signal: AbortSignal.timeout(10000) });
            if (response.status === 304) {
                lastSuccess = Date.now();
                set(connection, 'Updates connected');
                return;
            }
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Monitoring unavailable');
            const state = await response.json();
            responseEtag = response.headers.get('etag');
            responseUrl = url.href;
            render(state); lastSuccess = Date.now();
            set(connection, 'Updates connected');
        } catch {
            set(connection, 'Updates disconnected · showing previous records');
        } finally { busy = false; root.setAttribute('aria-busy', 'false'); }
    }
    try { render(JSON.parse(root.querySelector('#initialMonitoringState').textContent)); } catch { set(connection, 'Waiting for monitoring records'); }
    previous.addEventListener('click', () => { if (!busy && page > 1) { page--; refresh(); } });
    next.addEventListener('click', () => { if (!busy && page < 5) { page++; refresh(); } });
    const reconnect = () => refresh();
    window.addEventListener('online', reconnect);
    document.addEventListener('visibilitychange', reconnect);
    const timer = setInterval(() => {
        if (lastSuccess && Date.now() - lastSuccess > interval * 3) set(connection, 'Stale connection · waiting for an update');
        refresh();
    }, interval);
    refresh();
    return () => { stopped = true; clearInterval(timer); window.removeEventListener('online', reconnect); document.removeEventListener('visibilitychange', reconnect); };
}

if (typeof document !== 'undefined') {
    const root = document.getElementById('adminLiveMonitor');
    if (root) {
        const cleanup = initializeAdminMonitor(root);
        window.addEventListener('pagehide', cleanup, { once: true });
    }
}
