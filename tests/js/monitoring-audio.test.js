import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import {
    MONITORING_AUDIO_PATTERNS,
    MONITORING_CUE_TIMBRE,
    MONITORING_SPEECH,
} from '../../resources/js/monitoring/audio-notifications.js';

const cameraA = fs.readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
const cameraB = fs.readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
const view = fs.readFileSync(new URL('../../resources/views/instructor/monitoring-station.blade.php', import.meta.url), 'utf8');

test('every station outcome has its own cue', () => {
    assert.deepEqual(Object.keys(MONITORING_AUDIO_PATTERNS).sort(), [
        'entry', 'error', 'exit', 'face_matched', 'face_mismatched', 'id_accepted', 'scan', 'success',
    ]);

    const serialized = Object.values(MONITORING_AUDIO_PATTERNS).map((pattern) => JSON.stringify(pattern));
    assert.equal(new Set(serialized).size, serialized.length, 'Two cues share the same note pattern.');
});

test('a face match and a face mismatch are separable on more than pitch', () => {
    const matched = MONITORING_AUDIO_PATTERNS.face_matched;
    const mismatched = MONITORING_AUDIO_PATTERNS.face_mismatched;

    // Rhythm and direction carry the meaning, so the pair stays distinguishable
    // in a noisy room where pitch is hard to judge.
    assert.notEqual(matched.length, mismatched.length, 'Matched and mismatched should not share a note count.');
    assert.ok(matched.at(-1)[0] > matched[0][0], 'A match should resolve upwards.');
    assert.ok(mismatched.at(-1)[0] < mismatched[0][0], 'A mismatch should fall.');

    // Texture, not just frequency: they must not be the same waveform.
    assert.notEqual(
        MONITORING_CUE_TIMBRE.face_matched,
        MONITORING_CUE_TIMBRE.face_mismatched,
        'A match and a mismatch should not use the same oscillator type.',
    );
    assert.notEqual(
        MONITORING_CUE_TIMBRE.face_mismatched,
        MONITORING_CUE_TIMBRE.error,
        'A face mismatch must not sound like a generic error such as a bad barcode.',
    );
});

test('every cue has a spoken phrase and every tone has a timbre', () => {
    for (const cue of Object.keys(MONITORING_AUDIO_PATTERNS)) {
        assert.ok(MONITORING_SPEECH[cue], `No spoken phrase for the ${cue} cue.`);
        assert.ok(MONITORING_CUE_TIMBRE[cue], `No timbre declared for the ${cue} cue.`);
    }

    assert.match(MONITORING_SPEECH.face_matched, /matched/i);
    assert.match(MONITORING_SPEECH.face_mismatched, /mismatch/i);
});

test('the spoken phrases name the outcome rather than the mechanism', () => {
    // "Rejected" alone tells a student nothing about what to do next.
    for (const cue of ['face_matched', 'face_mismatched']) {
        assert.ok(MONITORING_SPEECH[cue].length <= 48, `The ${cue} announcement should stay short enough to be heard.`);
        assert.match(MONITORING_SPEECH[cue], /[.!]$/, `The ${cue} announcement should be a full sentence.`);
    }
});

test('Camera A emits a distinct cue for each stage of verification', () => {
    // Barcode read, ID accepted, face matched, face mismatched, and the two
    // remaining failure routes (timeout, rejected barcode).
    for (const cue of ['scan', 'id_accepted', 'face_matched', 'face_mismatched', 'success', 'error']) {
        assert.match(cameraA, new RegExp(`emitMonitoringAudio\\('${cue}'\\)`), `Camera A never emits '${cue}'.`);
    }

    // The mismatch must sound like its own cue, adjacent to its own announcement.
    assert.match(
        cameraA,
        /Face mismatch[\s\S]{0,400}?emitMonitoringAudio\('face_mismatched'\)/,
        'A face mismatch should announce itself with the dedicated mismatch cue.',
    );
    assert.match(
        cameraA,
        /Attendance recorded[\s\S]{0,400}?emitMonitoringAudio\('face_matched'\)/,
        'A recorded attendance should use the matched cue.',
    );

    // Timeout, rejected barcode and failed passive liveness are non-match errors.
    assert.match(cameraA, /Live face not confirmed[\s\S]{0,400}?emitMonitoringAudio\('error'\)/);
    const genericErrors = cameraA.match(/emitMonitoringAudio\('error'\)/g) ?? [];
    assert.equal(genericErrors.length, 3, `Expected exactly 3 generic error cues, found ${genericErrors.length}.`);
});

test('Camera B still reports room crossings and camera faults', () => {
    assert.match(cameraB, /emitMonitoringAudio\(entered \? 'entry' : 'exit'\)/);
    assert.match(cameraB, /emitMonitoringAudio\('error'\)/);
});

test('the station exposes both a sound toggle and a voice toggle', () => {
    assert.match(view, /id="monitoringAudioToggle"/);
    assert.match(view, /id="monitoringVoiceToggle"/);
});

test('voice is opt-in rather than forced on a shared station', () => {
    const audio = fs.readFileSync(new URL('../../resources/js/monitoring/audio-notifications.js', import.meta.url), 'utf8');

    // A station in a corridor has a queue behind it; overlapping announcements
    // are worse than none, so speech has to start disabled.
    assert.match(audio, /VOICE_STORAGE_KEY = 'verifacex\.monitoring\.voice'/);
    assert.match(audio, /readPreference\(VOICE_STORAGE_KEY\) === 'true'/);
    // Muting sound must silence speech too, or "Sound off" would lie.
    assert.match(audio, /if \(!phrase \|\| muted \|\| !voice/);
});
