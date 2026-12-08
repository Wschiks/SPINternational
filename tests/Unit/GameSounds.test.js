import assert from 'node:assert/strict';
import test from 'node:test';
import { createEffectSamples } from '../../resources/js/game/soundSynthesis.js';
import { soundsMixin } from '../../resources/js/game/sounds.js';
import { questionMixin } from '../../resources/js/game/question.js';
import { effectsMixin } from '../../resources/js/game/effects.js';
import { createSiteMenu } from '../../resources/js/siteMenu.js';

function seededRandom(seed) {
    return () => {
        seed = (seed * 1664525 + 1013904223) >>> 0;
        return seed / 4294967296;
    };
}

function audioEnvironment(context, savedSetting = null) {
    const instances = [];
    const listeners = new Map();
    const settings = new Map(savedSetting === null ? [] : [['spin.settings.sound', savedSetting]]);
    const events = [];
    const downloads = [];
    const encodedSound = new ArrayBuffer(16);
    const decodedSound = { duration: 2.1 };

    function node() {
        return {
            connections: [],
            disconnected: false,
            connect(target) { this.connections.push(target); },
            disconnect() { this.disconnected = true; },
        };
    }

    class AudioContext {
        constructor() {
            this.sampleRate = 22050;
            this.state = 'suspended';
            this.destination = {};
            this.sources = [];
            this.decoded = [];
            instances.push(this);
        }
        createGain() { return { ...node(), gain: { value: 1 } }; }
        createBuffer(channels, length, sampleRate) {
            const data = Array.from({ length: channels }, () => new Float32Array(length));
            return { duration: length / sampleRate, getChannelData: (channel) => data[channel] };
        }
        createBufferSource() {
            const source = {
                ...node(), started: false, stopped: false, onended: null,
                start() { this.started = true; },
                stop() { this.stopped = true; },
            };
            this.sources.push(source);
            return source;
        }
        async decodeAudioData(bytes) {
            this.decoded.push(bytes);
            return decodedSound;
        }
        async resume() { this.state = 'running'; }
        async close() { this.state = 'closed'; }
    }

    const localStorage = { getItem: (key) => settings.get(key) ?? null, setItem: (key, value) => settings.set(key, value) };
    const document = {
        hidden: false,
        documentElement: { classList: { toggle() {} } },
        addEventListener: (name, listener) => listeners.set(name, listener),
        removeEventListener: (name, listener) => {
            if (listeners.get(name) === listener) listeners.delete(name);
        },
    };
    const replacements = {
        AudioContext, document, localStorage,
        window: { localStorage, dispatchEvent: (event) => events.push(event) },
        fetch: async (url, options) => {
            downloads.push({ url, options });
            return { ok: true, arrayBuffer: async () => encodedSound };
        },
    };
    const originalGlobals = new Map();
    for (const [key, value] of Object.entries(replacements)) {
        originalGlobals.set(key, Object.getOwnPropertyDescriptor(globalThis, key));
        Object.defineProperty(globalThis, key, { value, writable: true, configurable: true });
    }

    const game = soundsMixin({ wrong: '/audio/game/windows-xp-error.mp3' });
    game.initSounds();
    context.after(() => {
        game.destroySounds();
        for (const [key, descriptor] of originalGlobals) {
            if (descriptor) Object.defineProperty(globalThis, key, descriptor);
            else delete globalThis[key];
        }
    });
    return { game, instances, listeners, settings, events, document, downloads, encodedSound, decodedSound };
}

for (const kind of ['spin', 'stop', 'pair', 'correct', 'bonus', 'win']) {
    test(`${kind} produces short, varied audio without clipped samples or clicks at its edges`, () => {
        const samples = createEffectSamples(kind, 48000, seededRandom(1));
        const alternative = createEffectSamples(kind, 48000, seededRandom(9999));

        assert.ok(samples.length > 4800 && samples.length < 96000);
        assert.ok(samples.every((value) => Number.isFinite(value) && Math.abs(value) <= 0.7));
        assert.ok(samples.some((value) => Math.abs(value) > 0.1));
        assert.equal(Math.abs(samples[0]), 0);
        assert.ok(Math.abs(samples.at(-1)) < 0.01);
        assert.ok(samples.length !== alternative.length || samples.some((value, index) => value !== alternative[index]));
    });
}

test('audio is not initialized or queued on page load before interaction', async (context) => {
    const { game, instances, listeners, downloads } = audioEnvironment(context);

    assert.equal(await game.playSound('correct'), false);
    assert.equal(instances.length, 0);
    assert.equal(downloads.length, 0);
    listeners.get('pointerup')();
    assert.equal(await game.playSound('correct'), true);
    assert.equal(instances.length, 1);
    assert.equal(instances[0].sources.length, 1);
    assert.equal(instances[0].sources[0].started, true);
});

test('saved mute prevents sound and enabling it works from keyboard interaction', async (context) => {
    const { game, instances, listeners } = audioEnvironment(context, 'false');
    listeners.get('keydown')();
    assert.equal(await game.playSound('wrong'), false);
    assert.equal(instances.length, 0);

    game.setSoundEnabled(true);
    await game.playSound('correct');

    assert.equal(instances[0].sources.length, 1);
});

test('incorrect answers play the exact downloaded recording and reuse its decoded buffer', async (context) => {
    const { game, instances, downloads, encodedSound, decodedSound } = audioEnvironment(context);
    await game.unlockSound();

    await game.playSound('wrong');
    await game.playSound('wrong');

    const source = instances[0].sources[0];
    assert.deepEqual(downloads.map((download) => download.url), ['/audio/game/windows-xp-error.mp3']);
    assert.deepEqual(instances[0].decoded, [encodedSound]);
    assert.equal(source.buffer, decodedSound);
    assert.equal(instances[0].sources[1].buffer, decodedSound);
    assert.equal(source.connections.length, 1);
    assert.equal(source.started, true);
    assert.equal(source.disconnected, false);
    source.onended();
    assert.equal(source.disconnected, true);
});

test('muting stops current sounds and their reverb immediately', async (context) => {
    const { game, instances } = audioEnvironment(context);
    await game.unlockSound();
    await game.playSound('wrong');

    game.setSoundEnabled(false);

    assert.equal(instances[0].sources[0].stopped, true);
    assert.equal(instances[0].sources[0].disconnected, true);
    assert.equal(await game.playSound('bonus'), false);
    assert.equal(instances[0].sources.length, 1);
});

test('a pending audio resume cannot replay stale effects after muting and unmuting', async (context) => {
    const { game, instances } = audioEnvironment(context);
    await game.unlockSound();
    const audio = instances[0];
    audio.state = 'suspended';
    let finishResume;
    audio.resume = () => new Promise((resolve) => {
        finishResume = () => { audio.state = 'running'; resolve(); };
    });
    const unlocking = game.unlockSound();
    const playing = game.playSound('wrong');

    game.setSoundEnabled(false);
    game.setSoundEnabled(true);
    finishResume();
    await unlocking;

    assert.equal(await playing, false);
    assert.equal(audio.sources.length, 0);
});

test('muting during a sound download prevents it from playing after the download finishes', async (context) => {
    const { game, instances } = audioEnvironment(context);
    let finishDownload;
    globalThis.fetch = () => new Promise((resolve) => { finishDownload = resolve; });
    await game.unlockSound();
    const playing = game.playSound('wrong');

    game.setSoundEnabled(false);
    game.setSoundEnabled(true);
    finishDownload({ ok: true, arrayBuffer: async () => new ArrayBuffer(16) });

    assert.equal(await playing, false);
    assert.equal(instances[0].sources.length, 0);
});

test('failed sound downloads are silent and can be retried without affecting other effects', async (context) => {
    const { game, instances } = audioEnvironment(context);
    globalThis.fetch = async () => ({ ok: false });
    await game.unlockSound();

    assert.equal(await game.playSound('wrong'), false);
    assert.equal(await game.playSound('correct'), true);
    globalThis.fetch = async () => ({ ok: true, arrayBuffer: async () => new ArrayBuffer(16) });
    assert.equal(await game.playSound('wrong'), true);
    assert.equal(instances[0].sources.length, 2);
});

test('undecodable recordings do not interrupt the game', async (context) => {
    const { game, instances } = audioEnvironment(context);
    const unlocking = game.unlockSound();
    instances[0].decodeAudioData = async () => { throw new Error('Invalid MP3'); };
    await unlocking;

    assert.equal(await game.playSound('wrong'), false);
    assert.equal(instances[0].sources.length, 0);
});

test('hiding the page stops effects and destruction removes audio listeners', async (context) => {
    const { game, instances, listeners, document } = audioEnvironment(context);
    await game.unlockSound();
    await game.playSound('spin');

    document.hidden = true;
    listeners.get('visibilitychange')();

    assert.equal(instances[0].sources[0].stopped, true);
    assert.equal(await game.playSound('wrong'), false);
    game.destroySounds();
    assert.equal(listeners.size, 0);
    assert.equal(instances[0].state, 'closed');
});

test('rapid effects are limited to four voices and old voices are disconnected', async (context) => {
    const { game, instances } = audioEnvironment(context);
    await game.unlockSound();

    for (let index = 0; index < 8; index++) await game.playSound('pair');

    const sources = instances[0].sources;
    assert.equal(sources.filter((source) => !source.stopped).length, 4);
    assert.ok(sources.slice(0, 4).every((source) => source.disconnected));
    sources[7].onended();
    assert.equal(sources[7].disconnected, true);
});

test('unsupported audio and denied resume do not break game actions', async (context) => {
    const { game, instances } = audioEnvironment(context);
    const AudioContext = globalThis.AudioContext;
    globalThis.AudioContext = undefined;
    assert.equal(await game.unlockSound(), false);
    assert.equal(await game.playSound('wrong'), false);
    globalThis.AudioContext = AudioContext;
    await game.unlockSound();
    instances[0].state = 'suspended';
    instances[0].resume = async () => { throw new Error('Audio blocked'); };

    assert.equal(await game.unlockSound(), false);
    assert.equal(await game.playSound('correct'), false);
});

test('sound settings persist and are included in the game settings event', (context) => {
    const { settings, events, game } = audioEnvironment(context);
    const menu = createSiteMenu();

    menu.toggleSetting('soundEnabled');

    assert.equal(settings.get('spin.settings.sound'), 'false');
    assert.equal(createSiteMenu().soundEnabled, false);
    game.setSoundEnabled(events.at(-1).detail.soundEnabled);
    assert.equal(game.soundEnabled, false);
});

for (const correct of [false, true]) {
    test(`${correct ? 'correct' : 'incorrect'} answers trigger one matching sound even with animations disabled`, async (context) => {
        context.mock.timers.enable({ apis: ['setTimeout'] });
        const played = [];
        const game = {
            ...questionMixin(), ...effectsMixin(), sessionId: 4, reducedMotion: true,
            playSound: (kind) => played.push(kind), applyState() {},
            api: async () => ({ correct, feedback: '', points_awarded: correct ? 20 : 0, state: {} }),
        };
        game.openQuestion({ id: 7, type: 'mc_1goed' }, false, null, 20);
        game.draft = 'a';

        await game.submit();
        await game.submit();

        assert.deepEqual(played, [correct ? 'correct' : 'wrong']);
    });
}

test('a failed answer request does not play an incorrect-answer sound', async () => {
    const played = [];
    const game = {
        ...questionMixin(), sessionId: 4, playSound: (kind) => played.push(kind),
        api: async () => { throw new Error('Offline'); },
    };
    game.openQuestion({ id: 7, type: 'mc_1goed' }, false, null, 20);
    game.draft = 'a';

    await game.submit();

    assert.deepEqual(played, []);
    assert.equal(game.message, 'Offline');
});
