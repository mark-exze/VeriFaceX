import test from 'node:test';
import assert from 'node:assert/strict';
import { matchingStudentRows } from '../../resources/js/enrollment-student-filters.js';

test('student enrollment choices combine academic parents across sections and years', () => {
    const rows = [
        { dataset: { program: 'BSIT', year: '1', section: 'A' } },
        { dataset: { program: 'BSIT', year: '4', section: 'B' } },
        { dataset: { program: 'BSCS', year: '4', section: 'A' } },
        { dataset: { program: '', year: '', section: '' } },
    ];
    assert.deepEqual(matchingStudentRows(rows, { program: 'BSIT', year: '4', section: '' }), [rows[1]]);
    assert.deepEqual(matchingStudentRows(rows, { program: 'BSCS', year: '4', section: 'B' }), []);
    assert.equal(matchingStudentRows(rows, { program: '', year: '', section: '' }).length, 4);
});
