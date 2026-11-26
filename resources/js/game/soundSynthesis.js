const TAU = Math.PI * 2;
const MELODIES = {
    spin: [[0, 7, 12, 7, 0, 12], [0, 4, 7, 12, 7, 16], [12, 7, 0, 7, 12, 19]],
    pair: [[0, 7], [4, 12], [7, 16]],
    correct: [[0, 4, 7, 12], [0, 7, 12, 16], [7, 12, 16, 19]],
    bonus: [[0, 7, 12, 16, 19, 24], [0, 4, 7, 12, 19, 24], [7, 12, 16, 19, 24, 28]],
    win: [[0, 4, 7, 12, 7, 12, 16, 19, 24], [0, 7, 12, 16, 12, 19, 16, 19, 24]],
};

export function createEffectSamples(kind, sampleRate, random = Math.random) {
    const variants = MELODIES[kind];
    if (!variants) return null;

    const notes = variants[Math.floor(random() * variants.length)];
    const root = [220, 261.63, 293.66][Math.floor(random() * 3)];
    const noteDuration = (kind === 'win' ? 0.15 : 0.075) + random() * 0.035;
    const samples = new Float32Array(Math.ceil(notes.length * noteDuration * sampleRate));

    for (let index = 0; index < samples.length; index++) {
        const time = index / sampleRate;
        const noteIndex = Math.min(notes.length - 1, Math.floor(time / noteDuration));
        const noteTime = time - noteIndex * noteDuration;
        const frequency = root * 2 ** (notes[noteIndex] / 12);
        const phase = TAU * frequency * noteTime;
        const envelope = Math.min(1, noteTime / 0.006) * (1 - noteTime / noteDuration) ** 1.5;
        samples[index] = envelope * (Math.sin(phase) * 0.45 + Math.sin(phase * 2) * 0.1 + Math.sin(phase * 3) * 0.05);
    }

    return samples;
}
