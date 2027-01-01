export async function completeDescription(peer, type, timeout = 12000) {
    await peer.setLocalDescription(type === 'offer' ? await peer.createOffer() : await peer.createAnswer());
    if (peer.iceGatheringState !== 'complete') {
        await new Promise((resolve, reject) => {
            const finish = () => {
                clearTimeout(timer);
                peer.removeEventListener('icegatheringstatechange', check);
                peer.removeEventListener('connectionstatechange', checkClosed);
            };
            const check = () => {
                if (peer.iceGatheringState === 'complete') { finish(); resolve(); }
            };
            const checkClosed = () => {
                if (peer.connectionState === 'closed') { finish(); reject(new Error('Connection closed.')); }
            };
            const timer = setTimeout(() => { finish(); reject(new Error('Connection setup timed out. Check your STUN/TURN configuration and try again.')); }, timeout);
            peer.addEventListener('icegatheringstatechange', check);
            peer.addEventListener('connectionstatechange', checkClosed);
            check();
            checkClosed();
        });
    }
    return peer.localDescription.sdp;
}

export async function attachCameraTracks(peer, streams) {
    const transceivers = peer.getTransceivers();
    if (transceivers.length !== 2 || streams.length !== 2) throw new Error('Both cameras are required.');
    const clones = [];
    try {
        for (let index = 0; index < 2; index++) {
            const original = streams[index]?.getVideoTracks().find(track => track.readyState === 'live');
            if (!original) throw new Error('Start both cameras before sharing.');
            const clone = original.clone();
            clones.push(clone);
            const transceiver = transceivers[index];
            transceiver.direction = 'sendonly';
            await transceiver.sender.replaceTrack(clone);
            const parameters = transceiver.sender.getParameters();
            parameters.encodings = [{ ...(parameters.encodings?.[0] || {}), maxBitrate: 450000, maxFramerate: 15, scaleResolutionDownBy: 2 }];
            try { await transceiver.sender.setParameters(parameters); } catch { /* Browser-specific encoding limits are optional. */ }
        }
        return clones;
    } catch (error) {
        clones.forEach(track => track.stop());
        throw error;
    }
}

export function closePeer(connection) {
    connection.peer.close();
    connection.clones?.forEach(track => track.stop());
}
