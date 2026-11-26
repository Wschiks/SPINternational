export function pairsMixin() {
    return {
        pairPending: null,
        pairDrag: null,
        pairDropTarget: null,
        pairSuppressClick: false,
        pairAnnouncement: '',

        canEditPairs() {
            return this.hasQuestion && ['matching', 'sleep'].includes(this.question?.type)
                && !this.feedback && !this.submitting && !this.questionActionPending;
        },

        pairsComplete() {
            const left = this.question?.options?.left ?? [];
            return left.length > 0 && this.draft?.length === left.length
                && left.every((option) => this.draft.some((pair) => pair.from === option.key));
        },

        pickPair(side, key, event) {
            // Pointer capture sends the click after a drag back to the source button.
            if (event?.detail > 0 && this.pairSuppressClick) {
                this.pairSuppressClick = false;
                return;
            }
            if (!this.canEditPairs() || this.pairDrag?.active) return;
            if (side === 'from') {
                this.pairPending = key;
                return;
            }
            if (this.pairPending !== null) this.connectPair(this.pairPending, key);
        },

        connectPair(from, to) {
            if (!this.canEditPairs()) return;
            const source = this.question.options.left.find((option) => option.key === from);
            const target = this.question.options.right.find((option) => option.key === to);
            if (!source || !target) return;

            this.draft = (this.draft || []).filter((pair) => pair.from !== from && pair.to !== to);
            this.draft.push({ from, to });
            this.pairPending = null;
            this.pairAnnouncement = `${source.text} gekoppeld aan ${target.text}.`;
            this.playSound?.('pair');
        },

        pairClass(side, key) {
            if (side === 'from' && this.pairDrag?.active && this.pairDrag.from === key) {
                return 'cursor-grabbing border-fuchsia-300 bg-fuchsia-950 text-fuchsia-50 opacity-40';
            }
            if (side === 'to' && this.pairDrag?.active) {
                return this.pairDropTarget === key
                    ? 'border-yellow-300 bg-yellow-950 text-yellow-50 ring-2 ring-yellow-300'
                    : 'border-dashed border-cyan-400 bg-cyan-950 text-cyan-50';
            }
            if (side === 'from' && this.pairPending === key) return 'border-fuchsia-300 bg-fuchsia-950 text-fuchsia-50';
            if ((this.draft || []).some((pair) => pair[side] === key)) return 'border-cyan-300 bg-cyan-950 text-cyan-50';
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

        startPairDrag(event, from) {
            if (!this.canEditPairs() || this.pairDrag || event.button !== 0 || !event.isPrimary) return;
            const option = this.question.options.left.find((candidate) => candidate.key === from);
            if (!option) return;

            this.pairSuppressClick = false;
            this.pairDrag = {
                from,
                text: option.text,
                pointerId: event.pointerId,
                source: event.currentTarget,
                startX: event.clientX,
                startY: event.clientY,
                x: event.clientX,
                y: event.clientY,
                active: false,
            };
            event.currentTarget.setPointerCapture(event.pointerId);
        },

        movePairDrag(event) {
            const drag = this.pairDrag;
            if (!drag || event.pointerId !== drag.pointerId) return;
            if (!this.canEditPairs()) {
                this.cancelPairDrag();
                return;
            }
            if (!drag.active && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 6) return;

            event.preventDefault();
            drag.active = true;
            drag.x = event.clientX;
            drag.y = event.clientY;
            this.pairPending = null;
            this.pairSuppressClick = true;

            // Captured events still target the source; hit-test the visible drop zone instead.
            const target = drag.source.ownerDocument.elementFromPoint(event.clientX, event.clientY)?.closest('[data-pair-target]');
            const option = target && !target.disabled && this.$root.contains(target)
                ? this.question.options.right.find((candidate) => String(candidate.key) === target.dataset.pairTarget)
                : null;
            this.pairDropTarget = option?.key ?? null;
        },

        endPairDrag(event) {
            if (!this.pairDrag || event.pointerId !== this.pairDrag.pointerId) return;
            this.movePairDrag(event);
            if (this.pairDrag?.active && this.pairDropTarget !== null) {
                this.connectPair(this.pairDrag.from, this.pairDropTarget);
            }
            this.cancelPairDrag();
        },

        cancelPairDrag(event) {
            const drag = this.pairDrag;
            if (event && event.pointerId !== drag?.pointerId) return;
            this.pairDrag = null;
            this.pairDropTarget = null;
            if (drag?.source.hasPointerCapture(drag.pointerId)) {
                drag.source.releasePointerCapture(drag.pointerId);
            }
        },

        resetPairInteraction() {
            this.cancelPairDrag();
            this.pairPending = null;
            this.pairSuppressClick = false;
            this.pairAnnouncement = '';
        },
    };
}
