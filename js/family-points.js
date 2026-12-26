(function () {
    'use strict';

    const selector = 'details[data-family-points]';
    const number = new Intl.NumberFormat(document.documentElement.lang || undefined);
    const progressRefreshInterval = 8000;
    let pending = false;
    let refreshAfterRequest = null;
    let progressTimer = 0;
    let lastRead = 0;
    const mainWordset = document.querySelector('[data-ll-wordset-page][data-ll-wordset-view="main"]');
    const animatedWidgets = mainWordset ? Array.from(document.querySelectorAll(selector + '[data-family-points-animate]')) : [];
    const scoreBadge = animatedWidgets[0];
    const storageKey = scoreBadge ? 'll-tools:family-points:' + scoreBadge.dataset.familyPointsAnimate + ':' + scoreBadge.dataset.viewer : '';
    const motion = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    let quizOpen = false;
    let quizProgressPending = false;
    let displayed = null;
    let target = null;
    let countFrame = 0;
    let lastChimedScore = null;

    function validScore(value) {
        if (value === null || value === undefined || value === '') return null;
        const score = Number(value);
        return Number.isSafeInteger(score) && score >= 0 ? score : null;
    }

    function showScore(score) {
        displayed = score;
        animatedWidgets.forEach(widget => {
            widget.querySelector('[data-family-points-total]').textContent = number.format(score);
        });
    }

    function settleScore(score) {
        if (countFrame) window.cancelAnimationFrame(countFrame);
        countFrame = 0;
        animatedWidgets.forEach(widget => widget.removeAttribute('data-family-points-counting'));
        if (score === null) return;
        showScore(score);
        try { window.sessionStorage.setItem(storageKey, String(score)); }
        catch (_) { /* The count still updates on this page. */ }
    }

    function activityCoversBadge() {
        return quizOpen || document.hidden || document.fullscreenElement || document.querySelector('.ll-busy-dialog[open]')
            || document.body.matches('.ll-tools-flashcard-open, .ll-wordset-game-run-modal-open');
    }

    function badgeIsVisible() {
        return animatedWidgets.some(widget => {
            const rect = widget.querySelector('summary').getBoundingClientRect();
            return rect.width > 0 && rect.height > 0 && rect.bottom > 0 && rect.top < window.innerHeight;
        });
    }

    function animateEarnedPoints() {
        if (countFrame || target === null || displayed === null || target <= displayed || activityCoversBadge()) return;
        const visible = badgeIsVisible();
        if (visible && lastChimedScore !== target) {
            window.LLToolsChildFeedback?.play('coin');
            lastChimedScore = target;
        }
        if (motion?.matches) { settleScore(target); return; }
        if (!visible) return;

        const from = displayed;
        const start = window.performance.now();
        animatedWidgets.forEach(widget => widget.setAttribute('data-family-points-counting', ''));
        function tick(now) {
            if (activityCoversBadge() || !badgeIsVisible()) {
                settleScore(null);
                return;
            }
            const progress = Math.min(1, Math.max(0, (now - start) / 720));
            if (progress >= 1 || motion?.matches) { settleScore(target); return; }
            const eased = 1 - (1 - progress) ** 3;
            const next = from + Math.round((target - from) * eased);
            if (next > displayed) showScore(next);
            countFrame = window.requestAnimationFrame(tick);
        }
        countFrame = window.requestAnimationFrame(tick);
    }

    function updateAnimatedScore(value) {
        target = validScore(value);
        if (target !== null) {
            const text = number.format(target);
            animatedWidgets.forEach(widget => {
                const counter = widget.querySelector('[data-family-points-reserve]');
                if (counter && text.length > counter.dataset.familyPointsReserve.length) {
                    counter.dataset.familyPointsReserve = text;
                }
            });
        }
        if (target === null || displayed === null || target <= displayed) {
            lastChimedScore = null;
            settleScore(target);
            return;
        }
        showScore(displayed);
        animateEarnedPoints();
    }

    function fitPanel(details) {
        if (!details.open) { return; }
        const panel = details.querySelector('[data-family-points-panel]');
        const width = document.documentElement.clientWidth;
        panel.style.transform = '';
        const box = panel.getBoundingClientRect();
        const left = width <= 480 ? (width - box.width) / 2 :
            Math.max(8, Math.min(box.left, width - 8 - box.width));
        panel.style.transform = 'translateX(' + (left - box.left) + 'px)';
    }

    function updateAvatar(badge, member) {
        badge.dataset.familyPointsBadge = String(member.id);
        const fallback = badge.querySelector('[data-family-points-avatar-fallback]');
        fallback.textContent = member.avatarUrl ? member.initial : (member.avatarSymbol || member.initial);
        let photo = fallback.parentElement.querySelector('img');
        if (!member.avatarUrl) {
            if (photo) { photo.remove(); }
            return;
        }
        if (!photo) {
            photo = document.createElement('img');
            photo.alt = '';
            photo.width = photo.height = 36;
            photo.loading = 'lazy';
            fallback.after(photo);
        }
        const crop = Array.isArray(member.avatarCrop) ? member.avatarCrop : [];
        ['left', 'top', 'size'].forEach(function (key, index) {
            photo.style.setProperty('--ll-family-photo-' + key, crop[index] ?? '');
        });
        if (photo.getAttribute('src') !== member.avatarUrl) {
            photo.hidden = false;
            photo.src = member.avatarUrl;
        }
    }

    function updateWidget(widget, members) {
        const viewer = members.find(member => String(member.id) === widget.dataset.viewer);
        widget.hidden = !viewer;
        if (!viewer) { widget.open = false; }
        if (!viewer || !animatedWidgets.includes(widget)) {
            widget.querySelector('[data-family-points-total]').textContent = viewer ? number.format(viewer.points) : '–';
        }
        const list = widget.querySelector('[data-family-points-list]');
        const template = widget.querySelector('[data-family-points-row-template]');
        const previous = new Map(Array.from(list.children, row => [row.dataset.familyPointsMember, row]));
        members.forEach(function (member, index) {
            const id = String(member.id);
            const row = previous.get(id) || template.content.firstElementChild.cloneNode(true);
            previous.delete(id);
            row.dataset.familyPointsMember = id;
            if (id === widget.dataset.viewer) { row.setAttribute('aria-current', 'true'); }
            else { row.removeAttribute('aria-current'); }
            row.querySelector('[data-family-points-rank]').textContent = number.format(member.rank);
            row.querySelector('[data-family-points-name]').textContent = member.name;
            row.querySelector('[data-family-points-score]').textContent = number.format(member.points);
            updateAvatar(row.querySelector('[data-family-points-badge]'), member);
            const position = list.children[index] || null;
            if (position !== row) { list.insertBefore(row, position); }
        });
        previous.forEach(row => row.remove());
        widget.querySelector('[data-family-points-status]').hidden = true;
        fitPanel(widget);
    }

    function updateStandings(members) {
        document.querySelectorAll(selector).forEach(widget => updateWidget(widget, members));
        if (scoreBadge) {
            const viewer = members.find(member => String(member.id) === scoreBadge.dataset.viewer);
            updateAnimatedScore(viewer?.points);
        }
        const leaders = new Set(members.filter(member => member.leader).map(member => String(member.id)));
        document.querySelectorAll('[data-family-points-badge]').forEach(function (badge) {
            const crown = badge.querySelector('[data-family-points-crown]');
            if (crown) { crown.hidden = !leaders.has(badge.dataset.familyPointsBadge); }
        });
    }

    async function refresh(immediate = false) {
        const widget = document.querySelector(selector);
        if (!widget) { return; }
        if (pending) { refreshAfterRequest = refreshAfterRequest || immediate; return; }
        pending = true;
        lastRead = Date.now();
        try {
            const body = new URLSearchParams({ action: 'll_tools_family_points', nonce: widget.dataset.nonce });
            widget.querySelectorAll('input[name="ll_locale"], input[name="ll_locale_nonce"]').forEach(field => {
                body.set(field.name, field.value);
            });
            const response = await fetch(widget.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                body
            });
            if (response.status === 401 || response.status === 403) { updateStandings([]); return; }
            const payload = await response.json();
            if (!response.ok || !payload.success || !Array.isArray(payload.data?.rows)) {
                throw new Error();
            }
            updateStandings(payload.data.rows);
        } catch (_) {
            document.querySelectorAll(selector).forEach(function (menu) {
                menu.querySelector('[data-family-points-status]').hidden = false;
            });
        } finally {
            pending = false;
            if (refreshAfterRequest !== null) {
                const nextImmediate = refreshAfterRequest;
                refreshAfterRequest = null;
                scheduleProgressRefresh(nextImmediate);
            }
        }
    }

    function scheduleProgressRefresh(immediate = false) {
        if (immediate) {
            clearTimeout(progressTimer);
            progressTimer = 0;
            refresh(true);
            return;
        }
        if (progressTimer) { return; }
        const delay = Math.max(250, lastRead + progressRefreshInterval - Date.now());
        progressTimer = window.setTimeout(function () {
            progressTimer = 0;
            refresh();
        }, delay);
    }

    function resumeAfterQuiz() {
        quizOpen = false;
        animateEarnedPoints();
        const tracker = window.LLFlashcards?.ProgressTracker;
        // The last answered round may still be saving when the quiz closes.
        quizProgressPending = !!tracker?.hasPendingWordsetSync?.(mainWordset.dataset.llWordsetId, {includeDeferred: true});
        if (quizProgressPending) {
            clearTimeout(progressTimer);
            progressTimer = 0;
        } else if (progressTimer) {
            scheduleProgressRefresh(true);
        }
    }

    function onProgressUpdated() {
        const immediate = quizProgressPending;
        quizProgressPending = false;
        scheduleProgressRefresh(immediate);
    }

    if (scoreBadge) {
        // Only the main wordset writes the baseline. The Games page may already show the new score.
        try { displayed = validScore(window.sessionStorage.getItem(storageKey)); }
        catch (_) { /* A blocked store disables the cross-page count-up. */ }
        updateAnimatedScore(scoreBadge.querySelector('[data-family-points-total]').dataset.familyPointsValue);

        if (window.IntersectionObserver) {
            const observer = new IntersectionObserver(animateEarnedPoints);
            animatedWidgets.forEach(widget => observer.observe(widget.querySelector('summary')));
        } else {
            window.addEventListener('scroll', animateEarnedPoints, {passive: true});
        }
        new MutationObserver(animateEarnedPoints).observe(document.body, {attributes: true, attributeFilter: ['class']});
        document.addEventListener('close', animateEarnedPoints, true);
        document.addEventListener('fullscreenchange', animateEarnedPoints);
        document.addEventListener('visibilitychange', animateEarnedPoints);
        window.addEventListener('pagehide', () => {
            if (countFrame) settleScore(displayed);
        });
        if (window.jQuery) {
            window.jQuery(document).on('lltools:flashcard-opened', () => { quizOpen = true; });
            window.jQuery(document).on('lltools:flashcard-closed', resumeAfterQuiz);
        } else {
            document.addEventListener('lltools:flashcard-opened', () => { quizOpen = true; });
            document.addEventListener('lltools:flashcard-closed', resumeAfterQuiz);
        }
    }

    document.addEventListener('toggle', function (event) {
        const menu = event.target;
        if (!menu.matches(selector) || !menu.open) { return; }
        fitPanel(menu);
        clearTimeout(progressTimer);
        progressTimer = 0;
        refresh();
    }, true);

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-family-points-retry]')) { refresh(); }
        document.querySelectorAll(selector + '[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) { menu.open = false; }
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') { return; }
        const menu = document.querySelector(selector + '[open]');
        if (menu) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    document.addEventListener('error', function (event) {
        if (event.target.matches?.('.ll-family-points__avatar img')) { event.target.hidden = true; }
    }, true);
    window.addEventListener('resize', function () {
        document.querySelectorAll(selector + '[open]').forEach(fitPanel);
    });
    if (window.jQuery) { window.jQuery(document).on('lltools:progress-updated', onProgressUpdated); }
    else { document.addEventListener('lltools:progress-updated', onProgressUpdated); }
})();
