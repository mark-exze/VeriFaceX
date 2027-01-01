<?php

return [
    // A positive count difference remains provisional while attendance can catch up.
    'entry_correlation_window_seconds' => 10,

    // Modest polling keeps the open-session indicator current without live-push infrastructure.
    'state_poll_interval_ms' => 5000,

    // Suggestions only. These windows never authenticate a cross-camera identity.
    'presence_before_seconds' => 30,
    'presence_after_seconds' => 120,
];
