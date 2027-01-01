import { attachCameraTracks, closePeer, completeDescription } from './streaming/peer';

const root = document.querySelector('[data-camera-sharing]');
if (root) {
    const publisher = root.dataset.mode === 'publisher';
    const start = root.querySelector('[data-stream-start]');
    const stop = root.querySelector('[data-stream-stop]');
    const status = root.querySelector('[data-stream-status]');
    let client;
    const peers = new Map();
    let running = false;
    let busy = false;
    let starting = false;
    let timer;
    let generation = 0;
    let sourceTracks = [];
    let iceServers = [];
    let lastAuthorized = 0;
    let connectionDeadline;

    async function exchange(action, data = {}, keepalive = false) {
        const response = await fetch(root.dataset.url, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', keepalive, signal: AbortSignal.timeout(12000),
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ action, client, ...data }),
        });
        if (!response.ok) {
            const result = await response.json().catch(() => ({}));
            throw new Error(result.message || 'Sharing authorization or connection failed. Sign in again and retry.');
        }
        const result = await response.json();
        lastAuthorized = Date.now();
        return result;
    }

    function reset(message = 'Sharing stopped.') {
        running = false;
        generation++;
        clearTimeout(timer);
        clearTimeout(connectionDeadline);
        peers.forEach(closePeer);
        peers.clear();
        if (!publisher) root.querySelectorAll('video').forEach(video => { video.srcObject = null; });
        start.disabled = false;
        stop.disabled = true;
        status.textContent = message;
    }

    async function end(message, notify = true) {
        const active = running;
        reset(message);
        if (active && notify) await exchange(publisher ? 'stop' : 'leave', {}, true).catch(() => {});
    }

    function makePeer(id) {
        const peer = new RTCPeerConnection({ iceServers, bundlePolicy: 'max-bundle' });
        const connection = { peer, clones: [] };
        peers.set(id, connection);
        peer.onconnectionstatechange = () => {
            if (!running) return;
            if (peer.connectionState === 'failed' || peer.connectionState === 'disconnected') {
                if (publisher) closePeer(connection);
                else end('Video connection lost. Reconnect; a TURN relay may be needed on this network.');
            } else if (!publisher && peer.connectionState === 'connected') {
                clearTimeout(connectionDeadline);
                status.textContent = 'Live · View only · Camera A and Camera B · No audio';
            }
        };
        return connection;
    }

    async function tick() {
        if (!running || busy) return;
        busy = true;
        const activeGeneration = generation;
        try {
            const state = await exchange(publisher ? 'publish' : 'watch');
            if (!running || generation !== activeGeneration) return;
            if (publisher) {
                const currentTracks = ['attendanceFaceVideo', 'occupancyVideo'].map(id => document.getElementById(id)?.srcObject?.getVideoTracks()[0]);
                if (currentTracks.some((track, index) => track !== sourceTracks[index] || track?.readyState !== 'live')) {
                    throw new Error('Camera source changed. Restart sharing after both cameras are ready.');
                }
                const viewers = state.viewers;
                for (const [id, connection] of peers) {
                    if (!viewers.some(viewer => viewer.id === id)) { closePeer(connection); peers.delete(id); }
                }
                for (const viewer of viewers) {
                    if (peers.has(viewer.id)) continue;
                    const connection = makePeer(viewer.id);
                    let sdp;
                    try {
                        await connection.peer.setRemoteDescription({ type: 'offer', sdp: viewer.offer });
                        connection.clones = await attachCameraTracks(connection.peer, ['attendanceFaceVideo', 'occupancyVideo'].map(id => document.getElementById(id)?.srcObject));
                        if (!running || generation !== activeGeneration) { closePeer(connection); return; }
                        sdp = await completeDescription(connection.peer, 'answer');
                    } catch {
                        closePeer(connection);
                        continue;
                    }
                    if (!running || generation !== activeGeneration) return;
                    await exchange('answer', { viewer: viewer.id, sdp });
                }
                status.textContent = `Sharing · ${viewers.length} authorized viewer(s) · No audio`;
            } else if (state.answer) {
                const connection = peers.get('viewer');
                if (!connection.peer.remoteDescription) await connection.peer.setRemoteDescription({ type: 'answer', sdp: state.answer });
            }
        } catch (error) {
            await end(error.message);
        } finally {
            busy = false;
            if (running && generation === activeGeneration) timer = setTimeout(tick, 5000);
        }
    }

    start.addEventListener('click', async () => {
        if (running || busy || starting) return;
        starting = true;
        client = crypto.randomUUID();
        start.disabled = true;
        stop.disabled = false;
        status.textContent = 'Preparing secure video connection…';
        const activeGeneration = ++generation;
        try {
            if (!window.isSecureContext || !window.RTCPeerConnection) throw new Error('Use a current browser over HTTPS to share or view cameras.');
            iceServers = (await exchange('config')).iceServers;
            if (generation !== activeGeneration) return;
            if (publisher) {
                sourceTracks = ['attendanceFaceVideo', 'occupancyVideo'].map(id => document.getElementById(id)?.srcObject?.getVideoTracks()[0]);
                if (sourceTracks.some(track => track?.readyState !== 'live')) throw new Error('Start both cameras before sharing.');
                await exchange('start');
                if (generation !== activeGeneration) { await exchange('stop'); return; }
                running = true;
            } else {
                running = true;
                const connection = makePeer('viewer');
                connection.peer.addTransceiver('video', { direction: 'recvonly' });
                connection.peer.addTransceiver('video', { direction: 'recvonly' });
                connection.peer.ontrack = event => {
                    const index = connection.peer.getTransceivers().indexOf(event.transceiver);
                    const video = root.querySelector(`[data-stream-camera="${index}"]`);
                    if (video) { video.srcObject = new MediaStream([event.track]); video.play().catch(() => {}); }
                };
                const sdp = await completeDescription(connection.peer, 'offer');
                if (!running || generation !== activeGeneration) return;
                await exchange('join', { sdp });
                connectionDeadline = setTimeout(() => {
                    if (running && connection.peer.connectionState !== 'connected') end('Video could not connect. Retry or ask the administrator to configure a TURN relay.');
                }, 25000);
            }
            if (generation !== activeGeneration) { await exchange(publisher ? 'stop' : 'leave'); return; }
            stop.disabled = false;
            status.textContent = publisher ? 'Sharing · Waiting for authorized viewers' : 'Connecting to the station…';
            tick();
        } catch (error) {
            if (generation === activeGeneration) await end(error.message);
        } finally {
            starting = false;
            if (!running) start.disabled = false;
        }
    });
    stop.addEventListener('click', () => end(publisher ? 'Sharing stopped.' : 'Disconnected.'));
    window.addEventListener('verifacex:camera-devices-swapped', () => {
        if (publisher && (running || starting)) end('Camera devices swapped. Start sharing again when both cameras are ready.');
    });
    for (const event of ['pagehide', 'verifacex:logout', 'verifacex:session-closed']) {
        window.addEventListener(event, () => end('Sharing ended.'));
    }
    document.querySelector('#logout-form')?.addEventListener('submit', () => end('Signed out.'));
    const watchdog = setInterval(() => {
        if (running && Date.now() - lastAuthorized > 35000) end('Authorization check expired. Reconnect to continue viewing.');
    }, 1000);
    window.addEventListener('pagehide', () => clearInterval(watchdog), { once: true });
}
