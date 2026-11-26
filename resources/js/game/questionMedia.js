const IMAGE_TYPES = ['foto', 'zoom', 'blitz', 'hotspot'];

export function questionMediaMixin() {
    let blitzInterval;
    let blitzDeadline = null;
    let zoomFrame;

    return {
        questionMediaVersion: 0,
        questionImageLoaded: false,
        questionImageError: false,
        questionImageActionError: '',
        questionZoom: 1,
        hotspotCursor: null,
        blitzSeconds: 10,
        blitzLimit: 10,
        blitzStarted: false,
        blitzExpired: false,
        blitzStarting: false,
        blitzError: '',

        hasQuestionImage() {
            return !!this.question?.image_path || IMAGE_TYPES.includes(this.question?.type);
        },

        questionImageUrl() {
            if (!this.question) return null;
            return Object.hasOwn(this.question, 'image_url') ? this.question.image_url : this.question.image_path;
        },

        resetQuestionMedia() {
            this.stopBlitzClock();
            if (zoomFrame !== undefined) globalThis.cancelAnimationFrame?.(zoomFrame);
            this.questionMediaVersion++;
            blitzDeadline = null;
            this.questionImageLoaded = false;
            this.questionImageActionError = '';
            this.questionImageError = this.hasQuestionImage() && !this.questionImageUrl();
            this.questionZoom = this.question?.type === 'zoom' && !this.reducedMotion ? 3 : 1;
            this.hotspotCursor = null;
            this.blitzSeconds = 10;
            this.blitzLimit = 10;
            this.blitzStarted = false;
            this.blitzExpired = false;
            this.blitzStarting = false;
            this.blitzError = '';
        },

        async questionImageDidLoad(event, version) {
            if (version !== this.questionMediaVersion || !this.question || !event.target.naturalWidth) return;
            this.questionImageLoaded = true;
            this.questionImageError = false;

            if (this.question.type === 'blitz') await this.startBlitzClock();
            if (this.question?.type === 'zoom' && !this.reducedMotion) {
                zoomFrame = requestAnimationFrame(() => {
                    zoomFrame = requestAnimationFrame(() => {
                        if (version === this.questionMediaVersion) this.questionZoom = 1;
                    });
                });
            }
        },

        questionImageDidFail(version) {
            if (version !== this.questionMediaVersion) return;
            this.questionImageLoaded = false;
            this.questionImageError = true;
        },

        retryQuestionImage() {
            if (!this.questionImageUrl() || this.feedback || this.submitting || this.questionActionPending) return;
            this.questionMediaVersion++;
            this.questionImageLoaded = false;
            this.questionImageError = false;
            this.blitzStarting = false;
        },

        canAnswerQuestion() {
            if (!this.hasQuestion || this.feedback || this.submitting || this.questionActionPending) return false;
            if (this.hasQuestionImage() && (!this.questionImageLoaded || this.questionImageError)) return false;
            return this.question?.type !== 'blitz' || (this.blitzStarted && !this.blitzExpired && !this.blitzStarting);
        },

        chooseQuestionOption(key) {
            if (this.question?.type === 'blitz') this.updateBlitzClock();
            if (!this.canAnswerQuestion()) return;
            this.draft = key;
            this.submit();
        },

        async startBlitzClock() {
            if (this.question?.type !== 'blitz' || !this.questionImageLoaded || this.feedback || this.blitzStarting) return;
            const version = this.questionMediaVersion;
            const requestedAt = performance.now();
            this.blitzStarting = true;
            this.blitzError = '';

            try {
                const timer = await this.api('POST', `/game/${this.sessionId}/question-ready`, {
                    question_id: this.question.id,
                    kind: this.isThemeQuestion ? 'theme' : 'regular',
                });
                if (version !== this.questionMediaVersion) return;
                this.blitzLimit = timer.time_limit_seconds;
                // Include transport time so the display never grants time beyond the server's deadline.
                blitzDeadline = requestedAt + Math.max(0, timer.remaining_ms);
                this.blitzStarted = true;
                this.blitzStarting = false;
                this.resumeBlitzClock();
            } catch (error) {
                if (version === this.questionMediaVersion) {
                    this.blitzError = error.message || 'De timer kon niet worden gestart. Probeer opnieuw.';
                }
            } finally {
                if (version === this.questionMediaVersion) this.blitzStarting = false;
            }
        },

        resumeBlitzClock() {
            this.stopBlitzClock();
            if (this.question?.type !== 'blitz' || blitzDeadline === null || this.feedback) return;
            this.updateBlitzClock();
            if (!this.blitzExpired) blitzInterval = setInterval(() => this.updateBlitzClock(), 100);
        },

        updateBlitzClock() {
            if (blitzDeadline === null || this.feedback || this.question?.type !== 'blitz') return;
            const remaining = Math.max(0, blitzDeadline - performance.now());
            this.blitzSeconds = Math.ceil(remaining / 1000);
            if (remaining > 0) return;

            this.blitzExpired = true;
            this.stopBlitzClock();
            if (!this.submitting && !this.questionActionPending && !this.blitzError) this.submit(true);
        },

        stopBlitzClock() {
            clearInterval(blitzInterval);
            blitzInterval = undefined;
        },

        async retryQuestionAnswer() {
            if (this.questionActionPending || this.submitting) return;
            const version = this.questionMediaVersion;
            this.questionActionPending = true;
            try {
                const state = await this.api('GET', `/game/${this.sessionId}/state`);
                if (version !== this.questionMediaVersion) return;
                const active = state.active_question;
                if (active?.question.id === this.question?.id && active.kind === (this.isThemeQuestion ? 'theme' : 'regular')) {
                    this.blitzError = '';
                    this.questionActionPending = false;
                    if (this.questionImageError) await this.skipUnavailableImage();
                    else await this.submit(this.blitzExpired);
                } else {
                    this.destroyQuestionMedia();
                    if (this.isThemeQuestion) this.endThemeRound();
                    this.hasQuestion = false;
                    this.question = null;
                    this.draft = null;
                    this.feedback = null;
                    this.resetPairInteraction();
                    this.restoreProgressState(state);
                    this.message = 'Spelstatus hersteld na de verbindingsfout.';
                }
            } catch (error) {
                if (version === this.questionMediaVersion) {
                    const message = error.message || 'Hervatten is niet gelukt. Probeer opnieuw.';
                    if (this.questionImageError) this.questionImageActionError = message;
                    else this.blitzError = message;
                }
            } finally {
                this.questionActionPending = false;
            }
        },

        async skipUnavailableImage() {
            if (!this.questionImageError || !this.hasQuestion || this.feedback || this.submitting || this.questionActionPending) return;
            const version = this.questionMediaVersion;
            this.questionImageActionError = '';
            this.questionActionPending = true;
            try {
                if (this.question.type === 'blitz') {
                    await this.api('POST', `/game/${this.sessionId}/question-ready`, {
                        question_id: this.question.id,
                        kind: this.isThemeQuestion ? 'theme' : 'regular',
                    });
                }
                if (version !== this.questionMediaVersion) return;
                this.questionActionPending = false;
                await this.submit(false, true);
            } catch (error) {
                if (version === this.questionMediaVersion) this.questionImageActionError = error.message || 'Verdergaan is niet gelukt. Probeer opnieuw.';
            } finally {
                this.questionActionPending = false;
            }
        },

        clickHotspot(event) {
            if (this.question?.type !== 'hotspot' || !this.canAnswerQuestion()) return;
            const image = event.currentTarget.querySelector('img');
            const rect = image?.getBoundingClientRect();
            if (!rect || rect.width <= 0 || rect.height <= 0) return;
            const x = ((event.clientX - rect.left) / rect.width) * 100;
            const y = ((event.clientY - rect.top) / rect.height) * 100;
            if (!Number.isFinite(x) || !Number.isFinite(y) || x < 0 || x > 100 || y < 0 || y > 100) return;
            this.hotspotCursor = { x, y };
            this.submitHotspot();
        },

        focusHotspot() {
            if (this.canAnswerQuestion()) this.hotspotCursor ??= { x: 50, y: 50 };
        },

        moveHotspotCursor(event) {
            const directions = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
            const direction = directions[event.key];
            if (!direction || !this.canAnswerQuestion()) return;
            event.preventDefault();
            this.focusHotspot();
            const step = event.shiftKey ? 10 : 2;
            this.hotspotCursor = {
                x: Math.min(100, Math.max(0, this.hotspotCursor.x + direction[0] * step)),
                y: Math.min(100, Math.max(0, this.hotspotCursor.y + direction[1] * step)),
            };
        },

        submitHotspot() {
            if (!this.canAnswerQuestion() || !this.hotspotCursor) return;
            this.draft = { ...this.hotspotCursor };
            this.submit();
        },

        devHotspotPolygons() {
            return this.devShowAnswers ? (this.question?.hotspots ?? []).map((polygon) =>
                'polygon(' + polygon.map((point) => `${point.x}% ${point.y}%`).join(', ') + ')') : [];
        },

        destroyQuestionMedia() {
            this.stopBlitzClock();
            this.questionMediaVersion++;
            if (zoomFrame !== undefined) globalThis.cancelAnimationFrame?.(zoomFrame);
        },
    };
}
