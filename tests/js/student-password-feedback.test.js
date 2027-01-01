import test from 'node:test';
import assert from 'node:assert/strict';
import { passwordRequirements } from '../../resources/js/student-password-feedback.js';

test('empty input satisfies none of the password checks', () => {
    assert.equal(Object.values(passwordRequirements('', '', ['password123'])).some(Boolean), false);
});

test('each unmet password requirement is reported independently', () => {
    const result = passwordRequirements('abc', 'different', []);
    assert.deepEqual(result, { length: false, uppercase: false, number: false, symbol: false, uncommon: true, match: false });
});

test('common password detection uses the normalized server-supplied list', () => {
    assert.equal(passwordRequirements('PaSsWoRd123!!', '', ['password123']).uncommon, false);
    assert.equal(passwordRequirements('BetterPass2!', '', ['password123']).uncommon, true);
});

test('matching confirmation and complete requirements are distinct from an incomplete confirmation', () => {
    assert.equal(Object.values(passwordRequirements('BetterPass2!', 'BetterPass2!', ['password123'])).every(Boolean), true);
    assert.equal(passwordRequirements('BetterPass2!', 'BetterPass2', ['password123']).match, false);
});
