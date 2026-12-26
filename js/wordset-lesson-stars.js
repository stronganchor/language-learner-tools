(function (root) {
    'use strict';

    const pending = new Map();
    const doc = root.document;
    let active = false;
    let refreshes = 0;
    let idle;
    let resolveIdle;
    let observer;

    function visible(rect) {
        return rect.width > 0 && rect.height > 0 && rect.top >= 0 && rect.bottom <= root.innerHeight;
    }

    function activityOpen() {
        return doc.hidden || doc.fullscreenElement || doc.querySelector('.ll-busy-dialog[open]')
            || doc.body.matches('.ll-tools-flashcard-open, .ll-wordset-game-run-modal-open');
    }

    function whenIdle() {
        if (!active && !pending.size && !refreshes) return null;
        idle ??= new Promise(resolve => { resolveIdle = resolve; });
        return idle;
    }

    function settleIfIdle() {
        if (active || pending.size || refreshes || !idle) return;
        resolveIdle();
        idle = null;
    }

    function beginUpdate() {
        refreshes++;
        // Leave page recovery available if a progress request stalls.
        let deadline = root.setTimeout(finish, 12000);
        function finish() {
            if (!deadline) return;
            root.clearTimeout(deadline);
            deadline = 0;
            refreshes--;
            settleIfIdle();
        }
        return finish;
    }

    function runPending() {
        if (active || !pending.size) return;
        if (activityOpen()) {
            if (observer) return;
            observer = new MutationObserver(runPending);
            observer.observe(doc.body, {attributes: true, attributeFilter: ['class']});
            const dialog = doc.querySelector('.ll-busy-dialog');
            if (dialog) observer.observe(dialog, {attributes: true, attributeFilter: ['open']});
            doc.addEventListener('fullscreenchange', runPending);
            doc.addEventListener('visibilitychange', runPending);
            return;
        }

        if (observer) {
            observer.disconnect();
            observer = null;
            doc.removeEventListener('fullscreenchange', runPending);
            doc.removeEventListener('visibilitychange', runPending);
        }
        const [meter, [previous, earned]] = pending.entries().next().value;
        pending.delete(meter);
        active = true;
        playAward(meter, previous, earned, function () {
            active = false;
            runPending();
            settleIfIdle();
        });
    }

    function celebrate(meter, previous, earned) {
        const queued = pending.get(meter) || [previous, earned];
        pending.set(meter, [Math.min(previous, queued[0]), Math.max(earned, queued[1])]);
        runPending();
    }

    function playAward(meter, previous, earned, done) {
        const reduced = root.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
        const inPage = meter.isConnected && meter.getClientRects().length;
        if (!inPage) { done(); return; }

        const stars = Array.from(meter.children).slice(previous, earned).filter(star => star.classList.contains('is-earned'));
        if (!stars.length) { done(); return; }
        const mastered = earned === meter.children.length;
        const burst = function () {
            const cueMs = root.LLToolsChildFeedback?.play(mastered ? 'lessonMastered' : 'lessonStar') ?? 0;
            if (reduced) { root.setTimeout(done, Math.max(570, cueMs)); return; }

            const star = stars[Math.floor(stars.length / 2)];
            const rect = (mastered ? meter : star).getBoundingClientRect();
            const animated = mastered ? Array.from(meter.children) : stars;
            animated.forEach((item, index) => {
                if (mastered) item.style.setProperty('--ll-lesson-star-delay', (index * 75) + 'ms');
                item.classList.add('is-star-celebrating');
            });
            root.setTimeout(() => animated.forEach(item => {
                item.classList.remove('is-star-celebrating');
                if (mastered) item.style.removeProperty('--ll-lesson-star-delay');
            }), mastered ? 1030 : 740);
            try {
                root.confetti?.({
                    shapes: ['star'], colors: ['#ffcf24', '#eba721', '#fff188', '#ffde54'],
                    particleCount: mastered ? 48 : 32, spread: 110, startVelocity: 28, scalar: 1.25, ticks: 76,
                    origin: {x: (rect.left + rect.width / 2) / root.innerWidth, y: (rect.top + rect.height / 2) / root.innerHeight},
                    zIndex: 1001, disableForReducedMotion: true
                });
            } catch (_) { /* Keep the star pulse if canvas is unavailable. */ }
            root.setTimeout(done, 1100);
        };

        if (visible(meter.getBoundingClientRect())) {
            burst();
            return;
        }
        meter.scrollIntoView({behavior: reduced ? 'instant' : 'smooth', block: 'center', inline: 'nearest'});
        if (reduced) {
            burst();
            return;
        }

        // Start the burst from the settled star position on browsers without scrollend.
        const started = root.performance.now();
        let top = NaN;
        let steadyFrames = 0;
        function afterScroll(now) {
            if (!meter.isConnected) { done(); return; }
            if (activityOpen()) {
                celebrate(meter, previous, earned);
                done();
                return;
            }
            const rect = meter.getBoundingClientRect();
            steadyFrames = Math.abs(top - rect.top) < .5 ? steadyFrames + 1 : 0;
            top = rect.top;
            if (visible(rect) && (steadyFrames >= 3 || now - started > 900)) burst();
            else if (now - started <= 900) root.requestAnimationFrame(afterScroll);
            else done();
        }
        root.requestAnimationFrame(afterScroll);
    }

    root.LLToolsLessonStars = { beginUpdate, celebrate, whenIdle };
})(window);
