import { t } from '../i18n.js';
// The question modal: opening it, building the answer draft for every
// question type, submitting it, and the follow-up effects (LED bonus,
// theme unlock, win) that a correct/wrong answer can trigger.
const BLITZ_SECONDS = 5;

export function questionMixin() {
    let blitzTimer;

    return {
        hasQuestion: false,
        isThemeQuestion: false,
        themeSlot: null,
        question: null,
        draft: null,
        feedback: null,
        pairPending: null,
        questionPoints: 0,
        submitting: false,
        questionActionPending: false,
        blitzSecondsLeft: 0,
        zoomOrigin: null,

        openQuestion(q, isTheme, slot, points) {
            this.question = q;
            this.isThemeQuestion = isTheme;
            this.themeSlot = slot;
            this.hasQuestion = true;
            this.questionPoints = points;
            this.feedback = null;
            this.pairPending = null;
            this.questionActionPending = false;
            this.draft = ['mc_2goed', 'mc_3goed', 'volgorde', 'matching', 'sleep'].includes(q.type) ? [] : null;
            this.zoomOrigin = null;
            this.startBlitzTimer(q.type === 'blitz');
        },

        // A blitz photo is only shown for a few seconds; the answers stay.
        startBlitzTimer(isBlitz) {
            clearInterval(blitzTimer);
            this.blitzSecondsLeft = isBlitz ? BLITZ_SECONDS : 0;
            if (!isBlitz) return;

            blitzTimer = setInterval(() => {
                this.blitzSecondsLeft -= 1;
                if (this.blitzSecondsLeft <= 0) clearInterval(blitzTimer);
            }, 1000);
        },

        // Zoom photos: a tap zooms in on that spot, the next tap zooms back out.
        toggleZoom(event) {
            if (this.zoomOrigin) {
                this.zoomOrigin = null;
                return;
            }
            const rect = event.currentTarget.getBoundingClientRect();
            this.zoomOrigin = {
                x: ((event.clientX - rect.left) / rect.width) * 100,
                y: ((event.clientY - rect.top) / rect.height) * 100,
            };
        },

        zoomStyle() {
            return this.zoomOrigin
                ? `transform:scale(2.5);transform-origin:${this.zoomOrigin.x}% ${this.zoomOrigin.y}%`
                : '';
        },

        devShowAnswers: globalThis.localStorage?.getItem?.('devShowAnswers') === '1',

        devAnswer() {
            return this.devShowAnswers ? (this.question?.dev_answer ?? null) : null;
        },

        devMark(key, side) {
            const a = this.devAnswer();
            if (a === null) return '';
            const k = String(key).toLowerCase();
            const type = this.question.type;
            if (type === 'volgorde') {
                const i = a.map((x) => String(x).toLowerCase()).indexOf(k);
                return i === -1 ? '' : ` ⭐ ${i + 1}`;
            }
            if (['matching', 'sleep'].includes(type)) {
                const pair = a.find((p) => String(p[side]).toLowerCase() === k);
                if (!pair) return '';
                return side === 'from' ? ` ⭐ → ${pair.to}` : ` ⭐ ${pair.to}`;
            }
            const list = (Array.isArray(a) ? a : [a]).map((x) => String(x).toLowerCase());
            return list.includes(k) ? ' ⭐' : '';
        },

        devHint() {
            const a = this.devAnswer();
            const type = this.question?.type;
            if (!this.devShowAnswers || !type) return '';
            if (type === 'schatting' && a) return a.min === a.max ? `${a.min}` : `${a.min} t/m ${a.max}`;
            if (type === 'invulzin' && a) return a.join(' / ');
            if (type === 'hotspot') return 'klik in het gele vlak';
            return '';
        },

        devHotspotPolygon() {
            const poly = this.question?.hotspots?.[0];
            if (!this.devShowAnswers || !poly) return '';
            return 'polygon(' + poly.map((p) => `${p.x}% ${p.y}%`).join(', ') + ')';
        },

        optionText(key) {
            const opt = (this.question?.options || []).find((o) => o.key === key);
            return opt ? opt.text : key;
        },

        toggleMulti(key) {
            this.draft = this.draft || [];
            const idx = this.draft.indexOf(key);
            if (idx === -1) this.draft.push(key);
            else this.draft.splice(idx, 1);
        },

        addToOrder(key) {
            this.draft = this.draft || [];
            this.draft.push(key);
        },

        pickPair(side, key) {
            if (side === 'from') {
                this.pairPending = key;
                return;
            }
            if (!this.pairPending) return;
            this.draft = this.draft || [];
            this.draft = this.draft.filter((p) => p.from !== this.pairPending);
            this.draft.push({ from: this.pairPending, to: key });
            this.pairPending = null;
        },

        // Drag a left answer onto a right one, with mouse or touch. A plain tap
        // doesn't move far enough to start a drag, so tapping still uses pickPair.
        startPairDrag(event, key) {
            if (event.button > 0) return;
            const source = event.currentTarget;
            const label = (this.question?.options?.left || []).find((option) => option.key === key)?.text ?? '';
            let ghost = null;

            const move = (moveEvent) => {
                if (!ghost && Math.hypot(moveEvent.clientX - event.clientX, moveEvent.clientY - event.clientY) < 8) return;
                if (!ghost) {
                    ghost = document.createElement('div');
                    ghost.className = 'pair-drag-ghost';
                    ghost.textContent = label;
                    ghost.style.width = `${source.offsetWidth}px`;
                    document.body.append(ghost);
                }
                ghost.style.transform = `translate(${moveEvent.clientX - source.offsetWidth / 2}px, ${moveEvent.clientY - 24}px)`;
            };
            const end = (endEvent) => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', end);
                window.removeEventListener('pointercancel', end);
                if (!ghost) return;
                ghost.remove();
                const target = document.elementFromPoint(endEvent.clientX, endEvent.clientY)?.closest('[data-pair-target]');
                if (target) {
                    this.pairPending = key;
                    this.pickPair('to', target.dataset.pairTarget);
                }
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', end);
            window.addEventListener('pointercancel', end);
        },

        pairClass(side, key) {
            const paired = (this.draft || []).some((p) => p[side] === key);
            if (paired) return 'border-cyan-300 bg-cyan-950 text-cyan-50';
            if (side === 'from' && this.pairPending === key) return 'border-fuchsia-300 bg-fuchsia-950 text-fuchsia-50';
            return 'border-white/15 bg-white/5 hover:border-cyan-400 hover:bg-white/10';
        },

        pairedWithLabel(side, key) {
            const pair = (this.draft || []).find((candidate) => candidate[side] === key);
            if (!pair) return '';

            const otherSide = side === 'from' ? 'right' : 'left';
            const otherKey = side === 'from' ? pair.to : pair.from;
            const option = (this.question?.options?.[otherSide] || []).find((candidate) => candidate.key === otherKey);

            return option ? `${side === 'from' ? '\u2192' : '\u2190'} ${option.text}` : '';
        },

        clickHotspot(evt) {
            const rect = evt.currentTarget.getBoundingClientRect();
            const x = ((evt.clientX - rect.left) / rect.width) * 100;
            const y = ((evt.clientY - rect.top) / rect.height) * 100;
            this.draft = { x, y };
            this.submit();
        },

        async submit() {
            if (this.submitting || this.feedback || this.draft === null || this.draft === undefined) return;
            this.submitting = true;
            const path = this.isThemeQuestion
                ? `/game/${this.sessionId}/theme-answer`
                : `/game/${this.sessionId}/answer`;
            let data;
            try {
                data = await this.api('POST', path, { question_id: this.question.id, answer: this.draft });
            } catch (error) {
                this.message = error.message || t('Antwoord versturen is niet gelukt. Probeer opnieuw.');
                return;
            } finally {
                this.submitting = false;
            }
            this.feedback = { correct: data.correct, text: data.feedback, points: data.points_awarded };
            this.applyState(data.state);

            if (data.correct) {
                this.lastPointsLabel = String(data.points_awarded);
                this.celebrate(data.game_won ? 'win' : 'correct');
            }
            this.message = data.correct ? t('Goed antwoord! +:points punten', { points: data.points_awarded }) : t('Helaas, geen punten erbij.');

            setTimeout(() => this.closeQuestionAndFollowUp(data), 5000);
        },

        async skip() {
            if (!this.hasQuestion || this.isThemeQuestion || this.feedback || this.submitting || this.questionActionPending) {
                return;
            }

            this.questionActionPending = true;

            try {
                const data = await this.api('POST', `/game/${this.sessionId}/skip`, {});
                this.applyState(data.state);
                this.openQuestion(data.question, false, null, data.points);
                this.lastPointsLabel = '-20';
                this.message = t('Vraag overgeslagen: -20 punten');
            } catch (error) {
                this.message = error.message || t('De vraag overslaan is niet gelukt.');
            } finally {
                this.questionActionPending = false;
            }
        },

        async reject() {
            if (!this.hasQuestion || this.isThemeQuestion || this.feedback || this.submitting || this.questionActionPending) {
                return;
            }

            this.questionActionPending = true;

            try {
                const data = await this.api('POST', `/game/${this.sessionId}/reject`, {});
                this.applyState(data.state);
                this.hasQuestion = false;
                this.question = null;
                this.draft = null;
                this.pairPending = null;
                this.heldReelIndex = null;
                this.lastPointsLabel = '-10';
                this.message = t('Vraag afgewezen: -10 punten');
            } catch (error) {
                this.message = error.message || t('De vraag afwijzen is niet gelukt.');
            } finally {
                this.questionActionPending = false;
            }
        },

        closeQuestionAndFollowUp(data) {
            if (!this.isThemeQuestion && this.heldReelIndex !== null) {
                // Right or wrong, this reel can't be held again until the next spin.
                this.reels[this.heldReelIndex].used = true;
                if (data.correct) this.reels[this.heldReelIndex].held = true;
            }
            if (this.isThemeQuestion) this.endThemeRound();
            this.heldReelIndex = null;
            this.hasQuestion = false;
            this.question = null;
            this.feedback = null;
            this.draft = null;
            this.pairPending = null;

            const followUps = [];
            if (data.trigger_led_krans) followUps.push((done) => this.runLedKrans(done));
            if (data.horizontal_bonus?.question) {
                const bonus = data.horizontal_bonus;
                followUps.push((done) => this.runThemeSpin(bonus, done));
            }
            if (data.vertical_bonus) this.say('badge');
            if (data.theme_complete) this.say('theme');
            if (data.game_won) {
                followUps.push(() => {
                    this.isWon = true;
                    this.say('win');
                });
            }

            this.runQueue(followUps);
        },

        // Runs each follow-up in order; a follow-up returning 'async' pauses
        // the queue until something else (e.g. pressStop) resumes it.
        runQueue(fns) {
            if (!fns.length) return;
            const [first, ...rest] = fns;
            const done = () => this.runQueue(rest);
            const result = first(done);
            if (result !== 'async') done();
        },
    };
}
