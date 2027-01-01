export function duplicateAttendanceNotice(payload) {
    if (payload?.reason !== 'duplicate_attendance') return null;
    return {
        label: 'BARCODE ALREADY SCANNED',
        title: 'Attendance Already Recorded',
        message: 'Your attendance has already been successfully recorded. No additional scan is required.',
    };
}
