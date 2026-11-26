import assert from 'node:assert/strict';
import test from 'node:test';
import { questionMixin } from '../../resources/js/game/question.js';

function pairingGame(type = 'matching') {
    const game = { ...questionMixin(), sessionId: 4 };
    game.openQuestion({
        id: 7,
        type,
        options: {
            left: [{ key: 'a', text: 'Nederland' }, { key: 'b', text: 'België' }],
            right: [{ key: '1', text: 'Amsterdam' }, { key: '2', text: 'Brussel' }],
        },
    }, false, null, 20);
    return game;
}

function pointerControls(game, pointerType = 'mouse') {
    const targets = game.question.options.right.map((option) => ({
        dataset: { pairTarget: String(option.key) },
        disabled: false,
    }));
    const captured = new Set();
    const source = {
        setPointerCapture: (id) => captured.add(id),
        hasPointerCapture: (id) => captured.has(id),
        releasePointerCapture: (id) => captured.delete(id),
        ownerDocument: {
            elementFromPoint: (x, y) => {
                const target = x >= 100 && x < 200 ? targets[Math.floor(y / 100)] : null;
                return target ? { closest: () => target } : null;
            },
        },
    };
    game.$root = { contains: (target) => targets.includes(target) };
    const event = (clientX, clientY, overrides = {}) => ({
        clientX, clientY, pointerType, pointerId: 1, button: 0, isPrimary: true,
        currentTarget: source, preventDefault() {}, ...overrides,
    });
    return { event, captured, targets };
}

for (const type of ['matching', 'sleep']) {
    for (const pointerType of ['mouse', 'touch', 'pen']) {
        test(`${type} pairs can be dragged with ${pointerType} and show the target label`, () => {
            const game = pairingGame(type);
            const { event, captured } = pointerControls(game, pointerType);
            game.startPairDrag(event(10, 10), 'a');

            game.movePairDrag(event(150, 10));

            assert.equal(game.pairDrag.active, true);
            assert.equal(game.pairDropTarget, '1');
            assert.deepEqual(game.draft, []);

            game.endPairDrag(event(150, 10));

            assert.deepEqual(game.draft, [{ from: 'a', to: '1' }]);
            assert.equal(game.pairedWithLabel('from', 'a'), '→ Amsterdam');
            assert.equal(game.pairedWithLabel('to', '1'), '← Nederland');
            assert.equal(game.pairAnnouncement, 'Nederland gekoppeld aan Amsterdam.');
            assert.equal(game.pairDrag, null);
            assert.equal(game.pairDropTarget, null);
            assert.equal(captured.size, 0);
        });
    }
}

test('a tap with minor movement remains a click and supports keyboard pairing', () => {
    const game = pairingGame();
    const { event } = pointerControls(game, 'touch');
    game.startPairDrag(event(10, 10), 'a');
    game.endPairDrag(event(12, 12));
    game.pickPair('from', 'a', { detail: 1 });

    assert.equal(game.pairPending, 'a');
    assert.deepEqual(game.draft, []);

    game.pickPair('to', '1', { detail: 0 });

    assert.deepEqual(game.draft, [{ from: 'a', to: '1' }]);
});

test('the click following a drop does not select the source again', () => {
    const game = pairingGame();
    const { event } = pointerControls(game);
    game.startPairDrag(event(10, 10), 'a');
    game.endPairDrag(event(150, 10));

    game.pickPair('from', 'a', { detail: 1 });

    assert.equal(game.pairPending, null);
    game.pickPair('from', 'b', { detail: 0 });
    assert.equal(game.pairPending, 'b');
});

test('moving a pair onto an occupied target replaces both conflicting connections', () => {
    const game = pairingGame();
    game.connectPair('a', '1');
    game.connectPair('b', '2');
    const { event } = pointerControls(game);
    game.startPairDrag(event(10, 10), 'a');

    game.endPairDrag(event(150, 150));

    assert.deepEqual(game.draft, [{ from: 'a', to: '2' }]);
    assert.equal(game.pairedWithLabel('from', 'b'), '');
    assert.equal(game.pairedWithLabel('to', '1'), '');
    assert.equal(game.pairsComplete(), false);
});

test('dropping outside the targets keeps the previous connection even after hovering a target', () => {
    const game = pairingGame();
    game.connectPair('a', '1');
    const { event } = pointerControls(game);
    game.startPairDrag(event(10, 10), 'a');
    game.movePairDrag(event(150, 150));

    game.endPairDrag(event(250, 150));

    assert.deepEqual(game.draft, [{ from: 'a', to: '1' }]);
    assert.equal(game.pairDrag, null);
});

for (const reason of ['pointercancel', 'escape', 'blur', 'lostpointercapture']) {
    test(`cancelling through ${reason} releases the pointer without changing the answer`, () => {
        const game = pairingGame();
        const { event, captured } = pointerControls(game);
        game.startPairDrag(event(10, 10), 'a');
        game.movePairDrag(event(150, 10));

        game.cancelPairDrag(['escape', 'blur'].includes(reason) ? undefined : event(150, 10));
        game.endPairDrag(event(150, 10));

        assert.deepEqual(game.draft, []);
        assert.equal(game.pairDrag, null);
        assert.equal(game.pairDropTarget, null);
        assert.equal(captured.size, 0);
    });
}

test('other pointers cannot replace, move, finish or cancel the active drag', () => {
    const game = pairingGame();
    const { event } = pointerControls(game);
    game.startPairDrag(event(10, 10), 'a');
    const secondPointer = event(150, 150, { pointerId: 2 });

    game.startPairDrag(secondPointer, 'b');
    game.movePairDrag(secondPointer);
    game.endPairDrag(secondPointer);
    game.cancelPairDrag(secondPointer);

    assert.equal(game.pairDrag.from, 'a');
    assert.equal(game.pairDrag.active, false);
    assert.deepEqual(game.draft, []);
    game.endPairDrag(event(150, 10));
    assert.deepEqual(game.draft, [{ from: 'a', to: '1' }]);
});

test('secondary mouse buttons and non-primary touches do not start a drag', () => {
    const game = pairingGame();
    const { event, captured } = pointerControls(game);

    game.startPairDrag(event(10, 10, { button: 2 }), 'a');
    game.startPairDrag(event(10, 10, { isPrimary: false }), 'a');

    assert.equal(game.pairDrag, null);
    assert.equal(captured.size, 0);
});

for (const state of ['submitting', 'questionActionPending', 'feedback']) {
    test(`pair changes are blocked while ${state} is active`, () => {
        const game = pairingGame();
        const { event, captured } = pointerControls(game);
        game.startPairDrag(event(10, 10), 'a');
        game[state] = true;

        game.endPairDrag(event(150, 10));
        game.startPairDrag(event(10, 10), 'b');
        game.pickPair('from', 'b');
        game.pickPair('to', '2');
        game.connectPair('a', '1');

        assert.deepEqual(game.draft, []);
        assert.equal(game.pairPending, null);
        assert.equal(game.pairDrag, null);
        assert.equal(captured.size, 0);
    });
}

test('disabled targets and targets outside this game are ignored', () => {
    const game = pairingGame();
    const { event, targets } = pointerControls(game);
    targets[0].disabled = true;
    game.startPairDrag(event(10, 10), 'a');
    game.endPairDrag(event(150, 10));
    game.$root.contains = () => false;
    game.startPairDrag(event(10, 10), 'a');
    game.endPairDrag(event(150, 150));

    assert.deepEqual(game.draft, []);
});

test('opening the next question clears a drag and ignores the old release', () => {
    const game = pairingGame();
    const { event, captured } = pointerControls(game);
    game.startPairDrag(event(10, 10), 'a');
    game.movePairDrag(event(150, 10));

    game.openQuestion({ id: 8, type: 'mc_1goed' }, false, null, 10);
    game.endPairDrag(event(150, 10));

    assert.equal(game.draft, null);
    assert.equal(game.pairDrag, null);
    assert.equal(game.pairDropTarget, null);
    assert.equal(captured.size, 0);
});

test('invalid option keys cannot create connections', () => {
    const game = pairingGame();
    const { event } = pointerControls(game);

    game.startPairDrag(event(10, 10), 'missing');
    game.connectPair('missing', '1');
    game.connectPair('a', 'missing');

    assert.deepEqual(game.draft, []);
    assert.equal(game.pairDrag, null);
});

test('numeric zero keys can be selected and dropped without conversion', () => {
    const game = pairingGame();
    game.question.options.left[0].key = 0;
    game.question.options.right[0].key = 0;
    const { event } = pointerControls(game);
    game.pickPair('from', 0);
    game.pickPair('to', 0);
    assert.deepEqual(game.draft, [{ from: 0, to: 0 }]);

    game.startPairDrag(event(10, 10), 'b');
    game.endPairDrag(event(150, 10));

    assert.deepEqual(game.draft, [{ from: 'b', to: 0 }]);
});

test('only complete pair answers are submitted using the existing answer payload', async (context) => {
    context.mock.method(globalThis, 'setTimeout', () => 0);
    const game = pairingGame('sleep');
    const requests = [];
    game.api = async (...args) => {
        requests.push(args);
        return { correct: false, feedback: 'Probeer opnieuw', points_awarded: 0, state: {} };
    };
    game.applyState = () => {};
    game.connectPair('a', '1');

    await game.submit();

    assert.deepEqual(requests, []);
    const { event } = pointerControls(game, 'touch');
    game.startPairDrag(event(10, 10), 'b');
    game.endPairDrag(event(150, 150));
    assert.equal(game.pairsComplete(), true);

    await game.submit();

    assert.deepEqual(requests, [['POST', '/game/4/answer', {
        question_id: 7,
        answer: [{ from: 'a', to: '1' }, { from: 'b', to: '2' }],
    }]]);
});
