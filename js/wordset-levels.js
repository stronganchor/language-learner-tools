/* global jQuery */
(function ($) {
    'use strict';

    const batch = 12;
    const goalSyncWaitMs = 20000;
    const summaryRetryDelays = [1250, 2500, 4000];
    const summaryRetryWindowMs = 12000;
    const goalCollapseAt = 240;
    const goalCompactAt = 570;
    const goalSlideAt = 1130;
    const goalMotionDuration = 1690;
    const paths = {
        repeat: 'M19 10a7 7 0 1 0-1 7M19 4v6h-6',
        back: 'm12 5-7 7 7 7M5 12h15',
        forward: 'M4 12h15m-6-6 6 6-6 6',
        lessons: 'M3.5 3.5h7v7h-7zM13.5 3.5h7v7h-7zM3.5 13.5h7v7h-7zM13.5 13.5h7v7h-7z',
        chevron: 'm3 8 9 9 9-9',
        target: 'M21 12a9 9 0 1 1-9-9 9 9 0 0 1 9 9ZM17 12a5 5 0 1 1-5-5 5 5 0 0 1 5 5ZM13 12a1 1 0 1 1-1-1 1 1 0 0 1 1 1Z',
        'target-arrow': 'M13.2 4.65a9.25 9.25 0 1 0 6.15 6.15M11.9 8.6a5.1 5.1 0 1 0 3.5 3.5M10.5 13.5l6-6M16.5 4.5l3-3v3h3l-3 3h-3z',
        check: 'm4 12 5 5L20 6',
        edit: 'M12 20h9M16 4a2.1 2.1 0 0 1 3 3L9 17l-4 1 1-4L16 4zM14.5 5.5l3 3',
        close: 'm6 6 12 12M18 6 6 18',
        play: 'm9 5 11 7-11 7z'
    };

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function icon(name) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class','ll-level-glyph ll-level-glyph--' + name);
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        const path = document.createElementNS(svg.namespaceURI, 'path');
        path.setAttribute('d', paths[name]);
        svg.append(path);
        return svg;
    }

    function button(label, className, glyph, action) {
        const control = element('button', 'll-level-button ' + className);
        control.type = 'button';
        control.title = label;
        control.setAttribute('aria-label', label);
        if (glyph) control.append(icon(glyph));
        control.addEventListener('click', action);
        return control;
    }

    function create(options) {
        const root = options.root;
        const section = root.querySelector('[data-ll-wordset-levels]');
        const config = options.config;
        const transcriptionOnly = options.signedIn && config?.transcriptionOnly === true && !!config.transcriptionReviewNonce;
        if (!section || !Array.isArray(config?.levels) || (!config.levels.length && !transcriptionOnly)) return null;

        const recommendedLearnMinimum = config.recommendedLearnMinimum || 5;
        const t = config.i18n;
        const gameLoading = root.querySelector('[data-ll-level-game-loading]');
        let gameNavigationFrame = 0;
        const input = root.querySelector('[data-ll-wordset-page-search]');
        const groups = new Map();
        const categoryLevels = new Map();
        const contentLevels = new Map();
        const historyKey = 'llWordsetCurriculum';
        const wordset = options.wordsetId;
        const selection = options.selection;
        const selectedLevels = new Set();
        const badgeLayout = options.signedIn && config.badgeLayout;
        let badgeSlots = badgeLayout?.slots || '';
        let rowSlots = badgeLayout?.rows || '';
        let initialDailyLayout = badgeLayout && config.dailyGoalDay && config.dailyGoalLayout?.day === config.dailyGoalDay
            ? config.dailyGoalLayout : null;
        const completionHistory = options.signedIn && config.completionHistory
            ? Object.assign({},config.completionHistory) : null;
        let initialCompletedLevels = options.signedIn ? Object.assign({},config.completedLevels) : {};
        const pendingCelebrations = new Set();
        let completionRequest = null;
        const completionObserver = options.signedIn && typeof window.IntersectionObserver === 'function'
            ? new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting)) {
                    syncCompletions();
                    syncDailyCompletion();
                }
            },{threshold:[0,.1]}) : null;
        const panels = new Set();
        const cardRenderKeys = new WeakMap();
        let renderAfterMotion = false;
        const openFilters = new Map();
        const middleChildProfile = config.middleChildProfile === true;
        const allowStars = config.allowStars !== false;
        const allowDueReview = config.allowDueReview !== false;
        const allowAdvancedQuizzes = config.allowAdvancedQuizzes !== false;
        const levelFilters = [
            {mode:'due',status:'older',name:t.dueLabel,help:t.dueHelp},
            {mode:'hard',status:'hard',name:t.hard,help:t.hardHelp},
            {mode:'starred',status:'starred',name:t.starred,help:t.starredHelp}
        ].filter(filter => (filter.mode !== 'due' || allowDueReview) && (filter.mode !== 'starred' || allowStars));
        const dailyActivities = new Map([
            ['orthography',['orthography',t.orthography,null,'edit']],
            ['due',['older',t.reviewAll]],['learn',['new',t.learn,'learning']],['working',['studied',t.working]],
            ['hard',['hard',t.hard]],['starred',['starred',t.starred]],['gender',['gender',options.modeLabel('gender'),'gender']],
            ['least_recent',['practice',t.leastRecent,'practice']],
            ['self_check',['self_check',options.modeLabel('self-check'),'self-check']]
        ]);
        const practiceFocus = new Map([
            ['mastered',['mastered',t.focusLearned]], ['working',['studied',t.focusWorking]],
            ['hard',['hard',t.focusHard]], ['starred',['starred',t.focusStarred]],
            ['unseen',['new',t.focusNew]], ['mixed',['studied',t.focusMixed]]
        ]);
        if (!allowDueReview) { dailyActivities.delete('due'); }
        if (!allowStars) {
            dailyActivities.delete('starred');
            practiceFocus.delete('starred');
        }
        if (!allowAdvancedQuizzes) {
            dailyActivities.delete('gender');
            dailyActivities.delete('self_check');
        }
        const saves = new Map();
        let state = readState(history.state);
        let focusSearchAfterBack = false;
        let summary = null;
        let lastCompleteSummary = null;
        let savedLevelPreview = {};
        let requestedSavedLevelPreview = false;
        let fetchError = false;
        let summaryStale = false;
        let summaryRetries = 0;
        let summaryRetryUntil = 0;
        let summaryRetryAt = 0;
        let credentialsExpired = false;
        let canRenewSummary = false;
        let request = null;
        let dirty = false;
        let dailyGoalPending = false;
        let dailyTrack = null;
        const dailyResize = typeof window.ResizeObserver === 'function' ? new ResizeObserver(updateDailyEdges) : null;
        let dailyScrollLeft = 0;
        let dailyScrollDay = '';
        let launchedDailyGoal = null;
        let celebratedDay = '';
        let dailyReflow = null;
        let waitForStudySync = false;
        let goalSyncDeadline = 0;
        let retriedGoalSync = false;
        let notice = '';
        let noticeTimer = 0;
        let refreshTimer = 0;
        let retryUntil = 0;
        let mostReadyLessons = -1;
        let refreshOnReturn = false;
        let lastSummaryRequestAt = 0;
        let dayResetTimer = 0;
        let dayResetAt = initialDailyLayout?.resetIn > 0 ? Date.now() + initialDailyLayout.resetIn * 1000 : 0;
        const staleAfter = 60 * 1000;
        const transcriptionReview = config.transcriptionReviewNonce ? window.LLToolsDailyTranscriptionReview?.create({
            container: root, ajaxUrl: options.ajaxUrl, wordsetId: wordset, nonce: config.transcriptionReviewNonce, labels: t, icon,
            primeAudio: config.transcriptionReviewPrimeAudio,
            onClose(changed) {
                if (launchedDailyGoal?.reason === 'orthography') launchedDailyGoal.returned = true;
                if (credentialsExpired) reloadExpiredPage();
                else if (changed || refreshOnReturn) refreshSoon();
            },
            onLateSave: refreshSoon
        }) : null;
        if (!transcriptionReview) dailyActivities.delete('orthography');
        // Search removes this private, cache-bypassing marker from the address bar after initialization.
        let pageRecovery = new URL(location.href).searchParams.get(options.recoveryParam) === '1' ? 'exhausted' : 'available';
        const thumbnailAttempts = new Set();
        const thumbnailUrls = new Map();
        const brokenThumbnails = new Set();
        const thumbnailQueue = new Set();
        let thumbnailRequest = null;
        let thumbnailTimer = 0;
        const observer = typeof window.IntersectionObserver === 'function'
            ? new IntersectionObserver(entries => {
                entries.forEach(entry => {
                    if (!entry.isIntersecting) return;
                    observer.unobserve(entry.target);
                    queueButtonThumbnails(entry.target);
                });
            }, {rootMargin:'120px'}) : null;
        let unobservedThumbnails = [];
        function loadNearbyThumbnails() {
            unobservedThumbnails = unobservedThumbnails.filter(control => {
                const rect = control.getBoundingClientRect();
                if (rect.bottom < -120 || rect.top > window.innerHeight + 120) return true;
                queueButtonThumbnails(control);
                return false;
            });
        }
        if (!observer) {
            window.addEventListener('scroll',loadNearbyThumbnails,{passive:true});
            window.addEventListener('resize',loadNearbyThumbnails);
        }

        function register(row) {
            const group = Object.assign({}, row, {
                categoryIds: new Set((row.categoryIds || []).map(Number)),
                contentIds: new Set((row.contentIds || []).map(Number))
            });
            groups.set(Number(row.level), group);
            group.categoryIds.forEach(id => categoryLevels.set(id, Number(row.level)));
            group.contentIds.forEach(id => contentLevels.set(id, Number(row.level)));
        }
        config.levels.filter(row => Number(row.level) > 0).forEach(register);
        if (state.view === 'level' && !groups.has(state.level)) state = home();

        function home() { return {wordset, view: 'home', level: null, query: '', limit: batch, parent: false}; }
        function readState(raw) {
            if (config.lessonsOnly || transcriptionOnly) return home();
            const saved = raw && raw[historyKey];
            if (!saved || saved.wordset !== wordset || !['home','level','search'].includes(saved.view)) return home();
            if (saved.view === 'level' && (!saved.level || (groups.size && !groups.has(saved.level)))) return home();
            if (saved.view === 'search' && (!input || !String(saved.query || '').trim())) return home();
            return Object.assign(home(), saved);
        }
        function writeState(method, url = location.href) {
            const next = Object.assign({}, history.state, {[historyKey]: state});
            try { history[method](next, '', url); } catch (_) { /* History can be disabled. */ }
        }
        function label(level) { return t.level.replace(/%d/g, level); }
        function go(view, level, query = '') {
            if (state.view === view && state.level === level) return;
            state.scroll = window.scrollY;
            writeState('replaceState');
            state = Object.assign(home(), {view, level, query, parent: true});
            writeState('pushState');
            apply(true);
            if (view === 'level') window.scrollTo({top:0,behavior:'instant'});
        }
        function back(keepSearchFocus = false) {
            if (state.parent && history.state && history.state[historyKey]) {
                focusSearchAfterBack = keepSearchFocus;
                history.back();
                return;
            }
            state = home();
            writeState('replaceState');
            apply(!keepSearchFocus);
            if (keepSearchFocus) input?.focus({preventScroll:true});
        }
        function apply(focusHeading) {
            paginationReady = false;
            paginationNearby = false;
            manualPage = null;
            autoPageAt = null;
            if (pageObserver) pageObserver.unobserve(more);
            const previousView = root.dataset.llLevelView;
            root.dataset.llLevelView = config.lessonsOnly ? 'lessons' : state.view;
            if (previousView !== state.view && (previousView === 'home' || state.view === 'home')) selection?.clear();
            if (input) input.value = state.view === 'search' ? state.query : '';
            render();
            options.change(state.view === 'search' ? state.query : '');
            if (focusHeading && state.view !== 'search') {
                const heading = section.querySelector('[data-ll-level-focus]');
                if (heading) heading.focus({preventScroll:true});
            }
        }
        function announce(message) {
            notice = message;
            const status = section.querySelector('[data-ll-level-notice]');
            if (status) status.textContent = message;
            window.clearTimeout(noticeTimer);
            if (message) noticeTimer = window.setTimeout(() => announce(''), 8000);
        }
        function reloadExpiredPage() {
            if (!credentialsExpired || !['available','renewal-attempted'].includes(pageRecovery) || document.hidden || transcriptionReview?.isOpen()
                || document.body.classList.contains('ll-tools-flashcard-open')) return;
            if (document.documentElement.hasAttribute('data-ll-family-switching')) {
                document.addEventListener('lltools:family-switch-failed',reloadExpiredPage,{once:true});
                return;
            }
            const lessonStars = window.LLToolsLessonStars?.whenIdle();
            if (lessonStars) { lessonStars.then(reloadExpiredPage); return; }
            if (pageRecovery === 'available' && canRenewSummary && config.recoveryScope && options.fetchRecoveryCredentials) {
                pageRecovery = 'renewing';
                renewLevelCredentials();
                return;
            }
            pageRecovery = 'navigating';
            // If the browser cancels the navigation, allow another attempt from this document.
            window.setTimeout(() => {
                pageRecovery = 'exhausted';
                render();
            }, 30000);
            render();
            const url = new URL(location.href);
            url.searchParams.set(options.recoveryParam, '1');
            // Reload the current entry so its selected level, search and Back behavior survive.
            try { history.replaceState(history.state, '', url.href); }
            catch (_) { location.replace(url.href); return; }
            location.reload();
        }
        async function renewLevelCredentials() {
            const credentials = await options.fetchRecoveryCredentials().catch(() => null);
            pageRecovery = 'renewal-attempted';
            if (credentials?.recoveryScope !== config.recoveryScope
                || document.documentElement.hasAttribute('data-ll-family-switching')) {
                reloadExpiredPage();
                return;
            }
            config.nonce = credentials.nonce;
            config.token = credentials.token;
            credentialsExpired = false;
            syncLevelGames();
            fetchError = false;
            if (summary?.preparing) {
                savedLevelPreview = {...savedLevelPreview,...summary.levels};
                summary = null;
            }
            retryUntil = 0;
            mostReadyLessons = -1;
            resetSummaryRetries();
            refresh();
        }
        function retryProgress() {
            if (pageRecovery === 'navigating' || pageRecovery === 'renewing') return;
            if (!credentialsExpired) {
                if (request) return;
                resetSummaryRetries();
                requestedSavedLevelPreview = false;
                if (fetchError) {
                    fetchError = false;
                    if (!config.lessonsOnly) markDailyGoalPending();
                    render();
                }
                refresh();
                return;
            }
            pageRecovery = 'available';
            reloadExpiredPage();
        }
        function progressUnavailable() {
            return fetchError && (!credentialsExpired || pageRecovery === 'exhausted');
        }
        function ajax(operation, data, timeout = 20000) {
            function requireReload(preserveProgress, renewSummary = false) {
                if (operation === 'completion_seen') return;
                summaryStale = false;
                if (!preserveProgress) {
                    summary = null;
                    lastCompleteSummary = null;
                    savedLevelPreview = {};
                    initialCompletedLevels = {};
                    initialDailyLayout = null;
                    rememberDailyLayout(null,0);
                }
                if (credentialsExpired) { render(); return; }
                credentialsExpired = true;
                syncLevelGames();
                canRenewSummary = renewSummary;
                fetchError = true;
                window.clearTimeout(refreshTimer);
                window.clearTimeout(dayResetTimer);
                // A failed launch releases its loading overlay after the AJAX callbacks finish.
                window.setTimeout(reloadExpiredPage,0);
                render();
            }
            return $.ajax({url: options.ajaxUrl, method: 'POST', dataType: 'json', timeout,
                data: transcriptionOnly ? {action:'ll_tools_daily_transcription_review', operation, wordset_id:wordset,
                    nonce:config.transcriptionReviewNonce} : Object.assign({action:'ll_tools_wordset_levels', operation, wordset_id:wordset,
                    nonce:config.nonce, token:config.token},data)}).done(response => {
                if (response === -1 || response === '-1') requireReload();
                else if (!credentialsExpired && pageRecovery !== 'renewal-attempted' && operation !== 'completion_seen'
                    && response?.success && !response.data?.preparing) pageRecovery = 'available';
            }).fail(xhr => {
                const detail = xhr.responseJSON?.data;
                const code = detail?.code;
                if (xhr.status === 410 || String(xhr.responseText || '').trim() === '-1'
                    || (xhr.status === 403 && ['ll_level_scope_changed','ll_level_access'].includes(code))) {
                    const preserveProgress = code === 'll_level_scope_expired'
                        || (code === 'll_level_scope_changed' && detail.preserve_progress === true);
                    requireReload(preserveProgress, operation === 'summary' && preserveProgress);
                }
            });
        }
        function scheduleRefresh(delay) {
            window.clearTimeout(refreshTimer);
            refreshTimer = 0;
            if (document.hidden) { refreshOnReturn = true; return; }
            refreshTimer = window.setTimeout(refresh,delay);
        }
        function showDailyGoalLoading(control) {
            if (summaryStale) {
                control.setAttribute('aria-disabled','true');
                return;
            }
            if (control.classList.contains('is-complete')) return;
            control.classList.add('is-pending','ll-level-sheen');
            control.setAttribute('aria-busy','true');
            control.setAttribute('aria-disabled','true');
            control.setAttribute('aria-label',t.loading);
            control.removeAttribute('title');
        }
        function markDailyGoalPending() {
            dailyGoalPending = true;
            if (dailyDayExpired() && section.querySelector('[data-ll-daily-goal]')) render();
            section.querySelectorAll('.ll-level-review-all').forEach(showDailyGoalLoading);
            const board = section.querySelector('[data-ll-daily-goals]');
            if (board?.querySelector('.ll-level-sheen')) board.setAttribute('aria-busy','true');
        }
        function dailyDayExpired() { return dayResetAt > 0 && Date.now() >= dayResetAt; }
        // Store only completed receipts and the number of unfinished slots for the next page's first paint.
        function rememberDailyLayout(review, resetIn) {
            if (!badgeLayout?.cookie) return;
            const receipts = [];
            let pending = 0;
            if (resetIn > 0 && review?.day && Array.isArray(review.goals)) {
                for (const goal of review.goals) {
                    const target = Number(goal.target);
                    const done = Number(goal.done);
                    if (!dailyActivities.has(goal.reason) || !(target > 0)) continue;
                    if (done >= target) {
                        const token = goal.reason === 'least_recent' && goal.focus === 'mastered' ? 'mastered' : goal.reason;
                        receipts.push([token,done,target].join(':'));
                    } else pending++;
                }
            }
            const key = badgeLayout.cookie + '_daily=';
            const value = receipts.length ? encodeURIComponent([review.day,pending,receipts.join(',')].join('|')) : '';
            try {
                const previous = document.cookie.split(/;\s*/).find(pair => pair.startsWith(key))?.slice(key.length) || '';
                if (previous !== value) {
                    document.cookie = key + value + '; Path=/; Max-Age=' + (value ? Math.floor(resetIn) : 0)
                        + '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
                }
            } catch (_) { /* The board works without a first-paint hint when cookies are blocked. */ }
        }
        function studySyncPending() {
            return !transcriptionOnly && window.LLFlashcards?.ProgressTracker?.hasPendingWordsetSync?.(wordset, {
                includeDeferred: !config.lessonsOnly
            });
        }
        function canRetryGoalSync() {
            const tracker = window.LLFlashcards?.ProgressTracker;
            const sync = tracker?.getSyncState?.();
            return !retriedGoalSync && sync?.can_sync && !sync.backing_off
                && !tracker?.hasPendingWordsetSync?.(wordset);
        }
        function loadSavedLevelPreview() {
            if (requestedSavedLevelPreview || summary || lastCompleteSummary || navigator.onLine === false) return;
            requestedSavedLevelPreview = true;
            // The initial level counts can use saved progress while the daily board waits for answers to sync.
            ajax('summary',{levels_only:1,progressive:1},8000).done(response => {
                const data = response?.success && response.data;
                if (credentialsExpired || summary || lastCompleteSummary || !data?.levels_only || !data.levels) return;
                savedLevelPreview = data.levels;
                render();
            });
        }
        function deferRefreshForStudySync() {
            waitForStudySync = !!studySyncPending();
            if (!waitForStudySync) {
                goalSyncDeadline = 0;
                retriedGoalSync = false;
                return false;
            }
            if (config.lessonsOnly) return true;
            loadSavedLevelPreview();

            // A failed batch may remain in the journal during backoff or with
            // no scheduled send. Keep the previous goal disabled until saved.
            if (!goalSyncDeadline) goalSyncDeadline = Date.now() + goalSyncWaitMs;
            const remaining = goalSyncDeadline - Date.now();
            if (remaining <= 0 || navigator.onLine === false) {
                goalSyncDeadline = 0;
                retriedGoalSync = false;
                waitForStudySync = false;
                dailyGoalPending = false;
                summaryStale = true;
                fetchError = true;
                render();
                return true;
            }
            scheduleRefresh(remaining);
            if (canRetryGoalSync()) {
                retriedGoalSync = true;
                window.LLFlashcards.ProgressTracker.flush();
            }
            return true;
        }
        function resetSummaryRetries() {
            summaryRetries = 0;
            summaryRetryUntil = 0;
            summaryRetryAt = 0;
        }
        function isWordPressMaintenance(xhr, retryAfter) {
            if (xhr.status !== 503 || retryAfter !== '600' || xhr.responseJSON) return false;
            const body = (xhr.responseText || '').trim();
            const coreNotice = 'Briefly unavailable for scheduled maintenance. Check back in a minute.';
            return body === coreNotice || (body.includes(coreNotice) && body.includes('wp-die-message'))
                || (body.includes('<title>Scheduled Maintenance</title>')
                    && body.includes('The website is undergoing scheduled maintenance.')
                    && body.includes('Powered by WP Toolkit'));
        }
        function retryFailedSummary(xhr, detail, status) {
            const transient = xhr.status === 0 || [408,429,500,502,503,504].includes(xhr.status);
            summaryStale = transient && status !== 'abort' && detail?.code !== 'user_data_privacy_erasure_in_progress';
            if (!summaryStale || navigator.onLine === false) return false;

            const now = Date.now();
            const retryAfter = (xhr.getResponseHeader('Retry-After') || '').trim();
            const maintenance = isWordPressMaintenance(xhr, retryAfter);
            const fastAvailability = [429,500,502,503,504].includes(xhr.status) && now - lastSummaryRequestAt <= 4000
                && (!detail?.code || detail.code === 'rate_limited' || detail.retryable === true);
            // A slow transport or an application-level data error gets only the short retry.
            if (summaryRetries && (!fastAvailability || !summaryRetryUntil)) return false;
            if (fastAvailability && !summaryRetryUntil) summaryRetryUntil = now + summaryRetryWindowMs;
            const delay = summaryRetryDelays[summaryRetries];
            if (delay === undefined) return false;
            const seconds = Number(retryAfter);
            // The stock maintenance pages always advertise ten minutes, even for a brief plugin update.
            const headerMs = maintenance ? 0 : (Number.isFinite(seconds) ? seconds * 1000 : (Date.parse(retryAfter) - now) || 0);
            const wait = Math.max(delay,headerMs,(Number(detail?.retry_after) || 0) * 1000);
            if (wait >= (summaryRetryUntil ? summaryRetryUntil - now : 10000)) return false;
            summaryRetries++;
            summaryRetryAt = now + wait;
            scheduleRefresh(wait);
            return true;
        }
        function refresh() {
            if (!options.signedIn || credentialsExpired) return;
            if (document.hidden || transcriptionReview?.isOpen()) { refreshOnReturn = true; return; }
            if (!config.lessonsOnly) markDailyGoalPending();
            if (request) { dirty = true; return; }
            const untilRetry = summaryRetryAt - Date.now();
            if (untilRetry > 0) {
                scheduleRefresh(untilRetry);
                return;
            }
            window.clearTimeout(refreshTimer);
            refreshTimer = 0;
            refreshOnReturn = false;
            // A summary read can return the old goal before quiz answers finish saving.
            if (deferRefreshForStudySync()) return;
            lastSummaryRequestAt = Date.now();
            dirty = false;
            const previousPartial = summary?.preparing ? summary : null;
            const previousRows = previousPartial?.levels || {};
            const query = {progressive:1,ready_levels:Object.keys(previousRows).join(',')};
            if (previousPartial?.resume_after) query.resume_after = previousPartial.resume_after;
            const retryTimeout = summaryRetryUntil ? Math.max(1000, Math.min(8000, summaryRetryUntil - lastSummaryRequestAt)) : 8000;
            request = ajax('summary',query,summaryRetries ? retryTimeout : undefined);
            request.done(response => {
                if (credentialsExpired || (!config.lessonsOnly && (dirty || studySyncPending()))) return;
                const data = response && response.success && response.data;
                fetchError = !data || (transcriptionOnly ? !Array.isArray(data.review?.goals) : !data.levels);
                summaryStale = false;
                if (!fetchError) {
                    resetSummaryRetries();
                    if (data.preparing) {
                        const levels = {};
                        (data.ready_levels || []).forEach(level => {
                            const row = data.levels[level] || previousRows[level];
                            if (row) {
                                levels[level] = row;
                                delete initialCompletedLevels[level];
                            }
                        });
                        summary = {levels,preparing:true,resume_after:data.resume_after};
                        const ready = Number(data.ready_lessons) || 0;
                        const advanced = ready > mostReadyLessons;
                        if (advanced || !retryUntil) retryUntil = Date.now() + 180000;
                        mostReadyLessons = Math.max(mostReadyLessons,ready);
                        if (Date.now() < retryUntil) scheduleRefresh(advanced ? 100 : 2000);
                        else { summaryStale = true; fetchError = true; retryUntil = 0; }
                        return;
                    }
                    retryUntil = 0;
                    mostReadyLessons = -1;
                    pageRecovery = 'available';
                    summary = data;
                    lastCompleteSummary = data;
                    savedLevelPreview = {};
                    initialCompletedLevels = {};
                    if (!config.lessonsOnly) {
                        initialDailyLayout = null;
                        rememberDailyLayout(data.review,Number(data.next_reset_in));
                        window.clearTimeout(dayResetTimer);
                        const resetIn = Number(data.next_reset_in) * 1000;
                        dayResetAt = resetIn > 0 ? Date.now() + resetIn : 0;
                        if (dayResetAt) dayResetTimer = window.setTimeout(refresh,resetIn);
                    }
                }
            }).fail((xhr,status) => {
                if (credentialsExpired) return;
                const detail = xhr.responseJSON?.data;
                if (detail?.code === 'll_level_progress_preparing' && xhr.status === 503) {
                    resetSummaryRetries();
                    if (!retryUntil) retryUntil = Date.now() + 180000;
                    const wait = Math.max(1, Math.min(15,Number(detail.retry_after) || 3)) * 1000;
                    if (Date.now() + wait <= retryUntil) {
                        fetchError = false;
                        scheduleRefresh(wait);
                    } else {
                        retryUntil = 0;
                        summaryStale = true;
                        fetchError = true;
                    }
                    return;
                }
                retryUntil = 0;
                fetchError = !retryFailedSummary(xhr,detail,status);
            }).always(() => {
                request = null;
                if (dirty || (!config.lessonsOnly && studySyncPending())) { refresh(); return; }
                dailyGoalPending = !fetchError && (retryUntil > 0 || summaryStale);
                render();
            });
        }
        function refreshSoon() {
            if (!options.signedIn || credentialsExpired) return;
            if (!config.lessonsOnly) markDailyGoalPending();
            if (request) { dirty = true; return; }
            scheduleRefresh(250);
        }
        function saveDays(level, value) {
            const id = Number(level);
            let pending = saves.get(id);
            if (!pending) {
                pending = {active:false, value, status:''};
                saves.set(id, pending);
            }
            pending.value = value;
            if (pending.active) return;
            function submit() {
                const sent = pending.value;
                pending.active = true;
                intervalStatus(t.saving);
                let ok = false;
                ajax('interval', {level:id,days:sent}).done(response => {
                    ok = !!(response && response.success && Number(response.data && response.data.days) === sent);
                }).always(() => {
                    pending.active = false;
                    if (sent !== pending.value) { submit(); return; }
                    intervalStatus(ok ? t.saved : t.saveError);
                    if (ok) refreshSoon();
                    else render();
                });
            }
            function intervalStatus(message) {
                pending.status = message;
                const el = section.querySelector('[data-ll-level-save="' + id + '"]');
                if (el) el.textContent = message;
            }
            submit();
        }
        function distinctThumbnails(urls) {
            const seen = new Set();
            return urls.filter(url => {
                if (typeof url !== 'string' || !url) return false;
                // WordPress can serve the same upload in different thumbnail sizes.
                const key = url.replace(/-\d+x\d+(?=\.(?:jpe?g|png|webp|avif|gif)(?:[?#]|$))/i,'');
                if (seen.has(key)) return false;
                seen.add(key);
                return true;
            });
        }
        function categoryThumbnails(id) {
            const previews = options.category(id)?.preview || [];
            const images = previews.filter(item => item.type === 'image').map(item => item.url);
            return distinctThumbnails(images.concat(thumbnailUrls.get(id) || [], options.thumbnails(id))).slice(0,2);
        }
        function updateButtonThumbnails(control) {
            const ids = control.dataset.llThumbCategories.split(' ').map(Number);
            const sources = ids.map(categoryThumbnails);
            // A mixed review can show one photo from each lesson before a second from either.
            const mayLoadMore = !!options.loadThumbnails && ids.some((id,index) => {
                const cat = options.category(id);
                return !thumbnailUrls.has(id) && sources[index].length < 2 && (cat.preview_deferred || cat.has_images);
            });
            renderButtonThumbnails(control,sources.map(images => images[0]).concat(...sources),mayLoadMore);
        }
        function renderButtonThumbnails(control,sources,mayLoadMore = false) {
            const urls = distinctThumbnails(sources).slice(0,2);
            let strip = control.querySelector('.ll-level-thumbs');
            const slotCount = mayLoadMore ? 2 : urls.length;
            if (!slotCount && !strip) return;
            if (!strip) {
                strip = element('span','ll-level-thumbs');
                strip.setAttribute('aria-hidden','true');
                control.querySelector('.ll-level-activity-mode').after(strip);
            }
            // Keep the original footprint when a lookup returns fewer photos than expected.
            for (let index = 0; index < Math.max(slotCount,strip.children.length); index++) {
                let slot = strip.children[index];
                if (!slot) {
                    slot = element('span','ll-level-thumb-slot');
                    strip.append(slot);
                }
                const url = urls[index];
                if (!url || brokenThumbnails.has(url)) {
                    slot.replaceChildren();
                    slot.classList.toggle('ll-level-sheen',!url && mayLoadMore);
                    continue;
                }
                if (slot.firstChild?.getAttribute('src') === url) continue;
                const image = element('img','ll-level-thumb');
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
                slot.classList.add('ll-level-sheen');
                slot.replaceChildren(image);
                image.onload = async () => {
                    if (image.decode) {
                        try { await image.decode(); } catch (_) { /* The loaded image can still be painted. */ }
                    }
                    if (image.parentElement === slot) slot.classList.remove('ll-level-sheen');
                };
                image.onerror = () => {
                    brokenThumbnails.add(url);
                    if (image.parentElement !== slot) return;
                    slot.classList.remove('ll-level-sheen');
                    image.remove();
                };
                image.src = url;
            }
        }
        function queueButtonThumbnails(control) {
            const ids = control.dataset.llThumbCategories.split(' ').map(Number);
            const needPair = control.querySelectorAll('.ll-level-thumb').length < 2;
            ids.forEach(id => {
                const cat = options.category(id);
                const count = categoryThumbnails(id).length;
                if (cat && (cat.preview_deferred || cat.has_images) && (!count || (needPair && count < 2))) queueThumbnail(id);
            });
        }
        function queueThumbnail(id) {
            if (!id || thumbnailAttempts.has(id) || !options.loadThumbnails) return;
            thumbnailQueue.add(id);
            if (!thumbnailTimer && !thumbnailRequest) thumbnailTimer = window.setTimeout(loadThumbnails,30);
        }
        function loadThumbnails() {
            thumbnailTimer = 0;
            if (state.view !== 'home') { thumbnailQueue.clear(); return; }
            const batchIds = Array.from(thumbnailQueue).slice(0,8);
            if (!batchIds.length) return;
            batchIds.forEach(id => {thumbnailQueue.delete(id); thumbnailAttempts.add(id);});
            const result = options.loadThumbnails(batchIds);
            function finish(urls) {
                const controls = new Set();
                batchIds.forEach(id => {
                    thumbnailUrls.set(id,urls && urls[id] || []);
                    section.querySelectorAll('[data-ll-thumb-categories~="' + id + '"]').forEach(control => controls.add(control));
                });
                controls.forEach(updateButtonThumbnails);
                thumbnailRequest = null;
                if (thumbnailQueue.size) thumbnailTimer = window.setTimeout(loadThumbnails,30);
            }
            if (!result) { finish(); return; }
            thumbnailRequest = result;
            result.done(finish).fail(() => finish());
        }
        function dailyReview(review, day) {
            const reason = review?.reason === 'least_recent' && review.focus === 'mastered'
                ? ['mastered',t.practiceLearned,'practice'] : dailyActivities.get(review?.reason);
            const goal = typeof day === 'string';
            const target = Math.trunc(Number(review?.target));
            const done = Math.max(0,Math.trunc(Number(review?.done) || 0));
            if (!reason || !(goal ? target > 0 : Number(review.count) > 0)) return null;
            const [status,heading,quizMode,activityGlyph] = reason;
            const complete = goal && done >= target;
            const canReopen = complete && review.reason === 'orthography' && review.undo_available === true;
            const locale = document.documentElement.lang || undefined;
            const x = done.toLocaleString(locale);
            const y = target.toLocaleString(locale);
            const label = goal ? [heading,t.goalProgress.replace('%1$d',x).replace('%2$d',y),complete && t.goalComplete,canReopen && t.orthographyUndo].filter(Boolean).join(' · ')
                : [heading,t.dailyRemaining,review.count].join(' · ');
            const control = button(label,'ll-level-review-all ll-level-metric-' + status,null,() => {
                if ((complete && !canReopen) || dailyGoalPending || summaryStale || credentialsExpired || progressUnavailable()) return;
                if (studySyncPending()) { refreshSoon(); return; }
                announce('');
                if (goal) launchedDailyGoal = {reason:review.reason,day};
                if (review.reason === 'orthography') {
                    transcriptionReview.open(review,day);
                    return;
                }
                options.launch(0,'review',0,ajax,() => {
                    launchedDailyGoal = null;
                    announce(t.launchError);
                },false,goal ? review.reason : '',day);
            });
            control.dataset.llLevelAction = 'review';
            control.dataset.level = '0';
            control.dataset.llFocusKey = goal ? 'daily-' + review.reason : 'daily-review';
            if (goal) control.dataset.llDailyGoal = review.reason;
            if (review.reason === 'least_recent' && review.focus !== 'mastered' && !complete) {
                control.title = t.leastRecent;
                control.setAttribute('aria-description', t.leastRecent);
            }
            if (activityGlyph) {
                const activityIcon = icon(activityGlyph);
                activityIcon.classList.add('ll-level-daily-icon');
                control.append(activityIcon);
            } else {
                control.insertAdjacentHTML('beforeend',quizMode ? options.modeIcon(quizMode,'ll-level-daily-icon ll-level-mode-icon') :
                    options.progressIcon(status,'ll-level-daily-icon'));
            }
            if (complete) {
                if (!canReopen) control.setAttribute('aria-disabled','true');
                control.classList.add('is-complete');
                const hit = icon('target-arrow');
                hit.dataset.llGoalHit = '';
                control.prepend(hit);
            } else {
                const size = element('span','ll-level-round-size');
                if (goal) {
                    size.dataset.llDailyCount = '';
                    size.textContent = x + ' / ' + y;
                } else size.append(element('strong','',review.count),element('span','',t.dailyRemaining));
                const copy = element('span','ll-level-review-copy');
                copy.append(element('strong','',heading),size);
                control.append(copy,icon('forward'));
            }
            if (credentialsExpired) control.setAttribute('aria-disabled','true');
            else if (dailyGoalPending || summaryStale) showDailyGoalLoading(control);
            return control;
        }
        function dailyBoard(review, loading) {
            if (review && !Array.isArray(review.goals)) return dailyReview(review);
            const hint = !review && loading && !credentialsExpired && !dailyDayExpired() ? initialDailyLayout : null;
            const board = element('section','ll-level-daily-board');
            board.dataset.llDailyGoals = '';
            board.setAttribute('aria-label',t.dailyGoals);
            const heading = element('h2','ll-level-daily-heading');
            heading.append(icon('target'),element('span','',t.dailyGoals));
            const track = element('div','ll-level-daily-track');
            track.dataset.llDailyTrack = '';
            if (!review && loading) {
                const pending = hint?.pending ?? 3;
                for (let i = 0; i < pending; i++) track.append(loadingPlaceholder('ll-level-review-placeholder'));
            }
            const day = review?.day || hint?.day;
            if (day) board.dataset.day = day;
            const completed = document.createDocumentFragment();
            for (const goal of review?.goals || hint?.completed || []) {
                const tile = dailyReview(goal,day);
                if (!tile) continue;
                const group = tile.classList.contains('is-complete') ? completed : track;
                group.append(tile);
            }
            track.append(completed);
            if (!track.childElementCount) return null;
            if ((dailyGoalPending || loading) && track.querySelector('.ll-level-sheen')) board.setAttribute('aria-busy','true');
            board.append(heading,track);
            track.addEventListener('keydown',event => {
                const tile = event.target.closest('[data-ll-daily-goal]');
                if (!tile || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
                const rtl = getComputedStyle(track).direction === 'rtl';
                let next;
                switch (event.key) {
                    case 'ArrowLeft': next = rtl ? tile.nextElementSibling : tile.previousElementSibling; break;
                    case 'ArrowRight': next = rtl ? tile.previousElementSibling : tile.nextElementSibling; break;
                    case 'Home': next = track.firstElementChild; break;
                    case 'End': next = track.lastElementChild; break;
                    default: return;
                }
                event.preventDefault();
                if (!next) return;
                next.focus({preventScroll:true});
                next.scrollIntoView({inline:'nearest',block:'nearest',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
            });
            return board;
        }
        function confettiOrigin(bounds,box = bounds) {
            const left = Math.max(0,bounds.left,box.left);
            const right = Math.min(window.innerWidth,bounds.right,box.right);
            const top = Math.max(0,bounds.top,box.top);
            const bottom = Math.min(window.innerHeight,bounds.bottom,box.bottom);
            return right > left && bottom > top ? {x:(left + right) / 2,y:(top + bottom) / 2} : null;
        }
        function allDailyGoalsFinished(review) {
            return !!review?.goals?.length && review.goals.every(goal => Number(goal.target) > 0 && Number(goal.done) >= Number(goal.target));
        }
        function captureDailyLayout(track) {
            const review = summary?.review;
            if (!track || !review?.day || track.parentElement.dataset.day !== review.day || !Array.isArray(review.goals)
                || dailyGoalPending || credentialsExpired || progressUnavailable() || dailyDayExpired()
                || document.hidden || transcriptionReview?.isOpen() || document.body.classList.contains('ll-tools-flashcard-open')) return null;
            const goals = new Set(review.goals.filter(goal => Number(goal.target) > 0 && Number(goal.done) >= Number(goal.target)).map(goal => goal.reason));
            const tiles = Array.from(track.querySelectorAll('[data-ll-daily-goal]'));
            const finished = new Set(tiles.filter(tile => !tile.classList.contains('is-complete') && goals.has(tile.dataset.llDailyGoal))
                .map(tile => tile.dataset.llDailyGoal));
            if (!finished.size) return null;
            return {
                finished,
                strip:track.getBoundingClientRect(),
                boxes:new Map(tiles.map(tile => [tile.dataset.llDailyGoal,tile.getBoundingClientRect()]))
            };
        }
        function followFinishedGoal(track,tile,motion,direction) {
            const gestures = new AbortController();
            let frame = 0;
            const reveal = () => {
                // Leave room for the next frame as the badge approaches the edge.
                const delta = dailyScrollAdjustment(track,tile,24);
                if (delta * direction > 0) track.scrollLeft += delta;
            };
            function stop(showDestination = false) {
                if (gestures.signal.aborted) return;
                cancelAnimationFrame(frame);
                if (showDestination) reveal();
                gestures.abort();
                section.classList.remove('ll-daily-following-goal');
            }
            function follow() {
                if (Number(motion.currentTime) >= goalSlideAt) reveal();
                frame = requestAnimationFrame(follow);
            }
            section.classList.add('ll-daily-following-goal');
            for (const event of ['pointerdown','wheel','keydown']) {
                track.addEventListener(event,() => stop(),{passive:true,signal:gestures.signal});
            }
            frame = requestAnimationFrame(follow);
            return stop;
        }
        function animateDailyLayout(track,previous,preferredReason) {
            if (!previous || !track) return;
            const tiles = Array.from(track.querySelectorAll('[data-ll-daily-goal]'));
            const finished = tiles.filter(tile => tile.classList.contains('is-complete') && previous.finished.has(tile.dataset.llDailyGoal));
            if (!finished.length) return;
            if (!allDailyGoalsFinished(summary.review)) {
                announce(finished.at(-1).getAttribute('aria-label'));
                window.LLToolsDailyGoalFeedback?.play(false);
            }
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            const strip = track.getBoundingClientRect();
            const layout = tiles.map(tile => [tile,previous.boxes.get(tile.dataset.llDailyGoal),tile.getBoundingClientRect()]);
            const visible = finished.filter(tile => confettiOrigin(previous.strip,previous.boxes.get(tile.dataset.llDailyGoal)));
            const primary = visible.find(tile => tile.dataset.llDailyGoal === preferredReason) || visible[0];
            const focused = document.activeElement;
            const keyboardFocus = track.contains(focused) && focused !== primary && focused.matches(':focus-visible');
            const followPrimary = primary && !keyboardFocus && dailyScrollAdjustment(track,primary);
            const collapse = goalCollapseAt / goalMotionDuration;
            const compact = goalCompactAt / goalMotionDuration;
            const slide = goalSlideAt / goalMotionDuration;
            const motions = [];
            let primaryMotion;
            for (const [tile,from,to] of layout) {
                if (!from?.width || !from.height || !to.width || !to.height || !tile.animate
                    || (!confettiOrigin(previous.strip,from) && !confettiOrigin(strip,to))) continue;
                const x = from.left + (from.width - to.width) / 2 - to.left;
                const y = from.top + (from.height - to.height) / 2 - to.top;
                const offset = 'translate(' + x + 'px,' + y + 'px)';
                const scaleX = from.width / to.width;
                const scaleY = from.height / to.height;
                const full = offset + ' scale(' + scaleX + ',' + scaleY + ')';
                if (finished.includes(tile)) {
                    // Hold the compact badge in its original spot for the spark before moving the row.
                    const motion = tile.animate([
                        {transform:full,zIndex:1},
                        {transform:full,zIndex:1,offset:collapse,easing:'ease-in-out'},
                        {transform:offset,zIndex:1,offset:compact},
                        {transform:offset,zIndex:1,offset:slide,easing:'ease-in-out'},
                        {transform:'none',zIndex:1}
                    ],{duration:goalMotionDuration});
                    motions.push(motion);
                    if (tile === primary) primaryMotion = motion;
                    for (const glyph of tile.children) {
                        // Keep the icons legible while their card changes width.
                        const inverse = 'scale(' + 1 / scaleX + ',' + 1 / scaleY + ')';
                        motions.push(glyph.animate([
                            {transform:inverse},
                            {transform:inverse,offset:collapse,easing:'ease-in-out'},
                            {transform:'none',offset:compact},
                            {transform:'none'}
                        ],{duration:goalMotionDuration}));
                    }
                } else if (Math.abs(x) > 1 || Math.abs(y) > 1 || Math.abs(from.width - to.width) > 1 || Math.abs(from.height - to.height) > 1) {
                    // Keep both edges fixed while the flex row redistributes space left by finished cards.
                    motions.push(tile.animate([
                        {transform:full},
                        {transform:full,offset:slide,easing:'ease-in-out'},
                        {transform:'none'}
                    ],{duration:goalMotionDuration}));
                }
            }
            if (!motions.length) return;
            // Transforms keep the old visual bounds, but the flex row has already shrunk.
            // Add room below the tiles without stretching their measured destinations.
            const extraHeight = Math.max(previous.strip.height - strip.height,previous.strip.bottom - strip.bottom,0);
            const originalPadding = track.style.paddingBlockEnd;
            if (extraHeight > 0) {
                track.style.paddingBlockEnd = 'calc(' + getComputedStyle(track).paddingBlockEnd + ' + ' + extraHeight + 'px)';
            }
            function releaseLayout() {
                track.style.paddingBlockEnd = originalPadding;
                section.classList.remove('ll-daily-reflowing');
            }
            const stopFollowing = followPrimary && primaryMotion
                ? followFinishedGoal(track,primary,primaryMotion,Math.sign(followPrimary)) : null;
            let sparkFrame = 0;
            function sparkAfterCollapse() {
                if (Number(primaryMotion.currentTime) < goalCompactAt) {
                    sparkFrame = requestAnimationFrame(sparkAfterCollapse);
                    return;
                }
                // Use the animated bounds so the burst follows the actual badge even if the viewport moved.
                const bounds = track.getBoundingClientRect();
                const origins = visible.map(tile => confettiOrigin(bounds,tile.getBoundingClientRect())).filter(Boolean);
                if (origins.length) showConfetti(origins,{spark:true});
            }
            if (primaryMotion) sparkFrame = requestAnimationFrame(sparkAfterCollapse);
            const reflow = {cancel() {
                stopFollowing?.();
                cancelAnimationFrame(sparkFrame);
                motions.forEach(motion => motion.cancel());
                releaseLayout();
            }};
            dailyReflow = reflow;
            Promise.allSettled(motions.map(motion => motion.finished)).then(() => {
                if (dailyReflow !== reflow) return;
                cancelAnimationFrame(sparkFrame);
                stopFollowing?.(true);
                dailyReflow = null;
                releaseLayout();
                updateDailyEdges();
                syncDailyCompletion();
            });
        }
        function syncDailyCompletion() {
            const board = section.querySelector('[data-ll-daily-goals]');
            const review = summary?.review;
            if (!options.signedIn || state.view !== 'home' || dailyGoalPending || credentialsExpired || progressUnavailable() || summary?.preparing
                || dailyReflow || dailyDayExpired()
                || !board || !allDailyGoalsFinished(review) || !review.day || board.dataset.day !== review.day || celebratedDay === review.day
                || document.hidden || transcriptionReview?.isOpen() || document.body.classList.contains('ll-tools-flashcard-open')) return;
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const track = board.querySelector('[data-ll-daily-track]');
            const strip = track.getBoundingClientRect();
            const origins = reduceMotion ? [] : Array.from(track.children,tile => confettiOrigin(strip,tile.getBoundingClientRect())).filter(Boolean);
            if (!reduceMotion && !origins.length) {
                for (const tile of track.children) completionObserver?.observe(tile);
                return;
            }
            celebratedDay = review.day;
            const storageKey = badgeLayout?.cookie && 'll-daily-celebration-' + badgeLayout.cookie;
            if (storageKey) {
                try {
                    if (localStorage.getItem(storageKey) === review.day) return;
                    localStorage.setItem(storageKey,review.day);
                } catch (_) { /* Keep the in-page acknowledgement if browser storage is unavailable. */ }
            }
            announce(t.dailyGoalsComplete);
            window.LLToolsDailyGoalFeedback?.play(true);
            if (!reduceMotion) showConfetti(origins);
        }
        function showConfetti(origins,{spark = false,level} = {}) {
            const confetti = element('div','ll-wordset-confetti' + (spark ? ' ll-wordset-confetti--spark' : ''));
            if (level) confetti.dataset.llLevelConfetti = level;
            else if (spark) confetti.dataset.llDailySparks = '';
            else confetti.dataset.llDailyConfetti = '';
            confetti.setAttribute('aria-hidden','true');
            const palette = getComputedStyle(root);
            ['blue','gold','green','purple','red'].forEach(color => {
                const variable = '--ll-wp-pill-' + color + '-text';
                confetti.style.setProperty(variable,palette.getPropertyValue(variable));
            });
            const spread = spark ? 108 : Math.min(window.innerWidth * .85,level ? 380 : 650);
            const pieces = spark ? origins.length * 10 : (level ? 36 : 72);
            for (let i = 0; i < pieces; i++) {
                const piece = element('i');
                const origin = origins[i % origins.length];
                piece.style.left = origin.x + 'px';
                piece.style.top = origin.y + 'px';
                piece.style.setProperty('--ll-confetti-drift',(Math.random() - .5) * spread + 'px');
                piece.style.setProperty('--ll-confetti-rise',-(spark ? 12 + Math.random() * 25 : 60 + Math.random() * 100) + 'px');
                piece.style.setProperty('--ll-confetti-delay',Math.random() * (spark ? .07 : .22) + 's');
                piece.style.setProperty('--ll-confetti-turn',(Math.random() > .5 ? 1 : -1) * (200 + Math.random() * 460) + 'deg');
                confetti.append(piece);
            }
            document.body.append(confetti);
            window.setTimeout(() => confetti.remove(),spark ? 860 : 3100);
        }
        function loadingPlaceholder(className) {
            const slot = element('span','ll-level-button ll-level-sheen ll-level-placeholder ' + className);
            slot.setAttribute('aria-hidden','true');
            return slot;
        }
        function updateDailyEdges() {
            if (dailyReflow) return;
            if (!dailyTrack?.firstElementChild) {
                section.classList.remove('ll-daily-overflow-left','ll-daily-overflow-right');
                return;
            }
            const strip = dailyTrack.getBoundingClientRect();
            const first = dailyTrack.firstElementChild.getBoundingClientRect();
            const last = dailyTrack.lastElementChild.getBoundingClientRect();
            section.classList.toggle('ll-daily-overflow-left', Math.min(first.left, last.left) < strip.left - 1);
            section.classList.toggle('ll-daily-overflow-right', Math.max(first.right, last.right) > strip.right + 1);
        }
        function watchDailyTrack(track) {
            if (dailyTrack !== track) {
                dailyReflow?.cancel();
                dailyReflow = null;
                dailyResize?.disconnect();
                dailyTrack?.removeEventListener('scroll',updateDailyEdges);
                if (!dailyResize) window.removeEventListener('resize',updateDailyEdges);
                dailyTrack = track;
                if (track) {
                    track.addEventListener('scroll',updateDailyEdges,{passive:true});
                    if (dailyResize) {
                        dailyResize.observe(track);
                        for (const tile of track.children) dailyResize.observe(tile);
                    } else window.addEventListener('resize',updateDailyEdges);
                }
            }
        }
        function dailyScrollAdjustment(track,tile,inset = 0) {
            const strip = track.getBoundingClientRect();
            const box = tile.getBoundingClientRect();
            if (box.left < strip.left + inset - 1) return box.left - strip.left - inset;
            if (box.right > strip.right - inset + 1) return box.right - strip.right + inset;
            return 0;
        }
        function closeGameLoading() {
            cancelAnimationFrame(gameNavigationFrame);
            gameNavigationFrame = 0;
            if (!gameLoading?.hasAttribute('open')) return;
            if (gameLoading.close) gameLoading.close();
            else gameLoading.removeAttribute('open');
        }
        function cancelGameLaunch(event) {
            event.preventDefault();
            if (!gameNavigationFrame) window.stop();
            closeGameLoading();
        }
        gameLoading?.querySelector('[data-ll-level-game-cancel]')?.addEventListener('click',cancelGameLaunch);
        gameLoading?.addEventListener('cancel',cancelGameLaunch);

        function launchLevelGame(slug, level) {
            if (gameLoading?.hasAttribute('open')) return;
            const url = new URL(config.gamesUrl,window.location.href);
            url.hash = new URLSearchParams({ll_level_game:slug,level,nonce:config.nonce,token:config.token});
            if (!gameLoading) {
                window.location.assign(url);
                return;
            }
            if (gameLoading.showModal) gameLoading.showModal();
            else gameLoading.setAttribute('open','');
            // Safari can suspend painting the current page as soon as navigation starts.
            gameNavigationFrame = requestAnimationFrame(() => {
                gameNavigationFrame = requestAnimationFrame(() => {
                    gameNavigationFrame = 0;
                    window.location.assign(url);
                });
            });
        }
        function action(group, plan, categoryId, stats, previousCard) {
            const fallback = !stats;
            const planned = plan === 'practice' ? stats?.practice_activity : null;
            const severalLessons = Array.isArray(planned?.category_ids) && planned.category_ids.length > 1;
            const game = planned?.mode === 'game' && config.games?.[planned.game_slug];
            const gender = planned?.mode === 'gender';
            const verb = game ? game.label : gender ? options.modeLabel('gender') : plan === 'learn' ? t.learn : t.practice;
            const focus = practiceFocus.get(planned?.focus);
            const countOnly = middleChildProfile && !game && !gender;
            const count = Number(fallback ? options.category(categoryId)?.count : plan === 'learn' ? stats.learn_word_count : planned?.word_count);
            const wordCount = count > 0 ? count.toLocaleString(document.documentElement.lang || undefined) : '';
            const plannedCount = plan === 'learn' ? stats?.learn_word_count_label : planned?.word_count_label;
            const countLabel = wordCount ? plannedCount || (t.wordCount || '%d').replace('%d',wordCount) : '';
            const focusLabel = game ? verb : !fallback && plan === 'learn' && !stats.learn_padded ? t.focusNew : focus?.[1];
            const details = game ? '' : countLabel;
            const description = [verb,countOnly || game ? '' : focusLabel,details];
            const text = description.filter(Boolean).join(' · ');
            const btn = button(text,'ll-level-activity',null,() => {
                if (credentialsExpired && !fallback) return;
                announce('');
                if (game) {
                    launchLevelGame(planned.game_slug,group.level);
                } else {
                    options.launch(group.level,gender ? 'suggest_gender' : plan,categoryId,ajax,() => announce(t.launchError),fallback);
                }
            });
            if (credentialsExpired && !fallback) btn.setAttribute('aria-disabled','true');
            if (focus) btn.classList.add('ll-level-practice-focus','ll-level-metric-' + focus[0]);
            btn.dataset.llLevelAction = game ? 'game' : gender ? 'gender' : plan;
            btn.dataset.level = String(group.level);
            btn.dataset.category = String(categoryId);
            btn.dataset.llFocusKey = 'activity-' + group.level + '-' + plan;
            const mode = element('span','ll-level-activity-mode');
            mode.insertAdjacentHTML('beforeend',game ? game.icon : options.modeIcon(gender ? 'gender' : plan === 'learn' ? 'learning' : 'practice','ll-level-mode-icon'));
            if (!game) mode.append(element('span','ll-level-mode-caption',verb));
            btn.append(mode);
            if (planned?.focus === 'starred') {
                // Only show images of words the planner picked for this activity.
                renderButtonThumbnails(btn,Array.isArray(planned.thumbnail_urls) ? planned.thumbnail_urls : []);
            } else {
                const previewIds = severalLessons ? [categoryId,...planned.category_ids] : [categoryId];
                const ids = new Set(previewIds.map(Number));
                const imaged = [];
                const deferred = [];
                for (const id of ids) {
                    const cat = options.category(id);
                    if (!cat) continue;
                    if (cat.has_images || categoryThumbnails(id).length) imaged.push(id);
                    else if (cat.preview_deferred) deferred.push(id);
                    if (imaged.length === 2) break;
                }
                const imageIds = imaged.concat(deferred).slice(0,2);
                if (imageIds.length) {
                    btn.dataset.llThumbCategories = imageIds.join(' ');
                    const previous = previousCard?.querySelector('[data-ll-level-action="' + plan + '"]');
                    const strip = previous?.querySelector('.ll-level-thumbs');
                    if (strip && previous.dataset.llThumbCategories === btn.dataset.llThumbCategories) btn.append(strip);
                    updateButtonThumbnails(btn);
                }
            }
            if (countOnly) {
                if (wordCount) btn.append(element('span','ll-level-action-name',wordCount));
            } else if (focusLabel || details) {
                const copy = element('span','ll-level-action-copy');
                if (focusLabel) copy.append(element('span','ll-level-action-focus',focusLabel));
                if (details) copy.append(element('span','ll-level-action-name',details));
                btn.append(copy);
            }
            btn.append(icon('forward'));
            return btn;
        }
        function addLessonActivity(actions, group, stats) {
            const activity = stats.lesson_activity;
            if (!activity?.url || !activity.label || !activity.id || !stats.last_studied_at || credentialsExpired
                || !group.categoryIds.has(Number(activity.category_id))) return;
            let destination;
            try { destination = new URL(activity.url, window.location.href); } catch (_) { return; }
            if (destination.origin !== window.location.origin) return;

            // Hide an opened suggestion on return until the learner studies again.
            // Use the existing learner/course scope. This isn't progress or a score.
            const key = badgeLayout?.cookie && 'll-lesson-activity-' + badgeLayout.cookie + '-' + group.level;
            const visit = [activity.category_id, activity.id, stats.last_studied_at].join('|');
            try { if (key && sessionStorage.getItem(key) === visit) return; } catch (_) { /* Storage is optional. */ }
            const link = element('a','ll-level-button ll-level-activity');
            link.href = destination.href;
            link.dataset.llLevelAction = 'game';
            link.dataset.llLessonActivity = activity.id;
            link.dataset.level = String(group.level);
            link.dataset.category = String(activity.category_id);
            link.dataset.llFocusKey = 'activity-' + group.level + '-lesson';
            const category = options.category(Number(activity.category_id));
            const lesson = !middleChildProfile && (activity.title || (group.categoryIds.size > 1 && (category?.translation || category?.name)));
            const label = options.lessonActivityLabel?.(activity.label) || activity.label;
            link.setAttribute('aria-label',lesson ? label + ' · ' + lesson : label);
            const mode = element('span','ll-level-activity-mode');
            const glyph = element('span','ll-level-mode-icon');
            glyph.setAttribute('aria-hidden','true');
            const svg = options.lessonActivityIcons?.[activity.icon];
            if (svg) glyph.insertAdjacentHTML('beforeend',svg);
            else glyph.append(icon('play'));
            mode.append(glyph);
            const copy = element('span','ll-level-action-copy');
            copy.append(element('span','ll-level-action-focus',activity.label));
            if (lesson) copy.append(element('span','ll-level-action-name',lesson));
            link.append(mode,copy,icon('forward'));
            link.addEventListener('click',event => {
                if (!key || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                try { sessionStorage.setItem(key,visit); } catch (_) { return; }
                // Back/forward cache can revive this exact row with unchanged stats.
                cardRenderKeys.delete(link.closest('.ll-level-card'));
            });
            actions.append(link);
        }
        function addLevelFilterButtons(level, stats, badges, panelParent) {
            const controls = [];
            levelFilters.forEach(({mode,status,name,help}) => {
                const count = Number(stats[mode]);
                if (!Number.isFinite(count) || count <= 0) return;
                const key = 'head-' + mode + '-' + level;
                const number = count.toLocaleString(document.documentElement.lang || undefined);
                const due = mode === 'due';
                const title = due ? t.due.replace(/%d/g,number) : name + ' · ' + number;
                const metric = ' ll-level-metric-' + status;
                const start = () => {
                    announce('');
                    options.launch(level,mode,due ? Number(stats.due_category_id) : 0,ajax,() => announce(t.launchError));
                };
                const pill = element('span','ll-level-badge');
                pill.insertAdjacentHTML('beforeend',options.progressIcon(status,'ll-level-status-icon'));
                pill.append(element('span','',number));
                if (middleChildProfile && mode === 'hard') {
                    const launch = button([t.practice,name,number,label(level)].join(' · '),'ll-level-filter-toggle ll-level-filter-launch' + metric,null,start);
                    launch.dataset.llLevelFilter = mode;
                    launch.dataset.llFocusKey = key;
                    launch.append(pill);
                    badges.append(launch);
                    return;
                }
                const panel = element('div','ll-level-filter-panel' + metric);
                panel.id = 'll-level-' + wordset + '-' + key;
                panel.hidden = openFilters.get(level) !== mode;
                const toggle = button(title + ' · ' + label(level),'ll-level-filter-toggle' + metric,null,() => {
                    const opening = panel.hidden;
                    if (opening) openFilters.set(level,mode); else openFilters.delete(level);
                    controls.forEach(control => {
                        const expanded = opening && control.panel === panel;
                        control.panel.hidden = !expanded;
                        control.toggle.setAttribute('aria-expanded',String(expanded));
                    });
                });
                toggle.dataset.llLevelFilter = mode;
                toggle.dataset.llFocusKey = key;
                toggle.setAttribute('aria-controls',panel.id);
                toggle.setAttribute('aria-expanded',String(!panel.hidden));
                pill.append(icon('chevron'));
                toggle.append(pill);
                controls.push({toggle,panel});
                badges.append(toggle);

                if (!middleChildProfile) panel.append(element('strong','',title),element('p','',help));
                const launch = button([t.practice,name,label(level)].join(' · '),'ll-level-filter-start',null,start);
                launch.dataset.llFocusKey = key + '-start';
                launch.insertAdjacentHTML('beforeend',options.modeIcon('practice','ll-level-mode-icon'));
                if (!middleChildProfile) launch.append(element('span','',t.practice));
                launch.append(icon('forward'));
                const round = due && stats.due_activity?.session_word_ids?.length;
                if (!middleChildProfile && round && round < count) panel.append(element('small','',t.roundSize + ' · ' + round));
                panel.append(launch);
                panelParent.append(panel);
            });
        }
        function addStat(list, term, value, status) {
            const pair = element('div','ll-level-fact');
            const count = element('dd',status ? 'll-level-stat-value ll-level-metric-' + status : '');
            if (status) count.insertAdjacentHTML('beforeend',options.progressIcon(status,'ll-level-status-icon'));
            count.append(value);
            pair.append(element('dt','',term),count);
            list.append(pair);
        }
        function studyDate(value) {
            if (!value) return t.never;
            let date = String(value);
            if (/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(date)) date = date.replace(' ','T') + 'Z';
            const parsed = new Date(date);
            return Number.isFinite(parsed.getTime()) ? parsed.toLocaleDateString(document.documentElement.lang || undefined) : String(value);
        }
        function bindDetailToggle(level, info, heading, body, showLessons) {
            let motion = null;
            function reflect(open) {
                if (open) panels.add(level); else panels.delete(level);
                heading.setAttribute('aria-expanded',String(open));
                if (open) showLessons();
            }
            function settle(open) {
                info.open = open;
                if (motion) motion.cancel();
                motion = null;
                body.classList.remove('is-animating');
                body.inert = false;
                if (renderAfterMotion && info.isConnected) render();
            }
            reflect(info.open);
            info.addEventListener('toggle',() => {
                // Native reveals (e.g. find in page) also survive a progress refresh.
                if (info.isConnected && !motion) reflect(info.open);
            });
            heading.addEventListener('click',event => {
                event.preventDefault();
                const open = motion ? !panels.has(level) : !info.open;
                const from = info.open ? body.getBoundingClientRect().height : 0;
                if (motion) {
                    motion.onfinish = null;
                    motion.cancel();
                }
                if (!open && body.contains(document.activeElement)) heading.focus({preventScroll:true});
                reflect(open);
                if (!body.animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    settle(open);
                    return;
                }
                // Keep the native disclosure open until its closing slide is finished.
                info.open = true;
                const to = open ? body.getBoundingClientRect().height : 0;
                if (from === to) {
                    settle(open);
                    return;
                }
                body.classList.add('is-animating');
                body.inert = !open;
                motion = body.animate([{height:from + 'px'},{height:to + 'px'}],{duration:220,easing:'ease-in-out',fill:'both'});
                motion.onfinish = () => settle(open);
            });
        }
        function detail(group, stats, existingPreviews) {
            const level = Number(group.level);
            const info = element('details','ll-level-details');
            info.open = panels.has(level);
            const heading = element('summary','ll-level-details-toggle');
            heading.title = (middleChildProfile ? t.levelLessons : t.stats) + ' · ' + label(level);
            heading.setAttribute('aria-label',heading.title);
            heading.dataset.llFocusKey = 'stats-' + level;
            heading.append(icon('chevron'));
            const body = element('div','ll-level-detail-body');
            const panel = element('div','ll-level-detail-panel');
            body.append(panel);
            info.append(heading,body);
            const modes = options.signedIn && Array.isArray(stats?.modes) ? stats.modes : group.modes;
            panel.append(options.quizButtons(level,modes,label(level),credentialsExpired || !config.nonce || !config.token,mode => {
                announce('');
                options.launchQuiz(level,mode,ajax,() => announce(t.launchError));
            }));
            const lessons = element('section','ll-level-lessons');
            const lessonsHeading = element('h3','ll-level-detail-title',t.levelLessons);
            lessonsHeading.id = 'll-level-lessons-' + wordset + '-' + level;
            lessons.setAttribute('aria-labelledby',lessonsHeading.id);
            const shelf = element('div','ll-level-lesson-shelf');
            const previews = existingPreviews || element('div','ll-level-lesson-previews');
            previews.setAttribute('role','list');
            const browse = button(t.seeAll + ' · ' + label(level),'ll-level-see-all','lessons',() => go('level',level));
            browse.dataset.llFocusKey = 'see-all-' + level;
            browse.append(element('span','',t.seeAll),icon('forward'));
            shelf.append(previews,browse);
            lessons.append(lessonsHeading,shelf);
            panel.append(lessons);
            bindDetailToggle(level,info,heading,body,() => options.showLessons(group,previews));
            if (middleChildProfile) return info;
            const panelHeader = element('div','ll-level-detail-header');
            panelHeader.append(element('h3','ll-level-detail-title',t.stats));
            panel.append(panelHeader);
            const list = element('dl','ll-level-facts');
            panel.append(list);
            addStat(list,t.lessons,group.categoryIds.size + group.contentIds.size);
            if (stats) {
                addStat(list,t.words,stats.total);
                addStat(list,t.mastered,stats.mastered,'mastered');
                addStat(list,t.working,stats.working,'studied');
                addStat(list,t.unseen,stats.new,'new');
                levelFilters.forEach(({mode,status,name}) => {
                    const count = Number(stats[mode]);
                    if (Number.isFinite(count)) addStat(list,name,Math.max(0,count),status);
                });
                addStat(list,t.lastStudy,studyDate(stats.last_studied_at));
            }
            if (stats && options.signedIn && allowDueReview) {
                const pending = saves.get(level);
                const wrap = element('div','ll-level-interval');
                const fieldLabel = element('label','ll-level-interval-label',t.interval);
                const unit = element('span','',t.days);
                const help = element('span','ll-level-interval-help',t.intervalHelp);
                const field = element('input');
                field.id = 'll-level-interval-' + wordset + '-' + level;
                fieldLabel.htmlFor = field.id;
                unit.id = field.id + '-unit';
                help.id = field.id + '-help';
                field.setAttribute('aria-describedby',unit.id + ' ' + help.id);
                field.type = 'number'; field.min = '1'; field.max = '365'; field.step = '1';
                field.inputMode = 'numeric'; field.dataset.llFocusKey = 'interval-' + level;
                field.value = String(pending ? pending.value : stats.days);
                field.addEventListener('change',() => {
                    if (!field.value || !field.reportValidity()) return;
                    saveDays(level,Number(field.value));
                });
                const value = element('span','ll-level-interval-value');
                value.append(field,unit);
                const feedback = element('span','ll-level-save',pending ? pending.status : '');
                feedback.dataset.llLevelSave = String(level);
                feedback.setAttribute('role','status');
                value.append(feedback);
                wrap.append(fieldLabel,value,help);
                panel.append(wrap);
                if (pending && pending.status === t.saveError) {
                    const retry = button(t.retry,'ll-level-retry','repeat',() => saveDays(level,pending.value));
                    retry.append(document.createTextNode(t.retry)); panel.append(retry);
                }
            }
            return info;
        }
        function levelComplete(stats) {
            return Number(stats?.total) > 0 && Number(stats.mastered) === Number(stats.total);
        }
        function syncCompletions() {
            if (!completionHistory || !summary || state.view !== 'home' || document.hidden || credentialsExpired
                || document.body.classList.contains('ll-tools-flashcard-open')) return;
            const changes = {};
            for (const [level,stats] of Object.entries(summary.levels)) {
                if (!(Number(stats.total) > 0)) continue;
                const done = Number(levelComplete(stats));
                const card = section.querySelector('[data-ll-level-card="' + Number(level) + '"]');
                if (!card) continue;
                // Only claim an earned celebration once the learner can actually see the card.
                if (done && (completionHistory[level] === 0 || pendingCelebrations.has(level))) {
                    const origin = confettiOrigin(card.getBoundingClientRect());
                    if (!origin) {
                        completionObserver?.observe(card);
                        continue;
                    }
                    if (pendingCelebrations.delete(level)) {
                        // Reuse the mastery chime from daily goal completion.
                        window.LLToolsDailyGoalFeedback?.play(true);
                        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                            card.classList.add('is-celebrating');
                            showConfetti([origin],{level});
                            const sweep = card.getAnimations?.().find(motion => motion.animationName === 'll-level-completion-sweep');
                            const settle = () => {
                                card.classList.remove('is-celebrating');
                                if (renderAfterMotion && card.isConnected) render();
                            };
                            if (sweep) sweep.finished.then(settle,settle);
                            else settle();
                        }
                        announce(label(level) + ' · ' + t.complete);
                    }
                }
                if (completionHistory[level] === undefined || (done && completionHistory[level] === 0)) {
                    changes[level] = done;
                    if (Object.keys(changes).length === 32) break;
                }
            }
            if (completionRequest || !Object.keys(changes).length) return;
            completionRequest = ajax('completion_seen',{levels:changes});
            completionRequest.always(() => { completionRequest = null; }).done(response => {
                const data = response?.success && response.data;
                if (!data?.history || !Object.keys(data.history).length) return;
                Object.assign(completionHistory,data.history);
                (data.celebrate || []).forEach(level => pendingCelebrations.add(String(level)));
                syncCompletions();
            });
        }
        function rememberLayoutSlots(changes,suffix,slots,pattern) {
            if (!changes.size) return slots;
            const key = badgeLayout.cookie + suffix + '=';
            try {
                // Another tab may already have rendered levels that are still pending here.
                const saved = document.cookie.split(/;\s*/).find(pair => pair.startsWith(key))?.slice(key.length);
                if (saved && pattern.test(saved)) slots = saved;
            } catch (_) { /* Storage can be unavailable in an embedded page. */ }
            const digits = slots.padEnd(Math.max(...changes.keys()),'-').split('');
            for (const [level,digit] of changes) digits[level - 1] = digit;
            const updated = digits.join('');
            if (updated === slots) return updated;
            try {
                const path = location.pathname.replace(/;/g,'%3B').replace(/\/+$/,'') || '/';
                document.cookie = key + updated + '; Path=' + path + '; Max-Age=31536000; SameSite=Lax'
                    + (location.protocol === 'https:' ? '; Secure' : '');
            } catch (_) { /* The live layout still works when cookies are blocked. */ }
            return updated;
        }
        function selectedLevelCategories() {
            if (state.view !== 'home') return null;
            const ids = new Set();
            for (const level of selectedLevels) {
                groups.get(level).categoryIds.forEach(id => {
                    if (selection.accepts(id)) ids.add(id);
                });
            }
            return Array.from(ids);
        }
        function syncLevelSelection() {
            section.querySelectorAll('[data-ll-level-select]:enabled').forEach(input => {
                input.checked = selectedLevels.has(Number(input.value));
            });
        }
        function updateLevelSelection() {
            syncLevelSelection();
            selection.update(selectedLevelCategories());
        }
        function card(group, stats, complete, loadingStats, previousCard, badgeChanges, rowChanges) {
            const id = Number(group.level);
            const shell = element('article','ll-level-card');
            shell.dataset.llLevelCard = String(id);
            const row = element('div','ll-level-row');
            const overview = element('div','ll-level-overview');
            const head = element('div','ll-level-card-head');
            const title = element('h2','ll-level-title');
            const open = button(t.browse + ' · ' + label(id),'ll-level-open',null,() => go('level',id));
            open.textContent = label(id);
            open.dataset.llFocusKey = 'browse-' + id;
            title.append(open);
            head.append(title);
            overview.append(head);
            row.append(overview);
            shell.append(row);
            if (selection) {
                const select = element('label','ll-wordset-card__select ll-level-select');
                const checkbox = element('input');
                checkbox.type = 'checkbox';
                checkbox.value = String(id);
                checkbox.dataset.llLevelSelect = '';
                checkbox.dataset.llFocusKey = 'select-level-' + id;
                checkbox.setAttribute('aria-label',selection.label(label(id)));
                checkbox.disabled = !Array.from(group.categoryIds).some(selection.accepts);
                if (checkbox.disabled) selectedLevels.delete(id);
                checkbox.addEventListener('change',() => {
                    if (checkbox.checked) selectedLevels.add(id); else selectedLevels.delete(id);
                    updateLevelSelection();
                });
                const box = element('span','ll-wordset-card__select-box');
                box.setAttribute('aria-hidden','true');
                select.classList.toggle('ll-wordset-card__select--inactive',checkbox.disabled);
                select.append(checkbox,box);
                shell.append(select);
            }
            const badges = element('div','ll-level-badges');
            const rowSlot = loadingStats ? rowSlots[id - 1] : undefined;
            const cachedGeometry = rowSlot !== undefined && rowSlot !== '-';
            if (complete) {
                shell.classList.add('is-complete');
                const check = element('details','ll-level-complete');
                const trigger = element('summary','ll-level-complete-trigger');
                const graphic = element('span','ll-level-complete-icon');
                const help = element('p','ll-level-complete-help',t.completeHelp);
                trigger.id = 'll-level-complete-' + wordset + '-' + id;
                help.id = trigger.id + '-help';
                trigger.setAttribute('aria-label',t.complete);
                trigger.setAttribute('aria-controls',help.id);
                trigger.dataset.llFocusKey = 'completion-' + id;
                check.open = !!previousCard?.querySelector('details.ll-level-complete')?.open;
                trigger.addEventListener('keydown',event => {
                    if (event.key !== 'Escape' || !check.open) return;
                    event.stopPropagation();
                    check.open = false;
                });
                graphic.append(icon('check'));
                trigger.append(graphic);
                check.append(trigger,help);
                open.setAttribute('aria-describedby',trigger.id);
                head.prepend(check);
            }
            if (stats) {
                addLevelFilterButtons(id,stats,badges,overview);
                if (badgeLayout && id <= 3800 && badgeSlots[id - 1] !== String(badges.childElementCount)) {
                    badgeChanges.set(id,badges.childElementCount);
                }
            } else if (loadingStats && group.categoryIds.size) {
                badges.setAttribute('aria-hidden','true');
                const slot = badgeSlots[id - 1];
                const count = slot === undefined || slot === '-' ? 1 : Number(slot);
                for (let i = 0; i < count; ++i) {
                    const placeholder = element('span','ll-level-badge-placeholder');
                    placeholder.append(element('span','ll-level-badge ll-level-sheen'));
                    badges.append(placeholder);
                }
            }
            if (badges.childElementCount) head.append(badges);
            const number = value => Number(value).toLocaleString(document.documentElement.lang || undefined);
            if (!loadingStats && (!stats || Number(stats.total) === 0)) {
                overview.append(element('span','ll-level-progress-count',t.lessons + ' · ' + number(group.categoryIds.size + group.contentIds.size)));
            }
            const actions = element('div','ll-level-activities');
            if (loadingStats) {
                const count = cachedGeometry ? Math.floor(Number(rowSlot) / 2) : Number(!!(group.nextId || group.practiceId));
                for (let i = 0; i < count; ++i) actions.append(loadingPlaceholder('ll-level-activity'));
            } else if (stats) {
                if (stats.next_category_id) actions.append(action(group,'learn',Number(stats.next_category_id),stats,previousCard));
                if (stats.practice_category_id) actions.append(action(group,'practice',Number(stats.practice_category_id),stats,previousCard));
            }
            // A studied level can legitimately have no suggested activity left today.
            const allowCatalogFallback = !loadingStats && (!stats || (!Number(stats.studied) && !stats.has_study_today));
            if (allowCatalogFallback && !actions.childElementCount && (group.nextId || group.practiceId)) {
                const nextId = Number(group.nextId);
                const canLearn = !stats && nextId && options.category(nextId)?.count >= recommendedLearnMinimum;
                if (canLearn || group.practiceId) {
                    actions.append(action(group,canLearn ? 'learn' : 'practice',canLearn ? nextId : Number(group.practiceId),null,previousCard));
                }
            }
            if (stats?.lesson_activity) addLessonActivity(actions,group,stats);
            if (actions.childElementCount) row.append(actions);
            if (stats && badgeLayout && id <= 1024) {
                const digit = String(actions.childElementCount * 2 + Number(complete));
                if (rowSlots[id - 1] !== digit) rowChanges.set(id,digit);
            }
            if (group.categoryIds.size && (!complete || middleChildProfile)) {
                const progress = options.progress(stats,loadingStats,complete);
                const toggle = progress.querySelector('summary');
                if (toggle) toggle.dataset.llFocusKey = 'progress-' + id;
                shell.append(progress);
            }
            shell.append(detail(group,stats,previousCard?.querySelector('.ll-level-details[open] .ll-level-lesson-previews')));
            return shell;
        }
        function render() {
            const unavailable = progressUnavailable();
            if (!transcriptionOnly) options.updateDue?.(options.signedIn ? lastCompleteSummary?.due : 0, unavailable);
            if (state.view === 'home' && section.querySelector('.ll-level-detail-body.is-animating,.ll-level-card.is-celebrating')) {
                renderAfterMotion = true;
                return;
            }
            renderAfterMotion = false;
            const focused = document.activeElement;
            const previousTrack = section.querySelector('[data-ll-daily-track]');
            const previousDailyLayout = state.view === 'home' ? captureDailyLayout(previousTrack) : null;
            const preferredFinishedGoal = launchedDailyGoal?.returned ? launchedDailyGoal.reason : focused?.dataset.llDailyGoal;
            const preserveAnimationStart = previousDailyLayout && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const dailyFocusWasVisible = previousTrack?.contains(focused) && !dailyScrollAdjustment(previousTrack,focused);
            const dailyKeyboardFocus = dailyFocusWasVisible && focused.matches(':focus-visible');
            if (previousTrack) {
                dailyScrollLeft = previousTrack.scrollLeft;
                dailyScrollDay = previousTrack.parentElement.dataset.day || '';
            }
            let key = section.contains(focused) && focused.dataset.llFocusKey;
            const focusedPreview = section.contains(focused) && focused.closest('.ll-level-lesson-previews');
            const fragment = document.createDocumentFragment();
            const currentGrid = state.view === 'home' && section.querySelector(':scope > .ll-level-grid[data-ll-interactive]');
            if (state.view === 'home') {
                if (options.signedIn && (!summary || summary.preparing || fetchError)) {
                    const status = element('div',unavailable ? 'll-level-state' : 'screen-reader-text ll-level-loading-status');
                    status.setAttribute('role','status');
                    status.append(element('span',config.lessonsOnly ? 'screen-reader-text' : '',unavailable ? t.error : t.loading));
                    if (unavailable) {
                        const retry = button(t.retry,'ll-level-retry','repeat',retryProgress);
                        if (!config.lessonsOnly) retry.append(element('span','',t.retry));
                        status.append(retry);
                    }
                    fragment.append(status);
                }
                if (!config.lessonsOnly) {
                    const expired = dailyDayExpired();
                    const daily = expired || (unavailable && !summaryStale)
                        ? null : (summary?.review ?? lastCompleteSummary?.review);
                    const loadingDaily = options.signedIn && (!summary || summary.preparing || expired) && !unavailable;
                    const review = dailyBoard(daily,loadingDaily);
                    if (review) {
                        const toolbar = element('div','ll-level-toolbar');
                        toolbar.append(review);
                        fragment.append(toolbar);
                    }
                }
                const grid = currentGrid || element('div','ll-level-grid');
                grid.dataset.llInteractive = '';
                const previousCards = new Map(Array.from(grid.children,node => [Number(node.dataset.llLevelCard),node]));
                const badgeChanges = new Map();
                const rowChanges = new Map();
                if (!config.lessonsOnly) groups.forEach(group => {
                    const id = Number(group.level);
                    const previous = previousCards.get(id);
                    const stats = summary?.levels[id] ?? lastCompleteSummary?.levels[id] ?? savedLevelPreview[id];
                    const complete = stats ? levelComplete(stats) : initialCompletedLevels[id] === true;
                    const loading = options.signedIn && !stats && !unavailable && (!summary || summary.preparing);
                    // A later poll can repeat a row or omit it while another level is preparing.
                    const renderKey = JSON.stringify([stats,complete,loading,credentialsExpired,saves.get(id)]);
                    if (previous && cardRenderKeys.get(previous) === renderKey) return;
                    // Preserve an unfinished interval edit while letting other levels finish loading.
                    if (!credentialsExpired && previous && previous.contains(focused) && focused.matches('input[type=number]')) {
                        focused.addEventListener('blur',render,{once:true});
                        return;
                    }
                    const openProgress = previous?.querySelector(':scope > .ll-wordset-card__progress[open]');
                    const levelCard = card(group,stats,complete,loading,previous,badgeChanges,rowChanges);
                    if (openProgress) {
                        levelCard.querySelector(':scope > .ll-wordset-card__progress')?.setAttribute('open','');
                    }
                    cardRenderKeys.set(levelCard,renderKey);
                    if (previous) previous.replaceWith(levelCard);
                    else grid.append(levelCard);
                });
                badgeSlots = rememberLayoutSlots(badgeChanges,'',badgeSlots,/^[0-3-]{1,3800}$/);
                rowSlots = rememberLayoutSlots(rowChanges,'_rows',rowSlots,/^[0-7-]{1,1024}$/);
                if (!config.lessonsOnly && !transcriptionOnly && !currentGrid) fragment.append(grid);
            } else {
                const nav = element('div','ll-level-nav');
                const prev = button(t.back,'ll-level-back','back',() => back());
                prev.dataset.llFocusKey = 'back';
                prev.append(element('span','',t.back));
                nav.append(prev);
                if (state.view === 'level') {
                    const heading = element('h2','ll-level-title',label(state.level));
                    heading.tabIndex = -1; heading.dataset.llLevelFocus = '';
                    nav.append(heading);
                }
                fragment.append(nav);
            }
            if (currentGrid) {
                // Keep loaded photos connected and avoid re-announcing identical loading text.
                const oldHeader = Array.from(section.children).filter(node => node !== currentGrid && !node.hasAttribute('data-ll-level-notice'));
                const header = Array.from(fragment.children);
                if (header.length !== oldHeader.length || header.some((node,index) => !node.isEqualNode(oldHeader[index]))) {
                    oldHeader.forEach(node => node.remove());
                    currentGrid.before(fragment);
                }
            } else {
                const status = element('div',config.lessonsOnly ? 'll-level-notice screen-reader-text' : 'll-level-notice',notice);
                status.dataset.llLevelNotice = ''; status.setAttribute('role','status');
                fragment.append(status);
                section.replaceChildren(fragment);
            }
            syncLevelSelection();
            section.hidden = !unavailable && (config.lessonsOnly || (transcriptionOnly && !section.querySelector('[data-ll-daily-goal]')));
            completionObserver?.disconnect();
            syncCompletions();
            const track = section.querySelector('[data-ll-daily-track]');
            watchDailyTrack(track);
            // Keep scroll snapping from pulling the new Flexbox positions into view during the hold.
            if (track && preserveAnimationStart) section.classList.add('ll-daily-reflowing');
            if (track && track !== previousTrack && track.parentElement.dataset.day === dailyScrollDay) track.scrollLeft = dailyScrollLeft;
            if (track && !dailyGoalPending && !summary?.preparing) {
                const nextGoal = track.querySelector('[data-ll-daily-goal]:not(.is-complete)');
                const day = track.parentElement.dataset.day;
                const finished = reason => track.querySelector('[data-ll-daily-goal="' + reason + '"].is-complete');
                if (nextGoal && day === dailyScrollDay && focused?.matches('[data-ll-daily-goal]:not(.is-complete)')
                    && finished(focused.dataset.llDailyGoal)) {
                    key = nextGoal.dataset.llFocusKey;
                    if (!preserveAnimationStart || dailyKeyboardFocus) track.scrollLeft = 0;
                } else if (nextGoal && launchedDailyGoal?.returned && launchedDailyGoal.day === day
                    && focused === document.body && finished(launchedDailyGoal.reason)) {
                    // Touch browsers can return without focusing the opener. Preserve the animated start if present.
                    if (!preserveAnimationStart) track.scrollLeft = 0;
                }
                if (launchedDailyGoal?.returned) launchedDailyGoal = null;
            }
            if (observer) observer.disconnect();
            const previews = section.querySelectorAll('[data-ll-thumb-categories]');
            if (observer) previews.forEach(btn => observer.observe(btn));
            else {
                unobservedThumbnails = Array.from(previews);
                loadNearbyThumbnails();
            }
            if (focusedPreview && section.contains(focused)) focused.focus({preventScroll:true});
            else if (key) {
                const target = section.querySelector('[data-ll-focus-key="' + key + '"]')
                    || (/^(completion|progress)-/.test(key)
                        && section.querySelector('[data-ll-focus-key="browse-' + key.split('-').pop() + '"]'));
                if (target) {
                    target.focus({preventScroll:true});
                    if (dailyFocusWasVisible && track !== previousTrack && track?.contains(target)
                        && !(preserveAnimationStart && !dailyKeyboardFocus && previousDailyLayout.finished.has(focused.dataset.llDailyGoal))) {
                        track.scrollLeft += dailyScrollAdjustment(track,target);
                    }
                }
            }
            animateDailyLayout(track,previousDailyLayout,preferredFinishedGoal);
            if (!dailyReflow) section.classList.remove('ll-daily-reflowing');
            updateDailyEdges();
            syncDailyCompletion();
        }
        const grid = !transcriptionOnly && root.querySelector('[data-ll-wordset-main-grid], .ll-wordset-grid');
        let paginationReady = false;
        let paginationNearby = false;
        let autoPageAt = null;
        let manualPage = null;
        function visibleCards() {
            return Array.from(grid.querySelectorAll('.ll-wordset-card:not([hidden]):not([data-ll-level-game])'));
        }
        function loadNextPage(event) {
            if (state.view !== 'level' || more.hidden) return;
            if (event && event.detail === 0 && grid) {
                manualPage = new Set(visibleCards().map(card => card.dataset.catId || 'lesson-' + card.dataset.lessonId));
            }
            state.limit += batch;
            writeState('replaceState');
            options.change('');
        }
        const more = button(t.more,'ll-level-more',null,loadNextPage);
        more.textContent = t.more;
        more.hidden = true;
        if (grid) grid.after(more);
        function loadNearbyPage() {
            if (state.view !== 'level' || document.hidden || !paginationReady || document.activeElement === more) return;
            if (autoPageAt !== null && Math.abs(window.scrollY - autoPageAt) < 32) return;
            const box = more.getBoundingClientRect();
            if (box.bottom >= 0 && box.top <= window.innerHeight + 180) {
                autoPageAt = window.scrollY;
                loadNextPage();
            }
        }
        const pageObserver = typeof window.IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
            paginationNearby = entries[entries.length-1].isIntersecting;
            if (paginationNearby) loadNearbyPage();
        },{rootMargin:'0px 0px 180px 0px'}) : null;
        let pageScrollFrame = 0;
        window.addEventListener('scroll',() => {
            if (!paginationReady || (pageObserver && !paginationNearby) || pageScrollFrame) return;
            pageScrollFrame = requestAnimationFrame(() => { pageScrollFrame = 0; loadNearbyPage(); });
        },{passive:true});
        // Games are extra links after the final page of lessons. They never
        // contribute to page sizes, word totals or the learner's selection.
        const levelGames = new Map();
        function syncLevelGames() {
            if (!grid || !options.lessonActivityCard || !options.lessonActivityCategories?.length) return;
            const wanted = new Map();
            if (state.view === 'level' && more.hidden && !credentialsExpired) {
                for (const category of options.lessonActivityCategories) {
                    const id = Number(category.id);
                    if (!inGroup('category',id) || !category.is_public || category.hidden || category.is_virtual_category
                        || ['running','failed'].includes(category.deletion_status)
                        || !grid.querySelector('.ll-wordset-card[data-cat-id="' + id + '"]:not([hidden])')) continue;
                    for (const activity of category.lesson_activities) {
                        if (activity?.placement === 'level-card' && activity.id && !wanted.has(activity.id)) {
                            wanted.set(activity.id,activity);
                        }
                    }
                }
            }
            for (const [id,entry] of levelGames) {
                if (wanted.get(id) === entry.activity) continue;
                entry.node.remove();
                levelGames.delete(id);
            }
            // A lazy video or sorted category can arrive after the game. Reuse
            // the mounted image and link when the assignment hasn't changed.
            let next = null;
            for (const [id,activity] of Array.from(wanted).reverse()) {
                const node = levelGames.get(id)?.node || options.lessonActivityCard(activity,state.level);
                if (!node) continue;
                levelGames.set(id,{node,activity});
                if (node.parentNode !== grid || node.nextElementSibling !== next) grid.insertBefore(node,next);
                next = node;
            }
        }
        function updateMore(count, rendered) {
            more.hidden = state.view !== 'level' || count <= state.limit;
            const ready = !more.hidden && rendered >= Math.min(state.limit,count);
            if (ready !== paginationReady && pageObserver) {
                if (ready) pageObserver.observe(more);
                else pageObserver.unobserve(more);
            }
            paginationReady = ready;
            syncLevelGames();
            if (manualPage && grid) {
                const next = visibleCards().find(card => !manualPage.has(card.dataset.catId || 'lesson-' + card.dataset.lessonId));
                const target = next && (next.querySelector('.ll-wordset-card__heading[href],a[href]') || next.querySelector('button:not(:disabled)'));
                if (target) { manualPage = null; target.focus(); }
            }
        }
        function inGroup(type,id) {
            return (type === 'content' ? contentLevels : categoryLevels).get(Number(id)) === state.level;
        }
        function badges(container) {
            if (config.lessonsOnly) return;
            container.querySelectorAll('.ll-wordset-card[data-cat-id],.ll-wordset-card[data-lesson-id]').forEach(node => {
                const level = node.hasAttribute('data-cat-id') ? categoryLevels.get(Number(node.dataset.catId)) : contentLevels.get(Number(node.dataset.lessonId));
                const existing = node.querySelector('[data-ll-level-badge]');
                if (!level) { existing?.remove(); return; }
                // Cached or lazy card HTML can arrive in a different locale from the open page.
                const title = label(level);
                if (existing) {
                    if (existing.textContent !== title) existing.textContent = title;
                    if (existing.dataset.llLevelBadge !== String(level)) existing.dataset.llLevelBadge = String(level);
                    return;
                }
                const heading = node.querySelector('.ll-wordset-card__heading');
                if (!heading) return;
                const badge = element('span','ll-wordset-level-badge',title);
                badge.dataset.llLevelBadge = String(level);
                heading.append(badge);
            });
        }
        function returnFromDailyGoal(message) {
            if (launchedDailyGoal) launchedDailyGoal.returned = true;
            if (message) announce(message);
            if (credentialsExpired) reloadExpiredPage();
            else refreshSoon();
        }
        const instance = {
            refreshDailyGoals: refresh,
            returnFromDailyGoal,
            init(query) {
                if (query.trim() && state.view !== 'search') state = Object.assign(home(),{view:'search',query});
                // A lesson game can link back to a specific visible level. Consume
                // the fragment once, then use normal curriculum history on Back.
                const level = Number(/^#ll-level-([1-9]\d*)$/.exec(location.hash)?.[1]);
                const direct = !config.lessonsOnly && state.view === 'home' && groups.has(level);
                if (direct) state = Object.assign(home(),{view:'level',level});
                writeState('replaceState',direct ? location.href.split('#')[0] : location.href);
                apply(false);
                if (dayResetAt) dayResetTimer = window.setTimeout(refresh, Math.max(0,dayResetAt - Date.now()));
                if (options.signedIn) refresh();
            },
            selectedLevelCategories,
            levelBulkSelection() {
                if (state.view !== 'home') return null;
                const count = section.querySelectorAll('[data-ll-level-select]:enabled').length;
                return { count, allSelected: count > 0 && selectedLevels.size === count };
            },
            toggleLevelSelection() {
                const checkboxes = section.querySelectorAll('[data-ll-level-select]:enabled');
                const select = selectedLevels.size !== checkboxes.length;
                selectedLevels.clear();
                if (select) checkboxes.forEach(input => selectedLevels.add(Number(input.value)));
                updateLevelSelection();
            },
            clearLevelSelection() {
                if (!selectedLevels.size) return;
                selectedLevels.clear();
                syncLevelSelection();
            },
            isScoped: () => !config.lessonsOnly && state.view !== 'search',
            containsCategory: (level,id) => categoryLevels.get(Number(id)) === level,
            filterScopeLabel: (level, mode) => [levelFilters.find(filter => filter.mode === mode)?.name,label(level)].filter(Boolean).join(' · '),
            resultAction(level, currentIds) {
                const group = groups.get(level);
                const browse = () => {
                    document.getElementById('ll-tools-close-flashcard')?.click();
                    go(level && group ? 'level' : 'home', level && group ? level : null);
                };
                const explore = {label: level ? t.browse + ' · ' + label(level) : t.allLevels, run: browse};
                if (!level || !group) return explore;
                let nextId;
                if (options.signedIn) {
                    nextId = summary && summary.levels[level] && summary.levels[level].next_category_id;
                } else {
                    const ids = Array.from(group.categoryIds);
                    const last = Math.max(...currentIds.map(id => ids.indexOf(Number(id))));
                    nextId = ids.slice(last + 1).find(id => {
                        const category = options.category(id);
                        return category?.learning_supported && category.count >= recommendedLearnMinimum;
                    });
                }
                if (!nextId) return explore;
                return {
                    label: t.continueLevel.replace(/%d/g,level),
                    run: () => options.launch(level,'learn',Number(nextId),ajax,browse)
                };
            },
            contentIds: () => state.view === 'level' ? Array.from(groups.get(state.level).contentIds) : [],
            allows: (type,id) => config.lessonsOnly || state.view === 'search' || (state.view === 'level' && inGroup(type,id)),
            pageLimit: () => state.limit,
            updateMore,
            input(value) {
                if (!value.trim()) {
                    if (state.view === 'search' && !focusSearchAfterBack) back(true);
                    return true;
                }
                if (state.view !== 'search') {
                    go('search',null,value);
                    return true;
                }
                state.query = value;
                writeState('replaceState');
                return false;
            },
            badges
        };
        if (!transcriptionOnly) window.addEventListener('popstate',event => {
            const previous = state;
            const restoreSearchFocus = focusSearchAfterBack;
            focusSearchAfterBack = false;
            state = readState(event.state);
            apply(false);
            if (typeof state.scroll === 'number') window.scrollTo(0,state.scroll);
            if (restoreSearchFocus) input?.focus({preventScroll:true});
            else if (previous.view === 'level' && state.view === 'home') {
                section.querySelector('[data-ll-focus-key="browse-' + previous.level + '"]')?.focus({preventScroll:true});
            } else if (state.view === 'search' && input) input.focus({preventScroll:true});
            else section.querySelector('[data-ll-level-focus], .ll-level-open')?.focus({preventScroll:true});
        });
        function resumeSummary() {
            if (credentialsExpired) { reloadExpiredPage(); return; }
            if (document.hidden || !options.signedIn || request || refreshTimer) return;
            if (refreshOnReturn || (dayResetAt && Date.now() >= dayResetAt) || Date.now() - lastSummaryRequestAt >= staleAfter) refresh();
        }
        document.addEventListener('visibilitychange',() => {
            if (document.hidden) {
                if (refreshTimer) {
                    window.clearTimeout(refreshTimer);
                    refreshTimer = 0;
                    refreshOnReturn = true;
                }
                retryUntil = 0;
            } else {
                resumeSummary();
                syncCompletions();
                syncDailyCompletion();
            }
        });
        window.addEventListener('pageshow',event => {
            if (event.persisted) {
                closeGameLoading();
                refreshOnReturn = true;
            }
            resumeSummary();
        });
        window.addEventListener('online',() => {
            if (fetchError) retryProgress();
        });
        // Keep the flat lesson grid, search, paging, and history under the regular catalog's control.
        if (transcriptionOnly) {
            if (transcriptionReview) refresh();
            return null;
        }
        $(document).on('lltools:flashcard-closed.llLevels',() => returnFromDailyGoal());
        if (!completionObserver && options.signedIn) window.addEventListener('scroll',() => {
            syncCompletions();
            syncDailyCompletion();
        },{passive:true});
        $(document).on('lltools:progress-updated.llLevels lltools:stars-saved.llLevels',() => {
            if (!document.body.classList.contains('ll-tools-flashcard-open')) refreshSoon();
        });
        $(document).on('lltools:offline-sync-state-changed.llLevels',() => {
            if (waitForStudySync && (!studySyncPending() || (!config.lessonsOnly && canRetryGoalSync()))) refreshSoon();
        });
        return instance;
    }

    window.LLWordsetLevels = {create};
})(jQuery);
