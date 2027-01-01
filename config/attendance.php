<?php

return [
    // Academic timetable values are interpreted in the campus timezone.
    'schedule_timezone' => 'Asia/Manila',
    'early_check_in_minutes' => 15,
    'present_grace_minutes' => 10,
    // Older attendance remains available through the report archive. Never auto-delete records.
    'report_retention_months' => 6,
];
