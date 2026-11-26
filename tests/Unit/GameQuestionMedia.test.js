import assert from 'node:assert/strict';
import test from 'node:test';
import { questionMixin } from '../../resources/js/game/question.js';

function mediaGame(context, type = 'blitz', overrides = {}) {
    context.mock.timers.enable({ apis: ['setInterval', 'setTimeout'] });
    let elapsed = 0;
    context.mock.method(performance, 'now', () => elapsed);
    const calls = [];
    const game = {
        ...questionMixin(), sessionId: 4, heldReelIndex: null,
        applyState() {}, celebrate() {},
        api: async (method, path, body) => {
            calls.push({ method, path, body });
            return path.endsWith('question-ready')
                ? { time_limit_seconds: 10, remaining_ms: 10000 }
                : { correct: false, timed_out: body.answer === null, feedback: 'Tijd verstreken', points_awarded: 0, state: {} };
        },
    };
    game.openQuestion({ id: 7, type, image_path: '/assets/images/fotovragen/test.jpg', ...overrides }, false, null, 20);
    context.after(() => game.destroyQuestionMedia());
    const load = () => game.questionImageDidLoad({ target: { naturalWidth: 800 } }, game.questionMediaVersion);
    const advance = (milliseconds) => {
        elapsed += milliseconds;
        context.mock.timers.tick(milliseconds);
    };
    return { game, calls, load, advance };
}

test('the blitz clock starts only after a successful image load and uses the server duration', async (context) => {
    const { game, calls, load, advance } = mediaGame(context);
    advance(20000);
    assert.deepEqual(calls, []);
    assert.equal(game.canAnswerQuestion(), false);

    await load();

    assert.deepEqual(calls, [{ method: 'POST', path: '/game/4/question-ready', body: { question_id: 7, kind: 'regular' } }]);
    assert.equal(game.blitzSeconds, 10);
    assert.equal(game.canAnswerQuestion(), true);
    advance(3500);
    assert.equal(game.blitzSeconds, 7);
});

test('expiry submits one unanswered result and disables further answers', async (context) => {
    const { game, calls, load, advance } = mediaGame(context);
    await load();

    advance(10000);
    game.chooseQuestionOption('a');
    await Promise.resolve();

    assert.equal(game.blitzSeconds, 0);
    assert.equal(game.blitzExpired, true);
    assert.equal(game.canAnswerQuestion(), false);
    assert.deepEqual(calls[1], { method: 'POST', path: '/game/4/answer', body: { question_id: 7, answer: null } });
    assert.equal(calls.length, 2);
    assert.equal(game.feedback.correct, false);
    assert.equal(game.message, 'Tijd verstreken! Geen punten erbij.');
});

test('a click at the deadline cannot win between timer ticks', async (context) => {
    const { game, calls, load } = mediaGame(context);
    await load();
    context.mock.method(performance, 'now', () => 10000);

    game.chooseQuestionOption('a');
    await Promise.resolve();

    assert.equal(calls.length, 2);
    assert.equal(calls[1].body.answer, null);
});

test('a resumed blitz question uses remaining server time without gaining ten more seconds', async (context) => {
    const { game, load, advance } = mediaGame(context);
    game.api = async () => ({ time_limit_seconds: 10, remaining_ms: 2300 });
    await load();
    assert.equal(game.blitzSeconds, 3);
    const submitted = [];
    game.submit = (timedOut) => { submitted.push(timedOut); game.submitting = true; };

    advance(2300);

    assert.deepEqual(submitted, [true]);
    assert.equal(game.blitzSeconds, 0);
});

test('an already expired restored question is closed immediately after its image loads', async (context) => {
    const { game, load } = mediaGame(context);
    game.api = async () => ({ time_limit_seconds: 10, remaining_ms: 0 });
    const submitted = [];
    game.submit = (timedOut) => submitted.push(timedOut);

    await load();

    assert.deepEqual(submitted, [true]);
    assert.equal(game.blitzExpired, true);
});

test('an old ready response cannot start a timer on a replacement question', async (context) => {
    const { game, load, advance } = mediaGame(context);
    let finishReady;
    game.api = () => new Promise((resolve) => { finishReady = resolve; });
    const loading = load();
    game.openQuestion({ id: 8, type: 'mc_1goed' }, false, null, 10);

    finishReady({ time_limit_seconds: 10, remaining_ms: 10000 });
    await loading;
    advance(10000);

    assert.equal(game.blitzStarted, false);
    assert.equal(game.blitzExpired, false);
    assert.equal(game.question.id, 8);
});

test('timer start failures allow retry without allowing premature answers', async (context) => {
    const { game, load } = mediaGame(context);
    game.api = async () => { throw new Error('Offline'); };
    await load();
    assert.equal(game.blitzError, 'Offline');
    assert.equal(game.canAnswerQuestion(), false);
    game.api = async () => ({ time_limit_seconds: 10, remaining_ms: 7000 });

    await game.startBlitzClock();

    assert.equal(game.blitzError, '');
    assert.equal(game.blitzSeconds, 7);
    assert.equal(game.canAnswerQuestion(), true);
});

test('failed timeout submissions can be retried without sending the selected answer', async (context) => {
    const { game, load, advance } = mediaGame(context);
    await load();
    game.api = async () => { throw new Error('Offline'); };
    game.draft = 'a';
    advance(10000);
    await Promise.resolve();
    assert.equal(game.blitzError, 'Offline');
    const answers = [];
    game.api = async (method, path, body) => {
        if (method === 'GET') return { active_question: { kind: 'regular', question: { id: 7 } } };
        answers.push(body.answer);
        return { correct: false, timed_out: true, points_awarded: 0, state: {} };
    };

    await game.retryQuestionAnswer();

    assert.deepEqual(answers, [null]);
    assert.equal(game.blitzError, '');
});

test('theme blitz questions use the theme ready and answer contracts', async (context) => {
    const { game, calls, load } = mediaGame(context);
    game.isThemeQuestion = true;
    await load();

    game.chooseQuestionOption('b');
    await Promise.resolve();

    assert.equal(calls[0].body.kind, 'theme');
    assert.equal(calls[1].path, '/game/4/theme-answer');
    assert.equal(calls[1].body.answer, 'b');
});

test('missing and broken images prevent answers and never start a fresh blitz timer', async (context) => {
    const { game, calls, advance } = mediaGame(context, 'blitz', { image_url: null });
    assert.equal(game.questionImageUrl(), null);
    assert.equal(game.questionImageError, true);
    assert.equal(game.canAnswerQuestion(), false);
    game.chooseQuestionOption('a');
    advance(20000);
    assert.deepEqual(calls, []);

    game.openQuestion({ id: 8, type: 'foto', image_path: '/missing.jpg' }, false, null, 10);
    game.questionImageDidFail(game.questionMediaVersion);
    assert.equal(game.questionImageError, true);
    game.retryQuestionImage();
    assert.equal(game.questionImageError, false);
    assert.equal(game.questionImageLoaded, false);
});

test('photo questions show the resolved image and allow answering after it loads', async (context) => {
    const { game, load, calls } = mediaGame(context, 'foto', { image_url: '/images/correct.jpg' });
    assert.equal(game.questionImageUrl(), '/images/correct.jpg');
    await load();

    game.chooseQuestionOption('a');
    await Promise.resolve();

    assert.equal(calls.length, 1);
    assert.equal(calls[0].body.answer, 'a');
});

test('hotspot clicks use the actual image rectangle rather than surrounding whitespace', async (context) => {
    const { game, load, calls } = mediaGame(context, 'hotspot');
    await load();

    game.clickHotspot({
        clientX: 250, clientY: 150,
        currentTarget: { querySelector: () => ({ getBoundingClientRect: () => ({ left: 100, top: 50, width: 200, height: 200 }) }) },
    });
    await Promise.resolve();

    assert.deepEqual(calls[0].body.answer, { x: 75, y: 50 });
    assert.deepEqual(game.hotspotCursor, { x: 75, y: 50 });
});

test('hotspot clicks outside the image or on a zero-size image are ignored', async (context) => {
    const { game, load, calls } = mediaGame(context, 'hotspot');
    await load();
    const event = (x, width) => ({
        clientX: x, clientY: 150,
        currentTarget: { querySelector: () => ({ getBoundingClientRect: () => ({ left: 100, top: 50, width, height: 200 }) }) },
    });

    game.clickHotspot(event(99, 200));
    game.clickHotspot(event(301, 200));
    game.clickHotspot(event(150, 0));

    assert.deepEqual(calls, []);
});

test('hotspots support keyboard selection, large steps and edge clamping', async (context) => {
    const { game, load, calls } = mediaGame(context, 'hotspot');
    await load();
    game.focusHotspot();
    game.moveHotspotCursor({ key: 'ArrowRight', shiftKey: false, preventDefault() {} });
    for (let index = 0; index < 7; index++) {
        game.moveHotspotCursor({ key: 'ArrowUp', shiftKey: true, preventDefault() {} });
    }

    game.submitHotspot();
    await Promise.resolve();

    assert.deepEqual(calls[0].body.answer, { x: 52, y: 0 });
});

test('zoom begins cropped and reveals the full image while reduced motion skips animation', async (context) => {
    const { game, load } = mediaGame(context, 'zoom');
    const frames = [];
    const previousFrame = globalThis.requestAnimationFrame;
    globalThis.requestAnimationFrame = (callback) => frames.push(callback);
    context.after(() => {
        if (previousFrame) globalThis.requestAnimationFrame = previousFrame;
        else delete globalThis.requestAnimationFrame;
    });
    assert.equal(game.questionZoom, 3);
    await load();
    frames.shift()();
    frames.shift()();
    assert.equal(game.questionZoom, 1);

    game.reducedMotion = true;
    game.openQuestion({ id: 8, type: 'zoom', image_path: '/zoom.jpg' }, false, null, 10);

    assert.equal(game.questionZoom, 1);
});

test('ready response transport time does not extend the displayed deadline', async (context) => {
    const { game, load } = mediaGame(context);
    let finishReady;
    game.api = () => new Promise((resolve) => { finishReady = resolve; });
    const loading = load();
    context.mock.method(performance, 'now', () => 4000);

    finishReady({ time_limit_seconds: 10, remaining_ms: 10000 });
    await loading;

    assert.equal(game.blitzSeconds, 6);
});

for (const type of ['foto', 'blitz', 'zoom', 'hotspot']) {
    test(`a missing ${type} image allows leaving a theme question without points`, async (context) => {
        const { game, calls } = mediaGame(context, type, { image_url: null });
        game.isThemeQuestion = true;

        await game.skipUnavailableImage();

        assert.equal(calls.at(-1).path, '/game/4/theme-answer');
        assert.equal(calls.at(-1).body.answer, null);
        assert.equal(game.feedback.correct, false);
        assert.equal(game.feedback.points, 0);
        if (type === 'blitz') assert.equal(calls[0].path, '/game/4/question-ready');
    });
}

test('retry restores server state when the previous answer was accepted but its response was lost', async (context) => {
    const { game, load } = mediaGame(context);
    await load();
    game.api = async () => { throw new Error('Connection lost'); };
    game.draft = 'a';
    await game.submit();
    assert.equal(game.blitzError, 'Connection lost');
    const state = { active_question: null, current_score: 120 };
    const restored = [];
    game.api = async (method) => {
        assert.equal(method, 'GET');
        return state;
    };
    game.restoreProgressState = (result) => restored.push(result);

    await game.retryQuestionAnswer();

    assert.deepEqual(restored, [state]);
    assert.equal(game.question, null);
    assert.equal(game.hasQuestion, false);
});

test('a late answer response cannot replace the next question with old feedback', async (context) => {
    const { game, load } = mediaGame(context, 'foto');
    await load();
    let finishAnswer;
    game.api = () => new Promise((resolve) => { finishAnswer = resolve; });
    game.draft = 'a';
    const submitting = game.submit();
    game.openQuestion({ id: 8, type: 'mc_1goed' }, false, null, 10);

    finishAnswer({ correct: true, points_awarded: 20, feedback: 'Old answer', state: {} });
    await submitting;

    assert.equal(game.question.id, 8);
    assert.equal(game.feedback, null);
    assert.equal(game.submitting, false);
});
