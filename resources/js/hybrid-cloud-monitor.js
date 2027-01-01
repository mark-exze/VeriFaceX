const root = document.getElementById('hybridCloudMonitor');
if (root) {
    let busy = false;
    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        const status = document.getElementById('hybridMonitorStatus');
        try {
            const response = await fetch(root.dataset.stateUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('unavailable');
            const state = await response.json();
            document.getElementById('hybridAttendance').textContent = state.comparison.attendance_count;
            document.getElementById('hybridOccupancy').textContent = state.has_occupancy_data ? state.current_occupancy : 'No events yet';
            document.getElementById('hybridComparison').textContent = state.comparison.status.replaceAll('_', ' ');
            document.getElementById('hybridLastEvent').textContent = state.last_synchronized_at || 'No synchronized events yet';
            status.textContent = `Session ${state.status}. Results refresh every 15 seconds; delayed laboratory events may not appear yet.`;
        } catch {
            status.textContent = 'Unable to refresh. Check your connection or sign in again. Displayed results may be out of date.';
        } finally { busy = false; }
    }
    refresh();
    setInterval(refresh, 15000);
    window.addEventListener('online', refresh);
    document.addEventListener('visibilitychange', refresh);
}
