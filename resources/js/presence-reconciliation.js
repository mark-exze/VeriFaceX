const root = document.querySelector('[data-presence-reconciliation]');
if (root) {
    const stateUrl = root.dataset.stateUrl;
    const confirmUrl = root.dataset.confirmUrl;
    const sessionId = Number(root.dataset.sessionId);
    const csrf = root.dataset.csrfToken;
    const statusNode = root.querySelector('[data-presence-status]');
    const countNode = root.querySelector('[data-presence-count]');
    const rosterNode = root.querySelector('[data-presence-roster]');
    const pendingNode = root.querySelector('[data-presence-pending]');
    let stopped = false;
    let busy = false;

    const cell = (row, value) => {
        const node = document.createElement('td');
        node.textContent = String(value ?? '—');
        row.append(node);
        return node;
    };

    const setStatus = (message) => { statusNode.textContent = message; };

    const render = (data) => {
        countNode.textContent = String(data.confirmed_inside ?? 0);
        rosterNode.replaceChildren();
        pendingNode.replaceChildren();

        for (const student of (data.verified_students || [])) {
            const row = document.createElement('tr');
            cell(row, student.university_id);
            cell(row, student.student_name);
            cell(row, student.presence);
            rosterNode.append(row);
        }

        for (const event of (data.pending_crossings || [])) {
            const row = document.createElement('tr');
            cell(row, event.occupancy_log_id);
            cell(row, event.direction);
            cell(row, event.observed_at ? new Date(event.observed_at).toLocaleTimeString() : '—');
            const chooserCell = document.createElement('td');
            const chooser = document.createElement('select');
            chooser.className = 'form-input';
            chooser.setAttribute('aria-label', 'Verified student for crossing ' + event.occupancy_log_id);
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = 'Choose after observing identity';
            chooser.append(empty);
            for (const candidate of event.candidates || []) {
                const option = document.createElement('option');
                option.value = String(candidate.user_id);
                const evidence = candidate.camera_b_face_conflict
                    ? ' · Camera B suggests a different face'
                    : candidate.camera_b_face_consistent
                        ? ' · Camera B face consistent'
                        : candidate.nearby_verification ? ' · nearby scan' : ' · needs review';
                option.textContent = candidate.student_name + ' (' + candidate.university_id + ')' + evidence;
                chooser.append(option);
            }
            chooserCell.append(chooser);
            row.append(chooserCell);

            const actionCell = document.createElement('td');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-secondary';
            button.textContent = 'Confirm observed person';
            button.disabled = true;
            chooser.addEventListener('change', () => { button.disabled = !chooser.value || busy; });
            button.addEventListener('click', async () => {
                if (!chooser.value || busy) return;
                busy = true;
                button.disabled = true;
                setStatus('Saving instructor-confirmed crossing…');
                try {
                    const response = await fetch(confirmUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({
                            attendance_session_id: sessionId,
                            occupancy_log_id: event.occupancy_log_id,
                            user_id: Number(chooser.value),
                        }),
                    });
                    const json = await response.json();
                    if (!response.ok) {
                        throw new Error(Object.values(json.errors || {}).flat()[0] || json.message || 'Confirmation failed.');
                    }
                    setStatus('Identity association confirmed by instructor.');
                    await refresh();
                } catch (error) {
                    setStatus(error.message || 'Could not confirm the association.');
                } finally {
                    busy = false;
                    button.disabled = !chooser.value;
                }
            });
            actionCell.append(button);
            row.append(actionCell);
            pendingNode.append(row);
        }
        if (!(data.pending_crossings || []).length) {
            const row = document.createElement('tr');
            const item = document.createElement('td');
            item.colSpan = 5;
            item.textContent = 'No unresolved crossings among recent events.';
            row.append(item);
            pendingNode.append(row);
        }
    };

    const refresh = async () => {
        if (stopped) return;
        const response = await fetch(stateUrl, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('Live presence data is unavailable.');
        render(await response.json());
    };

    const poll = async () => {
        if (stopped || busy) return;
        try { await refresh(); } catch (error) { setStatus(error.message || 'Unable to refresh presence.'); }
    };
    poll();
    const interval = window.setInterval(poll, 5000);
    window.addEventListener('pagehide', () => { stopped = true; clearInterval(interval); }, { once: true });
}
