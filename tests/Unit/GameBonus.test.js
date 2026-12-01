import assert from 'node:assert/strict';
import test from 'node:test';
import { ledKransMixin } from '../../resources/js/game/ledkrans.js';

function bonusGame() {
    return { ...ledKransMixin([]), ledActive: true, sessionId: 1, applyState() {}, celebrate() {}, resumeFollowUps() {} };
}

test('failed STOP remains retryable and prevents concurrent claims', async () => {
    const game = bonusGame();
    let fail;
    let calls = 0;
    game.api = (method) => {
        if (method === 'GET') return Promise.resolve({ led_krans_pending: true });
        calls++;
        return new Promise((resolve, reject) => { fail = reject; });
    };
    const pending = game.pressStop();
    await game.pressStop();
    assert.equal(calls, 1);
    assert.equal(game.ledActive, true);
    fail(new Error('Offline'));
    await pending;
    assert.equal(game.ledActive, true);
    assert.equal(game.ledStopPending, false);
    let resumed = false;
    game.resumeFollowUps = () => { resumed = true; };
    game.api = async () => ({ points: 20, state: {} });
    await game.pressStop();
    assert.equal(game.ledActive, false);
    assert.equal(resumed, true);
});

test('lost STOP response reconciles an already awarded bonus without claiming twice', async () => {
    const game = bonusGame();
    let resumed = false;
    game.resumeFollowUps = () => { resumed = true; };
    game.api = async (method) => {
        if (method === 'POST') throw new Error('Response lost');
        return { led_krans_pending: false };
    };
    await game.pressStop();
    assert.equal(game.ledActive, false);
    assert.equal(resumed, true);
});
