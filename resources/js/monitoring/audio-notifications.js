import { preferredVoice } from './speech-voices.js';

const STORAGE_KEY = 'verifacex.monitoring.audio-muted';
const VOICE_STORAGE_KEY = 'verifacex.monitoring.voice';
const VOICE_SELECTION_KEY = 'verifacex.monitoring.voice-selection';

/**
 * One cue per outcome the station can reach.
 *
 * Every outcome gets its own rhythm, not just its own pitch. In a hallway with
 * a queue behind you, pitch alone is hard to judge: the two cues that must never
 * be confused — "face matched" and "face did not match" — are separated by
 * direction, note count, and timbre as well as frequency.
 *
 * Each entry is [frequency, durationSeconds, delaySeconds].
 */
export const MONITORING_AUDIO_PATTERNS = Object.freeze({
    // Barcode read. Neutral and short: it says "I heard you", not "you passed".
    scan: [[740, 0.07, 0], [980, 0.09, 0.09]],

    // ID is valid and the station has moved on to the face step. Deliberately
    // quiet and mid-range so it does not read as a verdict.
    id_accepted: [[560, 0.07, 0], [700, 0.08, 0.09]],

    // Face matched and attendance is recorded. The brightest, most resolved cue
    // in the set: a rising major triad resolving to the octave.
    face_matched: [[784, 0.08, 0], [988, 0.09, 0.09], [1319, 0.16, 0.19]],

    // Face did not match. Two notes falling on a sawtooth, so it differs from a
    // match in length, direction, and texture — not only in pitch, which is hard
    // to judge over corridor noise with a queue behind you.
    face_mismatched: [[330, 0.14, 0], [220, 0.26, 0.15]],

    // Identity verified but no scheduled class was active.
    success: [[660, 0.09, 0], [880, 0.1, 0.11], [1120, 0.13, 0.23]],

    // Everything else that failed: unreadable barcode, not enrolled, timeout.
    error: [[260, 0.14, 0], [190, 0.2, 0.17]],

    entry: [[520, 0.09, 0], [760, 0.12, 0.12]],
    exit: [[760, 0.09, 0], [520, 0.12, 0.12]],
});

/**
 * Oscillator type per cue. Sine reads as a confirmation; the harsh waveforms
 * are reserved for failure, and matched/mismatched are textured differently so
 * they stay separable when only one of them plays.
 */
export const MONITORING_CUE_TIMBRE = Object.freeze({
    scan: 'sine',
    id_accepted: 'sine',
    face_matched: 'triangle',
    face_mismatched: 'sawtooth',
    success: 'triangle',
    error: 'square',
    entry: 'sine',
    exit: 'sine',
});

/**
 * Spoken announcements, one short phrase per outcome.
 *
 * Optional and off by default. Speech is genuinely slower than a tone and
 * overlaps badly when several students queue at the same station, which is why
 * the cues above carry the meaning on their own. The phrases are here because a
 * first-year student does not learn that three rising notes means "you are
 * recorded", and an instructor running a station with a lectern-mounted speaker
 * may prefer words. Both are offered rather than one chosen for them.
 */
export const MONITORING_SPEECH = Object.freeze({
    scan: 'Scanning',
    id_accepted: 'ID accepted',
    face_matched: 'Face matched. Attendance recorded.',
    face_mismatched: 'Face mismatch. Attendance not recorded.',
    success: 'Identity verified.',
    error: 'Rejected.',
    entry: 'Room entry detected.',
    exit: 'Room exit detected.',
});

export const emitMonitoringAudio = (cue) => {
    if (typeof window === 'undefined') return;
    window.dispatchEvent(new CustomEvent('verifacex:monitoring-audio', { detail: { cue } }));
};

const readPreference = (key) => {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
};

const readMutedPreference = () => readPreference(STORAGE_KEY) === 'true';

const saveMutedPreference = (muted) => {
    try {
        localStorage.setItem(STORAGE_KEY, String(muted));
    } catch {
        // Audio still works when storage is unavailable.
    }
};

// Remixicon is loaded from a CDN at runtime, so only icons already proven in
// this codebase are used here. The visible label carries the meaning; the icon
// is decorative and marked aria-hidden.
const VOICE_ON_ICON = 'ri-volume-2-line';
const VOICE_OFF_ICON = 'ri-volume-off-line';

export const initializeMonitoringAudio = ({ button = null, voiceButton = null, voiceSelect = null } = {}) => {
    if (typeof window === 'undefined') return null;

    let context = null;
    let muted = readMutedPreference();
    // Voice is opt-in. See MONITORING_SPEECH for why.
    let voice = readPreference(VOICE_STORAGE_KEY) === 'true';
    let voiceSelection = readPreference(VOICE_SELECTION_KEY) || 'female';
    const populateVoices = () => {
        if (!voiceSelect) return;
        const voices = window.speechSynthesis?.getVoices?.() || [];
        voiceSelect.replaceChildren();
        for (const [value, label] of [['female', 'Female (default preference)'], ['male', 'Male (preference)'],
            ...voices.map(item => [item.voiceURI, `${item.name} · ${item.lang}`])]) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            voiceSelect.appendChild(option);
        }
        voiceSelect.value = [...voiceSelect.options].some(option => option.value === voiceSelection) ? voiceSelection : 'female';
        voiceSelect.disabled = !speechSupported();
    };
    let unlocked = false;
    let lastCue = null;
    let lastCueAt = 0;

    const speechSupported = () => typeof window.speechSynthesis !== 'undefined'
        && typeof window.SpeechSynthesisUtterance !== 'undefined';

    const updateButton = () => {
        if (button) {
            button.setAttribute('aria-pressed', String(!muted));
            button.title = muted ? 'Enable monitoring sounds' : 'Mute monitoring sounds';
            button.innerHTML = muted
                ? '<i class="ri-volume-mute-line" aria-hidden="true"></i> Sound off'
                : '<i class="ri-volume-up-line" aria-hidden="true"></i> Sound on';
        }

        if (voiceButton) {
            if (!speechSupported()) {
                voiceButton.disabled = true;
                voiceButton.title = 'This browser has no speech synthesis available';
                voiceButton.innerHTML = `<i class="${VOICE_OFF_ICON}" aria-hidden="true"></i> Voice unavailable`;
            } else {
                voiceButton.disabled = false;
                voiceButton.setAttribute('aria-pressed', String(voice));
                voiceButton.title = voice ? 'Stop spoken announcements' : 'Announce results out loud';
                voiceButton.innerHTML = voice
                    ? `<i class="${VOICE_ON_ICON}" aria-hidden="true"></i> Voice on`
                    : `<i class="${VOICE_OFF_ICON}" aria-hidden="true"></i> Voice off`;
            }
        }
    };

    const unlock = async () => {
        if (muted) return false;
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return false;
        context ??= new AudioContextClass();
        if (context.state === 'suspended') await context.resume();
        unlocked = context.state === 'running';
        updateButton();
        return unlocked;
    };

    /**
     * Speaks one phrase, replacing anything still being said.
     *
     * Cancelling rather than queueing is deliberate: a queued station would
     * replay "Face matched, attendance recorded" twice to the student standing
     * there for the next scan.
     */
    const speak = (cue) => {
        const phrase = MONITORING_SPEECH[cue];
        if (!phrase || muted || !voice || !speechSupported()) return;
        try {
            window.speechSynthesis.cancel();
            const utterance = new window.SpeechSynthesisUtterance(phrase);
            utterance.lang = document.documentElement.lang || 'en-PH';
            const selected = preferredVoice(window.speechSynthesis.getVoices(), voiceSelection);
            if (selected) { utterance.voice = selected; utterance.lang = selected.lang; }
            utterance.rate = 1.05;
            utterance.pitch = 1;
            utterance.volume = 1;
            window.speechSynthesis.speak(utterance);
        } catch {
            // A browser that refuses to speak should not break the tone.
        }
    };

    const play = async (cue) => {
        const pattern = MONITORING_AUDIO_PATTERNS[cue];
        if (muted || !pattern || !unlocked || !context) return;
        const nowMs = Date.now();
        if (cue === lastCue && nowMs - lastCueAt < 650) return;
        lastCue = cue;
        lastCueAt = nowMs;

        const startAt = context.currentTime + 0.015;
        pattern.forEach(([frequency, duration, delay]) => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            const noteStart = startAt + delay;
            const noteEnd = noteStart + duration;
            oscillator.type = MONITORING_CUE_TIMBRE[cue] || 'sine';
            oscillator.frequency.setValueAtTime(frequency, noteStart);
            gain.gain.setValueAtTime(0.0001, noteStart);
            gain.gain.exponentialRampToValueAtTime(0.12, noteStart + 0.012);
            gain.gain.exponentialRampToValueAtTime(0.0001, noteEnd);
            oscillator.connect(gain);
            gain.connect(context.destination);
            oscillator.start(noteStart);
            oscillator.stop(noteEnd + 0.02);
        });
    };

    const handleCue = (event) => {
        const cue = event.detail?.cue;
        speak(cue);
        play(cue).catch(() => {});
    };
    window.addEventListener('verifacex:monitoring-audio', handleCue);

    const firstInteraction = (event) => {
        if (button && (event.target === button || button.contains(event.target))) return;
        if (voiceButton && (event.target === voiceButton || voiceButton.contains(event.target))) return;
        unlock().catch(() => {});
    };
    window.addEventListener('pointerdown', firstInteraction, { once: true, capture: true });
    window.addEventListener('keydown', firstInteraction, { once: true, capture: true });

    button?.addEventListener('click', async () => {
        muted = !muted;
        saveMutedPreference(muted);
        updateButton();
        if (!muted && await unlock()) play('face_matched');
    });

    voiceButton?.addEventListener('click', async () => {
        voice = !voice;
        try {
            localStorage.setItem(VOICE_STORAGE_KEY, String(voice));
        } catch {
            // The preference just will not persist; the toggle still works.
        }
        updateButton();
        if (voice) {
            if (!await unlock()) return;
            // A short confirmation so the toggle is audibly doing something.
            speak('id_accepted');
            play('id_accepted').catch(() => {});
        }
    });
    voiceSelect?.addEventListener('change', () => {
        voiceSelection = voiceSelect.value;
        try { localStorage.setItem(VOICE_SELECTION_KEY, voiceSelection); } catch { /* Session selection remains usable. */ }
        speak('id_accepted');
    });
    window.speechSynthesis?.addEventListener?.('voiceschanged', populateVoices);
    populateVoices();

    updateButton();

    return {
        play,
        speak,
        isMuted: () => muted,
        isVoiceEnabled: () => voice,
        supportsSpeech: speechSupported,
        destroy: () => {
            window.removeEventListener('verifacex:monitoring-audio', handleCue);
            window.speechSynthesis?.removeEventListener?.('voiceschanged', populateVoices);
        },
    };
};

if (typeof document !== 'undefined') {
    initializeMonitoringAudio({
        button: document.getElementById('monitoringAudioToggle'),
        voiceButton: document.getElementById('monitoringVoiceToggle'),
        voiceSelect: document.getElementById('monitoringVoiceSelect'),
    });
}
