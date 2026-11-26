import { createEffectSamples } from './soundSynthesis.js';

export function soundsMixin(soundPaths = {}) {
    // Keep native audio objects outside Alpine's reactive proxies.
    let audioContext;
    let masterGain;
    let wrongBufferPromise;
    let resumePromise;
    let unlockListener;
    let visibilityListener;
    let destroyed = false;
    let generation = 0;
    const voices = new Set();
    const downloadController = new AbortController();

    function loadWrongSound() {
        if (!soundPaths.wrong || destroyed) return Promise.resolve(null);
        wrongBufferPromise ??= fetch(soundPaths.wrong, { signal: downloadController.signal })
            .then((response) => {
                if (!response.ok) throw new Error('Sound unavailable');
                return response.arrayBuffer();
            })
            .then((bytes) => audioContext.decodeAudioData(bytes))
            .catch(() => {
                wrongBufferPromise = null;
                return null;
            });
        return wrongBufferPromise;
    }

    function releaseVoice(voice) {
        voice.source.onended = null;
        voice.nodes.forEach((node) => node.disconnect());
        voices.delete(voice);
    }

    function stopVoice(voice) {
        voice.source.stop();
        releaseVoice(voice);
    }

    return {
        soundEnabled: true,

        initSounds() {
            try {
                this.soundEnabled = globalThis.localStorage?.getItem('spin.settings.sound') !== 'false';
            } catch {
                // Sound can still be toggled when browser storage is unavailable.
            }
            unlockListener = () => { this.unlockSound(); };
            visibilityListener = () => {
                if (document.hidden) this.stopSounds();
            };
            document.addEventListener('pointerup', unlockListener, true);
            document.addEventListener('keydown', unlockListener, true);
            document.addEventListener('visibilitychange', visibilityListener);
        },

        async unlockSound() {
            if (destroyed || !this.soundEnabled || globalThis.document?.hidden) return false;

            try {
                if (!audioContext) {
                    const AudioContext = globalThis.AudioContext ?? globalThis.webkitAudioContext;
                    if (!AudioContext) return false;
                    audioContext = new AudioContext();
                    masterGain = audioContext.createGain();
                    masterGain.gain.value = 0.4;
                    masterGain.connect(audioContext.destination);
                }
                if (audioContext.state !== 'running') {
                    resumePromise ??= audioContext.resume().finally(() => { resumePromise = null; });
                    await resumePromise;
                }
                if (!destroyed && this.soundEnabled) loadWrongSound();
                return !destroyed && this.soundEnabled && audioContext.state === 'running';
            } catch {
                return false;
            }
        },

        setSoundEnabled(enabled) {
            if (typeof enabled !== 'boolean' || enabled === this.soundEnabled) return;
            this.soundEnabled = enabled;
            this.stopSounds();
            if (enabled) this.unlockSound();
        },

        async previewSound(kind) {
            if (await this.unlockSound()) await this.playSound(kind);
        },

        async playSound(kind) {
            if (destroyed || !this.soundEnabled || !audioContext || globalThis.document?.hidden) return false;
            const requestedGeneration = generation;
            let voice;

            try {
                if (resumePromise) await resumePromise;
                if (destroyed || !this.soundEnabled || requestedGeneration !== generation
                    || globalThis.document?.hidden || audioContext.state !== 'running') return false;

                let buffer;
                if (kind === 'wrong') {
                    buffer = await loadWrongSound();
                } else {
                    const samples = createEffectSamples(kind, audioContext.sampleRate);
                    if (!samples) return false;
                    buffer = audioContext.createBuffer(1, samples.length, audioContext.sampleRate);
                    buffer.getChannelData(0).set(samples);
                }
                if (!buffer || destroyed || !this.soundEnabled || requestedGeneration !== generation
                    || globalThis.document?.hidden || audioContext.state !== 'running') return false;

                while (voices.size >= 4) stopVoice(voices.values().next().value);
                const source = audioContext.createBufferSource();
                source.buffer = buffer;
                source.connect(masterGain);
                voice = { source, nodes: [source] };
                source.onended = () => releaseVoice(voice);
                voices.add(voice);
                source.start();
                return true;
            } catch {
                if (voice) releaseVoice(voice);
                return false;
            }
        },

        stopSounds() {
            generation++;
            voices.forEach(stopVoice);
        },

        destroySounds() {
            destroyed = true;
            downloadController.abort();
            this.stopSounds();
            document.removeEventListener('pointerup', unlockListener, true);
            document.removeEventListener('keydown', unlockListener, true);
            document.removeEventListener('visibilitychange', visibilityListener);
            masterGain?.disconnect();
            audioContext?.close().catch(() => {});
        },
    };
}
