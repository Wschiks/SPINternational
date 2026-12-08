import assert from 'node:assert/strict';
import test from 'node:test';
import { reelsMixin } from '../../resources/js/game/reels.js';
import { progressMixin } from '../../resources/js/game/progress.js';

function playableReels() {
    return { ...reelsMixin(), started: true, score: 100, spinCost: 10, sessionId: 1, level: 1 };
}

function mockAnimation(context) {
    const timers = [];
    context.mock.method(globalThis, 'setTimeout', (callback) => { timers.push(callback); return 0; });
    const previousAnimationFrame = globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame = (callback) => callback();
    context.after(() => {
        if (previousAnimationFrame) globalThis.requestAnimationFrame = previousAnimationFrame;
        else delete globalThis.requestAnimationFrame;
    });
    return () => timers.forEach((callback) => callback());
}

test('bonus spins work at zero points but still respect active game actions', () => {
    const game = playableReels();
    game.score = 0;
    game.applyBonusSpinState({ bonus_spins_remaining: 3, bonus_held_reels: [1, 2] });
    assert.equal(game.canSpin(), true);

    for (const flag of ['spinning', 'reelActionPending', 'hasQuestion', 'ledActive', 'themeSpinActive', 'isWon']) {
        game[flag] = true;
        assert.equal(game.canSpin(), false, flag);
        game[flag] = false;
    }

    game.applyBonusSpinState({ bonus_spins_remaining: 0 });
    assert.equal(game.canSpin(), false);
});

for (const pair of [[1, 2], [1, 3], [2, 3]]) {
    test(`the last bonus spin animates only the unmatched reel with pair ${pair}`, async (context) => {
        const finishAnimation = mockAnimation(context);
        const game = playableReels();
        const result = pair.map(() => 7);
        const unmatched = [1, 2, 3].find((position) => !pair.includes(position));
        result.splice(unmatched - 1, 0, 4);
        game.reels.forEach((reel, index) => {
            reel.items = [1, pair.includes(index + 1) ? 7 : 3, 2];
            reel.held = true;
        });
        game.applyBonusSpinState({ bonus_spins_remaining: 1, bonus_held_reels: pair });
        game.api = async () => ({ reels: result, held_reels: pair, bonus_spins_remaining: 0, bonus_held_reels: [], match_type: 'double' });
        game.applyState = () => {};
        game.$nextTick = async () => {};

        await game.spin();

        assert.deepEqual(game.reels.map((reel) => reel.spinning), [1, 2, 3].map((position) => position === unmatched));
        assert.equal(game.message, 'Gratis bonusspin!');
        assert.equal(game.bonusSpinsRemaining, 0);
        finishAnimation();
        assert.deepEqual(game.reels.map((reel) => reel.items[1]), result);
        assert.equal(game.spinning, false);
    });
}

test('the spin that earns the bonus still animates and lands all three new symbols', async (context) => {
    const finishAnimation = mockAnimation(context);
    const game = playableReels();
    game.api = async () => ({ reels: [7, 7, 3], bonus_spins_remaining: 3, bonus_held_reels: [1, 2], match_type: 'double' });
    game.applyState = () => {};
    game.$nextTick = async () => {};

    await game.spin();

    assert.ok(game.reels.every((reel) => reel.spinning));
    finishAnimation();
    assert.deepEqual(game.reels.map((reel) => reel.items[1]), [7, 7, 3]);
    assert.equal(game.bonusSpinsRemaining, 3);
    assert.equal(game.canHold(0), true);
});

test('a failed bonus spin keeps its remaining attempts and pair', async () => {
    const game = playableReels();
    game.applyBonusSpinState({ bonus_spins_remaining: 3, bonus_held_reels: [1, 2] });
    game.api = async () => { throw new Error('Try again'); };

    await game.spin();

    assert.equal(game.spinning, false);
    assert.equal(game.bonusSpinsRemaining, 3);
    assert.deepEqual(game.bonusHeldReels, [1, 2]);
});

test('restoring progress preserves the bonus while HOLD remains available on the matching pair', () => {
    const game = { ...playableReels(), ...progressMixin() };
    game.applyState = (state) => game.applyBonusSpinState(state);

    game.restoreProgressState({ reels: [7, 3, 7], bonus_spins_remaining: 2, bonus_held_reels: [1, 3], match_type: 'double' });

    assert.equal(game.bonusSpinsRemaining, 2);
    assert.deepEqual(game.bonusHeldReels, [1, 3]);
    assert.equal(game.canHold(0), true);
    assert.equal(game.canHold(2), true);
});
