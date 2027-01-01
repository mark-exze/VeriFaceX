import test from 'node:test';
import assert from 'node:assert/strict';
import { attachCameraTracks, closePeer, completeDescription } from '../../resources/js/streaming/peer.js';

test('sharing clones both video tracks and stopping a viewer preserves the monitoring cameras', async () => {
    const clones = [];
    const streams = [0, 1].map(() => ({ getVideoTracks: () => [{ readyState: 'live', clone: () => {
        const clone = { stopped: false, stop() { this.stopped = true; } };
        clones.push(clone);
        return clone;
    } }] }));
    const senders = [0, 1].map(() => ({ getParameters: () => ({}), async replaceTrack(track) { this.track = track; }, async setParameters(parameters) { this.parameters = parameters; } }));
    const transceivers = senders.map(sender => ({ sender }));
    const peer = { getTransceivers: () => transceivers, close() { this.closed = true; } };
    const attached = await attachCameraTracks(peer, streams);
    assert.deepEqual(attached, clones);
    assert(transceivers.every(transceiver => transceiver.direction === 'sendonly'));
    assert(senders.every(sender => sender.parameters.encodings[0].maxBitrate === 450000));
    closePeer({ peer, clones: attached });
    assert(peer.closed);
    assert(clones.every(clone => clone.stopped));
    assert(streams.every(stream => stream.getVideoTracks()[0].readyState === 'live'));
});

test('partial camera setup failure releases every clone already allocated', async () => {
    let stopped = false;
    const peer = { getTransceivers: () => [
        { sender: { replaceTrack: async () => {}, getParameters: () => ({}), setParameters: async () => {} } },
        { sender: {} },
    ] };
    await assert.rejects(attachCameraTracks(peer, [
        { getVideoTracks: () => [{ readyState: 'live', clone: () => ({ stop() { stopped = true; } }) }] },
        { getVideoTracks: () => [] },
    ]), /Start both cameras/);
    assert(stopped);
});

test('connection descriptions wait for ICE and reject timeout or closed connections', async () => {
    class Peer extends EventTarget {
        iceGatheringState = 'new';
        connectionState = 'new';
        async createOffer() { return { type: 'offer', sdp: 'synthetic' }; }
        async setLocalDescription(description) { this.localDescription = description; }
    }
    const ready = new Peer();
    const result = completeDescription(ready, 'offer', 100);
    setTimeout(() => { ready.iceGatheringState = 'complete'; ready.dispatchEvent(new Event('icegatheringstatechange')); }, 10);
    assert.equal(await result, 'synthetic');
    await assert.rejects(completeDescription(new Peer(), 'offer', 5), /timed out/);
    const closed = new Peer();
    closed.connectionState = 'closed';
    await assert.rejects(completeDescription(closed, 'offer', 100), /Connection closed/);
});
