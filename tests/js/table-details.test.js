import test from 'node:test';
import assert from 'node:assert/strict';
import { createTablePrintController } from '../../resources/js/table-details.js';

function fixture(states) {
    const details = states.map((open) => ({ open }));
    const root = {
        querySelectorAll(selector) {
            if (selector === '[data-student-details-row][hidden], [data-schedule-details-row][hidden], .course-detail-row[hidden]') return [];
            assert.equal(selector, 'details.table-row-details:not([open])');
            return details.filter((detail) => !detail.open);
        },
    };
    return { details, controller: createTablePrintController(root) };
}

test('printing expands secondary report information and restores the prior state', () => {
    const { details, controller } = fixture([false, true, false]);
    controller.expand();
    assert.deepEqual(details.map((detail) => detail.open), [true, true, true]);
    controller.restore();
    assert.deepEqual(details.map((detail) => detail.open), [false, true, false]);
});

test('printing temporarily reveals collapsed student and schedule rows without closing rows already open', () => {
    const rows = [{ hidden: true }, { hidden: false }];
    const controller = createTablePrintController({ querySelectorAll: (selector) => selector === '[data-student-details-row][hidden], [data-schedule-details-row][hidden], .course-detail-row[hidden]' ? rows.filter((row) => row.hidden) : [] });
    controller.expand();
    controller.expand();
    assert.deepEqual(rows.map((row) => row.hidden), [false, false]);
    controller.restore();
    assert.deepEqual(rows.map((row) => row.hidden), [true, false]);
});

test('repeated print events do not lose the original closed state', () => {
    const { details, controller } = fixture([false, true]);
    controller.expand();
    controller.expand();
    controller.restore();
    controller.restore();
    assert.deepEqual(details.map((detail) => detail.open), [false, true]);
});

test('later page-mounted report details are picked up on the next print', () => {
    const { details, controller } = fixture([]);
    controller.expand();
    controller.restore();
    details.push({ open: false });
    controller.expand();
    assert.equal(details[0].open, true);
    controller.restore();
    assert.equal(details[0].open, false);
});
