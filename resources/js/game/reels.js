import { t } from '../i18n.js';
// The 3 reels: spinning animation, hold/unhold, and match-based points.
export function reelsMixin() {
    return {
        // Each reel shows three icons (items[1] is the one on the line); `offset`
        // counts items and is what the strip animates. Starts as in the design.
        reels: [
            { items: [1, 3, 2], offset: 1, transitionMs: 0, spinning: false, blur: null, held: false, used: false },
            { items: [6, 2, 12], offset: 1, transitionMs: 0, spinning: false, blur: null, held: false, used: false },
            { items: [5, 4, 1], offset: 1, transitionMs: 0, spinning: false, blur: null, held: false, used: false },
        ],
        hasReelResult: false,
        heldReelIndex: null,
        matchType: null,
        spinning: false,
        reelActionPending: false,
        bonusSpinsRemaining: 0,
        bonusHeldReels: [],

        applyBonusSpinState(state) {
            this.bonusSpinsRemaining = state.bonus_spins_remaining ?? 0;
            this.bonusHeldReels = state.bonus_held_reels ?? [];
        },

        canSpin() {
            return this.started && !this.isWon && (this.bonusSpinsRemaining > 0 || this.score >= this.spinCost)
                && !this.spinning && !this.reelActionPending && !this.hasQuestion && !this.ledActive && !this.themeSpinActive;
        },
        canHold(i) {
            return this.started && !this.isWon && !this.spinning && !this.reelActionPending && !this.hasQuestion
                && !this.ledActive && !this.themeSpinActive && this.hasReelResult && !this.reels[i].held && !this.reels[i].used;
        },
        canUnhold(i) {
            return this.started && !this.isWon && !this.spinning && !this.reelActionPending && !this.hasQuestion && !this.ledActive && !this.themeSpinActive && this.reels[i].held;
        },

        async spin() {
            if (!this.canSpin()) return;
            this.spinning = true;
            const bonusHeldReels = new Set(this.bonusHeldReels);
            const isBonusSpin = bonusHeldReels.size > 0;

            let data;
            try {
                data = await this.api('POST', `/game/${this.sessionId}/spin`, {});
                this.applyState(data);
                this.applyBonusSpinState(data);
                this.message = isBonusSpin ? t('Gratis bonusspin!') : t('Spin: -:cost punten', { cost: this.spinCost });
                this.playSound?.('spin');
            } catch (error) {
                this.spinning = false;
                this.message = error.message || t('Spinnen is niet gelukt. Probeer opnieuw.');
                return;
            }
            const durations = this.reducedMotion ? [0, 0, 0] : [1300, 1650, 2000];

            // The server releases every reel when all 3 were held, so those spin too.
            const heldReels = new Set(data.held_reels ?? []);
            const keptReels = isBonusSpin ? bonusHeldReels : heldReels;
            this.reels.forEach((reel, i) => {
                reel.held = heldReels.has(i + 1);
                reel.used = false;
            });

            const randomIcon = () => 1 + Math.floor(Math.random() * 16);
            const landed = data.reels.map((finalId) => [randomIcon(), finalId, randomIcon()]);

            // Held reels stay put — no strip animation for those. The strip starts
            // with what is on screen and ends with what lands.
            this.reels.forEach((reel, i) => {
                if (keptReels.has(i + 1)) { reel.spinning = false; return; }
                const spinning = Array.from({ length: 12 }, randomIcon);
                reel.items = [...reel.items, ...spinning, ...landed[i]];
                reel.offset = 1;
                reel.transitionMs = 0;
                reel.spinning = true;
                reel.blur = 'strong';
            });

            await this.$nextTick();

            this.reels.forEach((reel, i) => {
                if (keptReels.has(i + 1)) return;
                requestAnimationFrame(() => {
                    reel.transitionMs = durations[i];
                    reel.offset = reel.items.length - 2;
                });

                // The strip eases out, so the blur lightens and then goes while the
                // reel slows down — the symbols are readable before it stops.
                setTimeout(() => { reel.blur = 'soft'; }, durations[i] * 0.25);
                setTimeout(() => { reel.blur = null; }, durations[i] * 0.45);

                setTimeout(() => {
                    reel.spinning = false;
                    reel.transitionMs = 0;
                    reel.items = landed[i];
                    reel.offset = 1;
                    this.playSound?.('stop');
                }, durations[i] + 40);
            });

            setTimeout(() => {
                this.spinning = false;
                this.hasReelResult = true;
                this.matchType = data.match_type;
                this.lastPointsLabel = String(this.previewPoints(data.reels));
                this.message = this.roundMessage(data);
            }, Math.max(...durations) + 80);
        },

        // One item is 130/170 of the window's width; the line is 45.88% of it down.
        reelStripStyle(reel) {
            const transition = reel.transitionMs ? `transform ${reel.transitionMs}ms cubic-bezier(0.22,1.35,0.36,1)` : 'none';
            return `transform:translateY(calc(45.88cqw - ${reel.offset} * 76.47cqw));transition:${transition};`;
        },

        // Points for a correct answer, from config/spin.php (sent with the game state).
        previewPoints(finalReels) {
            const points = this.matchPoints ?? {};
            const unique = new Set(finalReels).size;
            return unique === 1 ? (points.triple ?? 50)
                : unique === 2 ? (points.pair ?? 40)
                : (points[`single_level_${this.level}`] ?? this.level * 10);
        },

        // Tells the player where they are in the round, so the reset never surprises them.
        roundMessage(state) {
            if (state.bonus_spins_remaining > 0) {
                return t('Nog :count gratis spins! Kies HOLD voor een vraag.', { count: state.bonus_spins_remaining });
            }
            if (state.round_spins >= state.spins_per_round) {
                return t('Laatste spin van de ronde! Kies HOLD voor een vraag.');
            }
            return t('Spin :spin van :total. Kies HOLD voor een vraag.', { spin: state.round_spins, total: state.spins_per_round });
        },

        async hold(i) {
            if (!this.canHold(i)) return;
            this.reelActionPending = true;
            try {
                const data = await this.api('POST', `/game/${this.sessionId}/hold`, { reel: i + 1 });
                this.applyState(data.state);
                // Every reel with the same symbol is held along with this one.
                this.syncReelHolds(data.state, { used: false });

                if (data.question) {
                    this.heldReelIndex = i;
                    this.lastPointsLabel = String(data.points);
                    this.openQuestion(data.question, false, null, data.points);
                }
            } catch (error) {
                this.message = error.message || t('Er ging iets mis');
            } finally {
                this.reelActionPending = false;
            }
        },

        async unhold(i) {
            if (!this.canUnhold(i)) return;
            this.reelActionPending = true;
            try {
                const data = await this.api('POST', `/game/${this.sessionId}/unhold`, { reel: i + 1 });
                this.applyState(data);
                this.reels[i].held = false;
            } catch (error) {
                this.message = error.message || t('Er ging iets mis');
            } finally {
                this.reelActionPending = false;
            }
        },

        syncReelHolds(state, { used = true } = {}) {
            const held = new Set(state?.held_reels ?? []);
            const usedReels = new Set(state?.used_reels ?? []);
            this.reels.forEach((reel, index) => {
                reel.held = held.has(index + 1);
                if (used) reel.used = usedReels.has(index + 1);
            });
        },

        toggleHold(i) {
            if (this.reels[i].held) {
                this.unhold(i);
            } else {
                this.hold(i);
            }
        },
    };
}
