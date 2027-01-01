import test from 'node:test';
import assert from 'node:assert/strict';
import { duplicateAttendanceNotice } from '../../resources/js/attendance/duplicate-notice.js';

test('a server-confirmed duplicate has informational copy rather than invalid-ID feedback', () => {
    assert.deepEqual(duplicateAttendanceNotice({ reason: 'duplicate_attendance' }), {
        label: 'BARCODE ALREADY SCANNED', title: 'Attendance Already Recorded',
        message: 'Your attendance has already been successfully recorded. No additional scan is required.',
    });
});

test('other rejection reasons and missing responses never claim attendance was recorded', () => {
    for (const payload of [null, {}, { reason: 'invalid_barcode' }, { reason: 'face_mismatch' }, { reason: 'not_enrolled' }]) {
        assert.equal(duplicateAttendanceNotice(payload), null);
    }
});
