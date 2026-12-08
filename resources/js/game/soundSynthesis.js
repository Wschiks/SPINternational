const TAU = Math.PI * 2;

// When each reel stops after a spin, in seconds (matches the durations in reels.js).
const REEL_STOPS = [1.3, 1.65, 2.0];

/** A struck metal bell: a fundamental plus inharmonic partials that die out faster. */
function bell(time, frequency, decay) {
    if (time < 0) return 0;
    const attack = Math.min(1, time / 0.002);
    return attack * Math.exp(-time / decay) * (
        Math.sin(TAU * frequency * time) * 0.5
        + Math.sin(TAU * frequency * 2.76 * time) * 0.25 * Math.exp(-time / (decay * 0.4))
        + Math.sin(TAU * frequency * 5.4 * time) * 0.12 * Math.exp(-time / (decay * 0.2))
    );
}

/** A short mechanical click: a burst of noise with a small metal ping. */
function click(time, pitch, noise) {
    if (time < 0 || time > 0.03) return 0;
    const envelope = Math.min(1, time / 0.0005) * Math.exp(-time / 0.004);
    return envelope * (noise * 0.5 + Math.sin(TAU * pitch * time) * 0.5);
}

/** A heavy reel or lever clunk: a low thump with a click on top. */
function clunk(time, pitch, noise) {
    if (time < 0) return 0;
    const attack = Math.min(1, time / 0.001);
    return attack * Math.exp(-time / 0.035) * Math.sin(TAU * pitch * time) * 0.9 + click(time, 1800, noise) * 0.6;
}

/** Times (in seconds) of `count` coins dropping into a metal tray. */
function coinTimes(count, length, random) {
    return Array.from({ length: count }, () => random() * length).sort((a, b) => a - b);
}

const EFFECTS = {
    // Lever clunk, then the ratchet ticking of the reels; it thins out as each reel stops.
    spin(random) {
        const ticks = [];
        for (let time = 0.08; time < REEL_STOPS[2] - 0.06; time += 0.035 + (time / REEL_STOPS[2]) * 0.05) {
            ticks.push(time);
        }
        const pitch = 2200 + random() * 800;
        return {
            seconds: REEL_STOPS[2] - 0.02, // the last reel's own stop clunk ends it
            sample(time, noise) {
                let value = clunk(time, 80 + random() * 20, noise) * 0.8;
                const tick = ticks.findLast((start) => start <= time);
                if (tick !== undefined) {
                    const spinningReels = REEL_STOPS.filter((stop) => stop > tick).length;
                    value += click(time - tick, pitch, noise) * 0.45 * (spinningReels / 3);
                }
                return value;
            },
        };
    },
    // One reel landing.
    stop(random) {
        const pitch = 95 + random() * 30;
        return { seconds: 0.18, sample: (time, noise) => clunk(time, pitch, noise) };
    },
    // A single bell ding for a pair.
    pair(random) {
        const frequency = 1250 + random() * 250;
        return { seconds: 0.7, sample: (time) => bell(time, frequency, 0.18) };
    },
    // Ding-ding, rising, for a correct answer.
    correct(random) {
        const frequency = 1100 + random() * 200;
        return {
            seconds: 1,
            sample: (time) => bell(time, frequency, 0.2) + bell(time - 0.14, frequency * 1.26, 0.25),
        };
    },
    // Coins pouring into the tray for the LED bonus.
    bonus(random) {
        const coins = coinTimes(14, 1.1, random).map((start) => ({ start, frequency: 2600 + random() * 1600 }));
        return {
            seconds: 1.5,
            sample: (time) => coins.reduce((sum, coin) => sum + bell(time - coin.start, coin.frequency, 0.06), 0),
        };
    },
    // The jackpot: a ringing alarm bell with coins pouring out.
    win(random) {
        const frequency = 1000 + random() * 150;
        const coins = coinTimes(18, 1.4, random).map((start) => ({ start: start + 0.2, frequency: 2600 + random() * 1600 }));
        return {
            seconds: 1.9,
            sample(time) {
                let value = 0;
                for (let strike = 0; strike < 20; strike++) value += bell(time - strike * 0.065, frequency, 0.08);
                return value * 0.6 + coins.reduce((sum, coin) => sum + bell(time - coin.start, coin.frequency, 0.06), 0) * 0.5;
            },
        };
    },
};

export function createEffectSamples(kind, sampleRate, random = Math.random) {
    const effect = EFFECTS[kind]?.(random);
    if (!effect) return null;

    const samples = new Float32Array(Math.ceil(effect.seconds * sampleRate));
    for (let index = 0; index < samples.length; index++) {
        samples[index] = effect.sample(index / sampleRate, random() * 2 - 1);
    }

    // Keep the level safe and fade the edges so playback never clicks.
    const peak = samples.reduce((max, value) => Math.max(max, Math.abs(value)), 0);
    const gain = peak > 0.6 ? 0.6 / peak : 1;
    const fade = Math.floor(sampleRate * 0.02);
    for (let index = 0; index < samples.length; index++) {
        const edge = Math.min(1, index / fade, (samples.length - 1 - index) / fade);
        samples[index] *= gain * edge;
    }

    return samples;
}
