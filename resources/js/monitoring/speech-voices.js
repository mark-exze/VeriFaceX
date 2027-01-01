// Web Speech exposes names, not a reliable gender field. Use known names as
// a preference and offer every installed voice for explicit selection.
export function preferredVoice(voices, preference = 'female') {
    const exact = voices.find(voice => voice.voiceURI === preference);
    if (exact) return exact;
    const names = preference === 'male'
        ? /\b(david|mark|guy|james|daniel|george|ryan|christopher|male)\b/i
        : /\b(zira|aria|jenny|samantha|victoria|karen|susan|hazel|sonia|female)\b/i;
    const english = voices.filter(voice => /^en[-_]/i.test(voice.lang));
    return english.find(voice => names.test(voice.name)) || voices.find(voice => names.test(voice.name))
        || english.find(voice => voice.default) || english[0] || voices.find(voice => voice.default) || voices[0] || null;
}
