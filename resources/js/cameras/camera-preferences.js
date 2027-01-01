const allowed = {
    position: value => Number.isFinite(Number(value)) && Number(value) >= .25 && Number(value) <= .75,
    orientation: value => ['vertical', 'horizontal'].includes(value),
    direction: value => ['normal', 'reverse'].includes(value),
    ratio: value => ['original', '16/9', '4/3', '9/16', '3/4'].includes(value),
    rotation: value => ['0', '90', '180', '270'].includes(String(value)),
    personBox: value => ['full', 'center'].includes(value),
    zoom: value => Number.isFinite(Number(value)) && Number(value) > 0,
};

export function cameraPreferences(storage, scope) {
    const key = `verifacex.cameraB.settings.v1:${scope}`;
    const read = () => {
        try {
            const saved = JSON.parse(storage.getItem(key) || '{}');
            return Object.fromEntries(Object.entries(saved).filter(([name, value]) => allowed[name]?.(value)));
        } catch { return {}; }
    };
    return {
        read,
        save(values) {
            const next = { ...read(), ...Object.fromEntries(Object.entries(values).filter(([name, value]) => allowed[name]?.(value))) };
            try { storage.setItem(key, JSON.stringify(next)); } catch { /* Controls still work without persistence. */ }
        },
    };
}
