(function (root) {
    'use strict';

    let audioContext;
    const pending = new Map();
    const doc = root.document;
    let active = false;
    let refreshes = 0;
    let idle;
    let resolveIdle;
    let observer;

    // The quiz save finishes asynchronously, so unlock sound during the learner's click.
    root.document.addEventListener('click', function (event) {
        if (!event.isTrusted) return;
        const AudioContext = root.AudioContext || root.webkitAudioContext;
        if (!AudioContext) return;
        try {
            audioContext ??= new AudioContext();
            if (audioContext.state === 'suspended' || audioContext.state === 'interrupted') {
                audioContext.resume().catch(function () {});
            }
        } catch (_) { /* The stars still animate without audio. */ }
    }, true);

    function playChime() {
        if (audioContext?.state !== 'running') return;
        const start = audioContext.currentTime;
        [659.25, 783.99, 1046.5].forEach(function (pitch, index) {
            const at = start + index * .105;
            const note = audioContext.createOscillator();
            const envelope = audioContext.createGain();
            note.type = 'sine';
            note.frequency.setValueAtTime(pitch, at);
            envelope.gain.setValueAtTime(.001, at);
            envelope.gain.exponentialRampToValueAtTime(.19, at + .025);
            envelope.gain.exponentialRampToValueAtTime(.001, at + .35);
            note.connect(envelope);
            envelope.connect(audioContext.destination);
            note.start(at);
            note.stop(at + .35);
        });
    }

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
        const burst = function () {
            try { playChime(); } catch (_) { /* Playback is optional. */ }
            if (reduced) { root.setTimeout(done, 570); return; }

            const star = stars[Math.floor(stars.length / 2)];
            const rect = star.getBoundingClientRect();
            stars.forEach(item => item.classList.add('is-star-celebrating'));
            root.setTimeout(() => stars.forEach(item => item.classList.remove('is-star-celebrating')), 740);
            try {
                root.confetti?.({
                    shapes: ['star'], colors: ['#ffcf24', '#eba721', '#fff188', '#ffde54'],
                    particleCount: 32, spread: 110, startVelocity: 28, scalar: 1.25, ticks: 76,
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
