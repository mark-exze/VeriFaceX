export const createStatePoller = ({ fetchState, onState, onError, intervalMs, setTimer = setTimeout, clearTimer = clearTimeout }) => {
    let active = false;
    let inFlight = false;
    let timer = null;

    const schedule = () => {
        if (!active) return;
        timer = setTimer(tick, intervalMs);
    };

    const tick = async () => {
        timer = null;
        if (!active || inFlight) return;
        inFlight = true;
        try {
            const state = await fetchState();
            if (active) onState(state);
        } catch (error) {
            if (active) onError(error);
        } finally {
            inFlight = false;
            schedule();
        }
    };

    return {
        start() {
            if (active) return;
            active = true;
            schedule();
        },
        stop() {
            active = false;
            if (timer !== null) clearTimer(timer);
            timer = null;
        },
        tick,
        isActive: () => active,
    };
};
