import test from 'node:test';
import assert from 'node:assert/strict';
import { drawLandmarkOverlay } from '../../resources/js/biometrics/landmark-overlay.js';
const face=()=>({landmarks:{positions:Array.from({length:68},(_,i)=>({x:100+i,y:100+i}))}});

test('overlay progressively draws only real detected landmarks and rejects malformed positions', () => {
    let dots = 0;
    const context = { clearRect() {}, save() {}, restore() {}, beginPath() {}, moveTo() {}, lineTo() {}, closePath() {}, stroke() {}, fill() {}, arc() { dots++; } };
    assert.equal(drawLandmarkOverlay(context, face().landmarks.positions, 640, 480, .5), 34);
    assert.equal(dots, 34);
    assert.equal(drawLandmarkOverlay(context, face().landmarks.positions, 640, 480), 68);
    assert.equal(drawLandmarkOverlay(context, [], 640, 480), 0);
});
