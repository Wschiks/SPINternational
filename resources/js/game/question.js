import { t } from '../i18n.js';
// The question modal: opening it, building the answer draft for every
// question type, submitting it, and the follow-up effects (LED bonus,
// theme unlock, win) that a correct/wrong answer can trigger.
import { pairsMixin } from './pairs.js';
import { questionMediaMixin } from './questionMedia.js';

export function questionMixin() {
    return {
        ...pairsMixin(),
        ...questionMediaMixin(),
        hasQuestion: false,
        isThemeQuestion: false,
        themeSlot: null,
        question: null,
        draft: null,
        feedback: null,
        questionPoints: 0,
        submitting: false,
        questionActionPending: false,

        openQuestion(q, isTheme, slot, points) {
            this.resetPairInteraction();
            this.question = q;
            this.isThemeQuestion = isTheme;
            this.themeSlot = slot;
            this.hasQuestion = true;
            this.questionPoints = points;
            this.feedback = null;
            this.questionActionPending = false;
            this.submitting = false;
            this.draft = ['mc_2goed', 'mc_3goed', 'volgorde', 'matching', 'sleep'].includes(q.type) ? [] : null;
            this.resetQuestionMedia();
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

        async submit(timedOut = false, unavailableImage = false) {
            if (this.submitting || this.questionActionPending || this.feedback) return;
            if (timedOut && (this.question?.type !== 'blitz' || !this.blitzExpired)) return;
            if (unavailableImage && (!this.hasQuestionImage() || !this.questionImageError)) return;
            if (!timedOut && !unavailableImage && (this.draft === null || this.draft === undefined || !this.canAnswerQuestion())) return;
            if (!timedOut && !unavailableImage && this.question?.type === 'blitz') {
                this.updateBlitzClock();
                if (this.blitzExpired) return;
            }
            if (['matching', 'sleep'].includes(this.question?.type) && !this.pairsComplete()) return;
            this.cancelPairDrag();
            this.submitting = true;
            this.blitzError = '';
            const version = this.questionMediaVersion;
            const path = this.isThemeQuestion
                ? `/game/${this.sessionId}/theme-answer`
                : `/game/${this.sessionId}/answer`;
            let data;
            try {
                data = await this.api('POST', path, { question_id: this.question.id, answer: timedOut || unavailableImage ? null : this.draft });
            } catch (error) {
                if (version !== this.questionMediaVersion) return;
                this.message = error.message || t('Antwoord versturen is niet gelukt. Probeer opnieuw.');
                if (unavailableImage) this.questionImageActionError = this.message;
                if (this.question?.type === 'blitz') this.blitzError = this.message;
                return;
            } finally {
                if (version === this.questionMediaVersion) this.submitting = false;
            }
            if (version !== this.questionMediaVersion) return;
            this.stopBlitzClock();
            this.blitzError = '';
            this.feedback = { correct: data.correct, text: data.feedback, points: data.points_awarded };
            this.applyState(data.state);

            if (data.correct) {
                this.lastPointsLabel = String(data.points_awarded);
                this.celebrate(data.game_won ? 'win' : 'correct');
            } else {
                this.playSound?.('wrong');
            }
            this.message = data.timed_out ? t('Tijd verstreken! Geen punten erbij.')
                : data.correct ? t('Goed antwoord! +:points punten', { points: data.points_awarded }) : t('Helaas, geen punten erbij.');

            setTimeout(() => {
                if (version === this.questionMediaVersion) this.closeQuestionAndFollowUp(data);
            }, 5000);
        },

        async skip() {
            if (!this.hasQuestion || this.isThemeQuestion || this.feedback || this.submitting || this.questionActionPending) {
                return;
            }

            this.cancelPairDrag();
            this.questionActionPending = true;

            try {
                const data = await this.api('POST', `/game/${this.sessionId}/skip`, {});
                this.applyState(data.state);
                this.openQuestion(data.question, false, null, data.points);
                this.lastPointsLabel = String(data.penalty);
                this.message = t('Vraag overgeslagen: :points punten', { points: data.penalty });
            } catch (error) {
                this.message = error.message || t('De vraag overslaan is niet gelukt.');
            } finally {
                this.questionActionPending = false;
                this.resumeBlitzClock();
            }
        },

        async reject() {
            if (!this.hasQuestion || this.isThemeQuestion || this.feedback || this.submitting || this.questionActionPending) {
                return;
            }

            this.cancelPairDrag();
            this.questionActionPending = true;

            try {
                const data = await this.api('POST', `/game/${this.sessionId}/reject`, {});
                this.applyState(data.state);
                this.hasQuestion = false;
                this.destroyQuestionMedia();
                this.question = null;
                this.draft = null;
                this.resetPairInteraction();
                if (this.heldReelIndex !== null) this.reels[this.heldReelIndex].held = false;
                this.heldReelIndex = null;
                this.lastPointsLabel = String(data.penalty);
                this.message = t('Vraag afgewezen: :points punten', { points: data.penalty });
            } catch (error) {
                this.message = error.message || t('De vraag afwijzen is niet gelukt.');
            } finally {
                this.questionActionPending = false;
                this.resumeBlitzClock();
            }
        },

        closeQuestionAndFollowUp(data) {
            this.destroyQuestionMedia();
            if (!this.isThemeQuestion && this.heldReelIndex !== null) {
                // Right or wrong, this reel can't be held again until the next spin.
                this.reels[this.heldReelIndex].used = true;
                // A correct answer keeps the reel held; a wrong one releases it.
                this.reels[this.heldReelIndex].held = !!data.correct;
            }
            if (this.isThemeQuestion) this.endThemeRound();
            this.heldReelIndex = null;
            this.hasQuestion = false;
            this.question = null;
            this.feedback = null;
            this.draft = null;
            this.resetPairInteraction();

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
