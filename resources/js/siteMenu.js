import { t } from './i18n.js';
const SETTINGS = {
    soundEnabled: { key: 'spin.settings.sound', defaultValue: true },
    animationsEnabled: { key: 'spin.settings.animations', defaultValue: true },
    buttonHintsEnabled: { key: 'spin.settings.buttonHints', defaultValue: true },
    highContrastEnabled: { key: 'spin.settings.highContrast', defaultValue: false },
    autoTutorialEnabled: { key: 'spin.settings.autoTutorial', defaultValue: true },
};

function readSetting(setting) {
    try {
        const storedValue = window.localStorage.getItem(setting.key);

        return storedValue === null ? setting.defaultValue : storedValue === 'true';
    } catch {
        return setting.defaultValue;
    }
}

function storeSetting(setting, value) {
    try {
        window.localStorage.setItem(setting.key, String(value));
    } catch {
        // The setting still applies for this page when storage is unavailable.
    }
}

export function createSiteMenu() {
    return {
        menuOpen: false,
        activePanel: 'main',
        sessionId: null,
        currentScore: null,
        scoreHistory: [],
        historyFilter: 'today',
        historyEvents: [],
        historyLoading: false,
        soundEnabled: readSetting(SETTINGS.soundEnabled),
        animationsEnabled: readSetting(SETTINGS.animationsEnabled),
        buttonHintsEnabled: readSetting(SETTINGS.buttonHintsEnabled),
        highContrastEnabled: readSetting(SETTINGS.highContrastEnabled),
        autoTutorialEnabled: readSetting(SETTINGS.autoTutorialEnabled),

        init() {
            this.applySettings();
        },

        toggleMenu(gameState = {}) {
            this.updateGameState(gameState);

            if (this.menuOpen) {
                this.closeMenu();

                return;
            }

            this.menuOpen = true;
            this.activePanel = 'main';
            this.$nextTick(() => this.$refs.menuPanel?.focus());
        },

        closeMenu(returnFocus = true) {
            this.menuOpen = false;
            this.activePanel = 'main';

            if (returnFocus) {
                this.$nextTick(() => this.$refs.menuButton?.focus());
            }
        },

        showPanel(panel) {
            this.activePanel = panel;
            if (panel === 'history') this.loadHistory();
            this.$nextTick(() => this.$refs.panelHeading?.focus());
        },

        updateGameState(gameState = {}) {
            if (gameState.sessionId) {
                this.sessionId = gameState.sessionId;
            }

            if (Number.isFinite(gameState.score)) {
                this.currentScore = gameState.score;
            }

            if (Array.isArray(gameState.scoreHistory)) {
                this.scoreHistory = gameState.scoreHistory;
            }

            if (this.menuOpen && this.activePanel === 'history') {
                this.loadHistory();
            }
        },

        // Every game of the logged-in player; the URL is only on the page when logged in.
        async loadHistory() {
            const url = this.$root.dataset.historyUrl;
            if (!url || this.historyLoading) return;

            this.historyLoading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) this.historyEvents = (await response.json()).events;
            } catch {
                // The list keeps what it had; opening the panel again retries.
            } finally {
                this.historyLoading = false;
            }
        },

        // The events of the chosen period ('today' or 'all'), grouped per day, newest first.
        get historyGroups() {
            const dayKey = (date) => `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`;
            const todayKey = dayKey(new Date());
            const groups = [];

            for (const event of this.historyEvents) {
                const date = new Date(event.timestamp);
                const key = dayKey(date);
                if (this.historyFilter === 'today' && key !== todayKey) continue;

                if (groups.at(-1)?.key !== key) {
                    groups.push({ key, label: key === todayKey ? t('Vandaag') : this.formatEventDay(date), events: [] });
                }
                groups.at(-1).events.push(event);
            }

            return groups;
        },

        formatEventDay(date) {
            return new Intl.DateTimeFormat(globalThis.document?.documentElement.lang === 'en' ? 'en-GB' : 'nl-NL', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
            }).format(date);
        },

        startTutorial() {
            this.closeMenu(false);
            window.dispatchEvent(new CustomEvent('start-game-tutorial'));
        },

        toggleSetting(name) {
            if (!Object.hasOwn(SETTINGS, name)) {
                return;
            }

            this[name] = !this[name];
            storeSetting(SETTINGS[name], this[name]);
            this.applySettings();
        },

        applySettings() {
            document.documentElement.classList.toggle('game-user-reduced-motion', !this.animationsEnabled);
            document.documentElement.classList.toggle('game-button-tooltips-disabled', !this.buttonHintsEnabled);
            document.documentElement.classList.toggle('game-high-contrast', this.highContrastEnabled);

            window.dispatchEvent(new CustomEvent('game-settings-changed', {
                detail: {
                    soundEnabled: this.soundEnabled,
                    animationsEnabled: this.animationsEnabled,
                    buttonHintsEnabled: this.buttonHintsEnabled,
                    highContrastEnabled: this.highContrastEnabled,
                    autoTutorialEnabled: this.autoTutorialEnabled,
                },
            }));
        },

        historyLabel(eventType) {
            return {
                starting_points: t('Startpunten'),
                spin_cost: 'Spin',
                question_correct: t('Goed antwoord'),
                penalty_skip: t('Vraag overgeslagen'),
                penalty_reject: t('Vraag afgewezen'),
                led_bonus: t('LED-bonus'),
                theme_correct: t('Themavraag goed'),
                theme_completion_bonus: t('Thema voltooid'),
                vertical_bonus: t('Verticale bonus'),
            }[eventType] ?? t('Score aangepast');
        },

        formatEventTime(timestamp) {
            const date = new Date(timestamp);

            if (Number.isNaN(date.getTime())) {
                return '';
            }

            return new Intl.DateTimeFormat(globalThis.document?.documentElement.lang === 'en' ? 'en-GB' : 'nl-NL', {
                hour: '2-digit',
                minute: '2-digit',
            }).format(date);
        },
    };
}
