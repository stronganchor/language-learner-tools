(function (root, $) {
    'use strict';

    root.LLFlashcards = root.LLFlashcards || {};
    if (root.LLFlashcards.ProgressTracker) {
        return;
    }

    const MAX_QUEUE = 2500;
    const MAX_BATCH_SIZE = 200;
    const MIN_SYNC_RETRY_AFTER_MS = 50;
    const MAX_SYNC_RETRY_AFTER_MS = 60 * 60 * 1000;
    const MAX_ACTIVITY_SYNC_WAIT_MS = 5000;
    const GUEST_ACTIVITY_TIMEOUT_MS = 10000;
    const GUEST_ACTIVITY_RETRY_MS = 15000;
    const GUEST_ACTIVITY_DISABLED_RETRY_MS = 5 * 60 * 1000;
    const GUEST_ACTIVITY_MAX_RETRY_MS = 24 * 60 * 60 * 1000;
    const WP_PROGRESS_JOURNAL_PREFIX = 'lltools_wp_progress_journal_v1';
    const MODE_ORDER = ['learning', 'practice', 'listening', 'gender', 'self-check'];
    const ALLOWED_TYPES = {
        word_outcome: true,
        word_exposure: true,
        category_study: true,
        listening_activity: true,
        mode_session_complete: true
    };
    const MASTERED_STAGE_THRESHOLD = 5;
    const MASTERED_CLEAN_THRESHOLD = 3;
    const HARD_DIFFICULTY_THRESHOLD = 4;
    const DUE_INTERVALS_DAYS = {
        0: 0,
        1: 1,
        2: 2,
        3: 4,
        4: 7,
        5: 14,
        6: 30
    };

    let queue = [];
    let flushTimer = null;
    let flushTimerDueAtMs = 0;
    let flushTimerKind = '';
    let activityFlushWindowStartedAtMs = 0;
    let inFlight = false;
    let activeFlushPromise = null;
    let inFlightBatch = [];
    let flushRequestedWhileInFlight = false;
    let context = {
        mode: 'practice',
        wordsetId: 0,
        categoryIds: []
    };
    let localStoreCache = null;
    let localStoreKey = '';
    let unreadLocalStoreKey = '';
    let bufferedQueueWasTruncated = false;
    let bufferedStudyState = null;
    let localStoreWriteFailed = false;
    let sessionStoreCache = null;
    let sessionStoreKey = '';
    const restoredProgressJournalKeys = {};
    let progressJournalGeneration = 0;
    let wordPageDatabase = null;
    let wordReadback = null;
    let wordReadbackBusy = false;
    let pendingSessionSync = null;
    let pagedRemoteWords = {};
    let publishedWordReadbackId = '';
    let offlinePackIndex = null;
    let wordPageStorageFailed = false;
    let syncRetryNotBeforeMs = 0;
    let syncRetryFailureCode = '';
    let guestActivityDay = '';
    let guestActivityRetryAt = 0;
    let guestActivityInFlight = false;

    function toInt(value) {
        const parsed = parseInt(value, 10);
        return parsed > 0 ? parsed : 0;
    }

    function toIntList(list) {
        const seen = {};
        return (Array.isArray(list) ? list : [])
            .map(function (item) { return toInt(item); })
            .filter(function (id) {
                if (!id || seen[id]) { return false; }
                seen[id] = true;
                return true;
            });
    }

    function parseBool(value, fallback) {
        if (typeof value === 'boolean') { return value; }
        if (typeof value === 'number') { return value > 0; }
        if (typeof value === 'string') {
            const lowered = value.trim().toLowerCase();
            if (['1', 'true', 'yes', 'on'].indexOf(lowered) !== -1) { return true; }
            if (['0', 'false', 'no', 'off', ''].indexOf(lowered) !== -1) { return false; }
        }
        return !!fallback;
    }

    function sanitizeString(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value).trim();
    }

    function isPromptCardWord(word) {
        if (!word || typeof word !== 'object') {
            return false;
        }
        if (Object.prototype.hasOwnProperty.call(word, 'is_prompt_card')) {
            return parseBool(word.is_prompt_card, false);
        }
        return toInt(word.prompt_card_id || word.promptCardId) > 0;
    }

    function wordIdFromWord(word) {
        if (!word || typeof word !== 'object') {
            return 0;
        }
        const progressWordId = toInt(word.progress_word_id || word.progressWordId);
        if (progressWordId > 0) {
            return progressWordId;
        }
        if (isPromptCardWord(word)) {
            return 0;
        }
        return toInt(word.id);
    }

    function promptCardIdFromWord(word) {
        if (!word || typeof word !== 'object') {
            return 0;
        }
        const explicit = toInt(word.prompt_card_id || word.promptCardId);
        if (explicit > 0) {
            return explicit;
        }
        return isPromptCardWord(word) ? toInt(word.id) : 0;
    }

    function resolvePromptCardId(rawEntry, word, payload) {
        const entry = (rawEntry && typeof rawEntry === 'object') ? rawEntry : {};
        const data = (payload && typeof payload === 'object') ? payload : {};
        return toInt(
            entry.prompt_card_id
            || entry.promptCardId
            || data.prompt_card_id
            || data.promptCardId
            || promptCardIdFromWord(word)
        );
    }

    function normalizeMode(mode) {
        let value = sanitizeString(mode).toLowerCase();
        if (value === 'self_check') {
            value = 'self-check';
        }
        return MODE_ORDER.indexOf(value) !== -1 ? value : 'practice';
    }

    function buildId(prefix) {
        const ts = Date.now().toString(36);
        const rand = Math.random().toString(36).slice(2, 10);
        return String(prefix || 'llp') + '-' + ts + '-' + rand;
    }

    function cloneValue(value) {
        if (!value || typeof value !== 'object') {
            return value;
        }
        try {
            return JSON.parse(JSON.stringify(value));
        } catch (_) {
            return value;
        }
    }

    function parseTimestampMs(raw, fallbackMs) {
        if (typeof raw === 'number' && isFinite(raw) && raw > 0) {
            return raw;
        }
        if (typeof raw === 'string') {
            const text = raw.trim();
            if (text !== '') {
                if (/^\d+$/.test(text)) {
                    const numeric = parseInt(text, 10);
                    if (numeric > 0) {
                        return numeric;
                    }
                }
                const parsed = Date.parse(text);
                if (isFinite(parsed) && parsed > 0) {
                    return parsed;
                }
            }
        }
        return Math.max(1, parseInt(fallbackMs, 10) || Date.now());
    }

    function isoFromMs(ms) {
        try {
            return new Date(parseTimestampMs(ms, Date.now())).toISOString();
        } catch (_) {
            return '';
        }
    }

    function mysqlUtcFromMs(ms) {
        const iso = isoFromMs(ms);
        return iso ? iso.slice(0, 19).replace('T', ' ') : '';
    }

    function getFlashData() {
        return (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
    }

    function getStudyData() {
        return (root.llToolsStudyData && typeof root.llToolsStudyData === 'object')
            ? root.llToolsStudyData
            : {};
    }

    function getRuntimeMode() {
        const flash = getFlashData();
        return sanitizeString(flash.runtimeMode || flash.runtime_mode || 'wp').toLowerCase();
    }

    function isOfflineRuntime() {
        return getRuntimeMode() === 'offline';
    }

    function canPersistLocally() {
        return isOfflineRuntime() && 'localStorage' in root;
    }

    function getProgressStorageScope() {
        const flash = getFlashData();
        const scope = sanitizeString(flash.progressStorageScope || flash.progress_storage_scope).toLowerCase();
        return /^[a-f0-9]{32}$/.test(scope) ? scope : '';
    }

    function getAjaxUrl() {
        const flash = getFlashData();
        const study = getStudyData();
        return sanitizeString(flash.ajaxurl || study.ajaxUrl || '');
    }

    function getNonce() {
        const flash = getFlashData();
        const study = getStudyData();
        return sanitizeString(flash.userStudyNonce || study.nonce || '');
    }

    function getSyncRequestTimeoutMs() {
        const flash = getFlashData();
        const study = getStudyData();
        const parsed = parseInt(
            flash.progressSyncTimeoutMs
            || flash.progress_sync_timeout_ms
            || study.progressSyncTimeoutMs
            || study.progress_sync_timeout_ms,
            10
        );
        return Math.max(250, Math.min(120000, parsed || 60000));
    }

    function clampSyncRetryDelayMs(rawMilliseconds, maximumMs = MAX_SYNC_RETRY_AFTER_MS) {
        const parsed = Number(rawMilliseconds);
        if (!isFinite(parsed) || parsed <= 0) {
            return 0;
        }
        return Math.max(
            MIN_SYNC_RETRY_AFTER_MS,
            Math.min(maximumMs, Math.ceil(parsed))
        );
    }

    function retryAfterHeaderDelayMs(rawHeader, maximumMs) {
        const value = sanitizeString(rawHeader);
        if (!value) {
            return 0;
        }

        const seconds = Number(value);
        if (isFinite(seconds) && seconds > 0) {
            return clampSyncRetryDelayMs(seconds * 1000, maximumMs);
        }

        const retryAt = Date.parse(value);
        if (!isFinite(retryAt) || retryAt <= Date.now()) {
            return 0;
        }
        return clampSyncRetryDelayMs(retryAt - Date.now(), maximumMs);
    }

    function progressSyncFailureResponse(jqXHR, responseOverride) {
        const request = jqXHR && typeof jqXHR === 'object' ? jqXHR : {};
        let response = responseOverride && typeof responseOverride === 'object'
            ? responseOverride
            : request.responseJSON;
        if ((!response || typeof response !== 'object') && sanitizeString(request.responseText)) {
            try {
                response = JSON.parse(request.responseText);
            } catch (_) {
                response = null;
            }
        }

        const data = response && response.data && typeof response.data === 'object'
            ? response.data
            : {};
        const code = sanitizeString(data.code || (response && response.code) || '');
        const message = sanitizeString(data.message || (response && response.message) || '');
        const status = Math.max(0, parseInt(request.status, 10) || 0);
        const retryAfterMilliseconds = clampSyncRetryDelayMs(data.retry_after_ms);
        const retryAfterSeconds = clampSyncRetryDelayMs(Number(data.retry_after) * 1000);
        let retryAfterHeader = 0;
        if (typeof request.getResponseHeader === 'function') {
            try {
                retryAfterHeader = retryAfterHeaderDelayMs(request.getResponseHeader('Retry-After'));
            } catch (_) {
                retryAfterHeader = 0;
            }
        }

        const retryAfterMs = Math.max(retryAfterMilliseconds, retryAfterSeconds, retryAfterHeader);
        const knownProgressFailure = [
            'progress_schema_unavailable',
            'progress_transactional_engine_unavailable',
            'rate_limited'
        ].indexOf(code) !== -1;
        const typedRetry = parseBool(data.retryable, false)
            || knownProgressFailure
            || status === 429;
        const headerBackoff = retryAfterHeader > 0 && (status === 429 || status === 503);

        if (retryAfterMs <= 0 || (!typedRetry && !headerBackoff)) {
            return { retryAfterMs: 0, code: code, message: message, retryable: false };
        }

        return {
            retryAfterMs: retryAfterMs,
            code: code || (status === 429 ? 'rate_limited' : 'request_retryable'),
            message: message,
            retryable: true
        };
    }

    function getSyncRetryAfterMs() {
        const remaining = Math.ceil(syncRetryNotBeforeMs - Date.now());
        if (remaining > 0) {
            return remaining;
        }
        syncRetryNotBeforeMs = 0;
        syncRetryFailureCode = '';
        return 0;
    }

    function restoreSyncRetryBackoff(rawNotBeforeMs, rawFailureCode) {
        const now = Date.now();
        const notBeforeMs = Number(rawNotBeforeMs);
        if (!isFinite(notBeforeMs) || notBeforeMs <= now) {
            syncRetryNotBeforeMs = 0;
            syncRetryFailureCode = '';
            return 0;
        }

        const remaining = clampSyncRetryDelayMs(notBeforeMs - now);
        if (remaining <= 0) {
            syncRetryNotBeforeMs = 0;
            syncRetryFailureCode = '';
            return 0;
        }

        syncRetryNotBeforeMs = now + remaining;
        syncRetryFailureCode = sanitizeString(rawFailureCode).slice(0, 128) || 'request_retryable';
        return remaining;
    }

    function clearScheduledFlushTimer() {
        if (flushTimer) {
            clearTimeout(flushTimer);
        }
        flushTimer = null;
        flushTimerDueAtMs = 0;
        flushTimerKind = '';
        activityFlushWindowStartedAtMs = 0;
    }

    function resetSyncRetryBackoff(clearScheduledFlush) {
        syncRetryNotBeforeMs = 0;
        syncRetryFailureCode = '';
        if (clearScheduledFlush) {
            clearScheduledFlushTimer();
        }
    }

    function applySyncRetryBackoff(retryFailure) {
        const failure = retryFailure && typeof retryFailure === 'object' ? retryFailure : {};
        const retryAfterMs = clampSyncRetryDelayMs(failure.retryAfterMs);
        if (!failure.retryable || retryAfterMs <= 0) {
            return 0;
        }

        syncRetryNotBeforeMs = Math.max(syncRetryNotBeforeMs, Date.now() + retryAfterMs);
        syncRetryFailureCode = sanitizeString(failure.code || syncRetryFailureCode || 'request_retryable').slice(0, 128);
        // A normal activity debounce may already be pending. Replace it with
        // the server-owned retry deadline so it cannot post too early or push
        // the retry later as more activity is journaled.
        clearScheduledFlushTimer();
        const remaining = getSyncRetryAfterMs();
        savePendingEvents();
        if (remaining > 0 && queue.length) {
            scheduleFlush(remaining);
        }
        return remaining;
    }

    function isUserLoggedIn() {
        const flash = getFlashData();
        if (typeof flash.isUserLoggedIn !== 'undefined') {
            return parseBool(flash.isUserLoggedIn, false);
        }
        return !!getNonce();
    }

    function getOfflineSyncConfig() {
        const flash = getFlashData();
        const cfg = (flash.offlineSync && typeof flash.offlineSync === 'object') ? flash.offlineSync : {};
        return {
            enabled: parseBool(cfg.enabled, false),
            ajaxUrl: sanitizeString(cfg.ajaxUrl || cfg.ajaxurl || ''),
            loginAction: sanitizeString(cfg.loginAction || ''),
            logoutAction: sanitizeString(cfg.logoutAction || ''),
            syncAction: sanitizeString(cfg.syncAction || '')
        };
    }

    function emitDocumentEvent(name, payload) {
        if (!name) {
            return;
        }
        try {
            if ($ && typeof $.fn !== 'undefined' && typeof document !== 'undefined') {
                $(document).trigger(name, [payload]);
            }
        } catch (_) {
            // Ignore event dispatch failures.
        }
    }

    function getWordsetStorageSuffix() {
        const flash = getFlashData();
        const userState = (flash.userStudyState && typeof flash.userStudyState === 'object') ? flash.userStudyState : {};
        const wordsetId = toInt(userState.wordset_id || flash.genderWordsetId || (Array.isArray(flash.wordsetIds) ? flash.wordsetIds[0] : 0));
        if (wordsetId > 0) {
            return 'wordset:' + String(wordsetId);
        }
        const slug = sanitizeString(flash.wordset || '').toLowerCase();
        return slug ? ('slug:' + slug) : 'default';
    }

    function deduplicatePendingEvents(events) {
        const seen = {};
        const deduplicated = [];
        (Array.isArray(events) ? events : []).some(function (event) {
            const eventId = sanitizeString(event && event.event_uuid);
            if (!eventId || seen[eventId]) {
                return false;
            }
            seen[eventId] = true;
            deduplicated.push(event);
            return deduplicated.length >= MAX_QUEUE;
        });
        return deduplicated;
    }

    function getPendingEventsSnapshot(wordsetId) {
        const targetWordsetId = toInt(wordsetId);
        const pending = deduplicatePendingEvents(inFlightBatch.concat(queue));
        if (!targetWordsetId) {
            return pending;
        }
        return pending.filter(function (event) {
            return toInt(event && event.wordset_id) === targetWordsetId;
        });
    }

    function getPendingWordOutcomeIds(wordsetId, mode, sinceMs) {
        const ids = new Set();
        getPendingEventsSnapshot(wordsetId).forEach(function (event) {
            if (event.event_type === 'word_outcome' && event.mode === mode
                && event.client_created_at_ms >= sinceMs && event.word_id > 0) {
                ids.add(event.word_id);
            }
        });
        return Array.from(ids);
    }

    function hasPendingWordsetSync(wordsetId, options) {
        const target = toInt(wordsetId);
        if (!target) return false;

        const matchesWordset = event => toInt(event && event.wordset_id) === target;
        return inFlightBatch.some(matchesWordset)
            || (queue.some(matchesWordset) && (options?.includeDeferred === true
                || ((inFlight || !!flushTimer) && canSyncNow() && !getSyncRetryAfterMs())));
    }

    function getWpProgressJournalDescriptor() {
        if (isOfflineRuntime() || !isUserLoggedIn()) {
            return null;
        }
        const scope = getProgressStorageScope();
        const wordsetId = resolveWordsetId(0);
        if (!scope || !wordsetId) {
            return null;
        }
        return {
            key: WP_PROGRESS_JOURNAL_PREFIX + '::user:' + scope + '::wordset:' + String(wordsetId),
            wordsetId: wordsetId
        };
    }

    function saveWpProgressJournal(journalDescriptor) {
        const descriptor = journalDescriptor || getWpProgressJournalDescriptor();
        if (!descriptor) {
            return false;
        }
        try {
            const storage = root.sessionStorage;
            if (!storage) {
                return false;
            }
            const events = getPendingEventsSnapshot(descriptor.wordsetId);
            if (!events.length) {
                storage.removeItem(descriptor.key);
                return true;
            }
            const retryAfterMs = getSyncRetryAfterMs();
            const snapshot = {
                version: 1,
                events: events
            };
            if (retryAfterMs > 0) {
                snapshot.sync_retry_not_before_ms = syncRetryNotBeforeMs;
                snapshot.sync_retry_failure_code = syncRetryFailureCode;
            }
            storage.setItem(descriptor.key, JSON.stringify(snapshot));
            return true;
        } catch (_) {
            return false;
        }
    }

    function restoreWpProgressJournal() {
        const descriptor = getWpProgressJournalDescriptor();
        if (!descriptor || restoredProgressJournalKeys[descriptor.key]) {
            return 0;
        }

        let raw = '';
        try {
            const storage = root.sessionStorage;
            if (!storage) {
                return 0;
            }
            raw = storage.getItem(descriptor.key) || '';
            restoredProgressJournalKeys[descriptor.key] = true;
        } catch (_) {
            return 0;
        }
        if (!raw) {
            return 0;
        }

        let decoded = null;
        try {
            decoded = JSON.parse(raw);
        } catch (_) {
            // Preserve any current in-memory events if the old snapshot is
            // malformed; an empty queue still removes the unusable journal.
            saveWpProgressJournal(descriptor);
            return 0;
        }
        const storedEvents = decoded && Array.isArray(decoded.events) ? decoded.events : [];
        const restored = storedEvents.map(function (storedEvent) {
            const originalEventId = sanitizeString(storedEvent && storedEvent.event_uuid);
            if (!originalEventId) {
                return null;
            }
            const normalized = normalizeEvent(storedEvent);
            if (!normalized || normalized.event_uuid !== originalEventId) {
                return null;
            }
            return normalized;
        }).filter(function (event) {
            return !!event && toInt(event.wordset_id) === descriptor.wordsetId;
        });
        if (!restored.length) {
            saveWpProgressJournal();
            return 0;
        }
        const restoredRetryAfterMs = restoreSyncRetryBackoff(
            decoded.sync_retry_not_before_ms,
            decoded.sync_retry_failure_code
        );
        queue = deduplicatePendingEvents(restored.concat(queue));
        if (canSyncNow()) {
            scheduleFlush(restoredRetryAfterMs || 80);
        }
        return restored.length;
    }

    function journalDescriptorKey(descriptor) {
        return descriptor && descriptor.key ? descriptor.key : '';
    }

    function handleProgressJournalTransition(previousDescriptor) {
        const nextDescriptor = getWpProgressJournalDescriptor();
        const previousKey = journalDescriptorKey(previousDescriptor);
        const nextKey = journalDescriptorKey(nextDescriptor);
        if (previousKey === nextKey) {
            restoreWpProgressJournal();
            return;
        }

        // Never carry one user's or wordset's in-memory events into another
        // journal. An active old request may still finish, but its UUIDs remain
        // recoverable only through the previous scoped journal.
        if (previousDescriptor) {
            saveWpProgressJournal(previousDescriptor);
            delete restoredProgressJournalKeys[previousKey];
        }
        resetSyncRetryBackoff(true);
        progressJournalGeneration += 1;
        queue = [];
        inFlightBatch = [];
        restoreWpProgressJournal();
    }

    function savePendingEvents() {
        saveLocalStore();
        saveWpProgressJournal();
    }

    function getLocalStore() {
        if (!canPersistLocally()) {
            return null;
        }
        const key = unreadLocalStoreKey || 'lltools_offline_progress_v2::' + getWordsetStorageSuffix();
        if (localStoreCache && localStoreKey === key) {
            return localStoreCache;
        }
        let decoded;
        try {
            const raw = root.localStorage.getItem(key);
            decoded = raw === null ? {} : JSON.parse(raw);
            if (!decoded || typeof decoded !== 'object' || Array.isArray(decoded)) {
                throw new Error('Invalid offline progress snapshot');
            }
        } catch (_) {
            // A failed read is not an empty store. Keep pending activity in
            // memory and never replace the durable snapshot or its identity.
            unreadLocalStoreKey = key;
            return null;
        }
        const initialLoad = !localStoreCache;
        const recoveredRead = unreadLocalStoreKey !== '';
        unreadLocalStoreKey = '';
        localStoreKey = key;
        localStoreWriteFailed = false;
        const store = {
            device_id: sanitizeString(decoded.device_id) || buildId('ll-device'),
            profile_id: sanitizeString(decoded.profile_id) || buildId('ll-profile'),
            queue: [],
            words: (decoded.words && typeof decoded.words === 'object') ? decoded.words : {},
            prompt_cards: (decoded.prompt_cards && typeof decoded.prompt_cards === 'object') ? decoded.prompt_cards : {},
            study_state: (decoded.study_state && typeof decoded.study_state === 'object') ? decoded.study_state : {},
            last_synced_at: sanitizeString(decoded.last_synced_at),
            last_sync_error: sanitizeString(decoded.last_sync_error),
            queue_was_truncated: decoded.queue_was_truncated === true
                || (Array.isArray(decoded.queue) && decoded.queue.length > MAX_QUEUE),
            sync_retry_not_before_ms: 0,
            sync_retry_failure_code: ''
        };
        localStoreCache = store;
        const retainedStudyState = recoveredRead && bufferedStudyState;
        if (retainedStudyState) {
            store.study_state = bufferedStudyState;
            bufferedStudyState = null;
        }
        if (!initialLoad) {
            if (retainedStudyState) saveLocalStore(store);
            return store;
        }

        const storedEvents = Array.isArray(decoded.queue) ? decoded.queue.slice(-MAX_QUEUE) : [];
        const restored = deduplicatePendingEvents(storedEvents.map(function (storedEvent) {
            const originalEventId = sanitizeString(storedEvent && storedEvent.event_uuid);
            const event = originalEventId ? normalizeEvent(storedEvent, store) : null;
            if (event) event.local_sync_attempted = storedEvent.local_sync_attempted !== false;
            return event && event.event_uuid === originalEventId ? event : null;
        }).filter(Boolean));
        const restoredIds = new Set(restored.map(event => event.event_uuid));
        const buffered = recoveredRead ? queue.filter(event => !restoredIds.has(event.event_uuid)) : [];
        if (recoveredRead) {
            for (const event of buffered) {
                event.device_id = store.device_id;
                event.profile_id = store.profile_id;
            }
            const availableSlots = Math.max(0, MAX_QUEUE - inFlightBatch.length);
            const merged = restored.concat(buffered);
            store.queue_was_truncated ||= bufferedQueueWasTruncated || merged.length > availableSlots;
            queue = merged.slice(Math.max(0, merged.length - availableSlots));
            applyEventsToLocalProgress(buffered, store);
            bufferedQueueWasTruncated = false;
        } else {
            queue = restored;
        }
        const retryAfterMs = restoreSyncRetryBackoff(decoded.sync_retry_not_before_ms, decoded.sync_retry_failure_code);
        if (buffered.length || retainedStudyState || (recoveredRead && store.queue_was_truncated)) {
            saveLocalStore(store);
        }
        if (queue.length && (buffered.length || Number(decoded.sync_retry_not_before_ms) > 0) && canSyncNow()) {
            scheduleFlush(retryAfterMs || 80);
        }
        return store;
    }

    function saveLocalStore(loadedStore) {
        if (!canPersistLocally()) {
            return;
        }
        const store = loadedStore || getLocalStore();
        if (!store) {
            return;
        }
        store.queue = getPendingEventsSnapshot();
        const retryAfterMs = getSyncRetryAfterMs();
        store.sync_retry_not_before_ms = retryAfterMs > 0 ? syncRetryNotBeforeMs : 0;
        store.sync_retry_failure_code = retryAfterMs > 0 ? syncRetryFailureCode : '';
        const failedBefore = localStoreWriteFailed;
        try {
            root.localStorage.setItem(localStoreKey, JSON.stringify(store));
            localStoreWriteFailed = false;
        } catch (_) {
            localStoreWriteFailed = true;
        }
        if (localStoreWriteFailed !== failedBefore) {
            emitSyncStateChanged();
        }
    }

    function getSessionStore() {
        if (!canPersistLocally()) {
            return null;
        }
        const key = 'lltools_offline_sync_session_v1::' + getWordsetStorageSuffix();
        if (sessionStoreCache && sessionStoreKey === key) {
            return sessionStoreCache;
        }
        try {
            const raw = root.localStorage.getItem(key);
            const decoded = raw === null ? {} : JSON.parse(raw);
            if (!decoded || typeof decoded !== 'object' || Array.isArray(decoded)) return null;
            sessionStoreCache = decoded;
            sessionStoreKey = key;
        } catch (_) {
            return null;
        }
        return sessionStoreCache;
    }

    function saveSessionStore() {
        const store = getSessionStore();
        if (!store) {
            return;
        }
        try {
            root.localStorage.setItem(sessionStoreKey, JSON.stringify(store));
        } catch (_) {
            // Ignore storage failures.
        }
    }

    function normalizeStudyState(rawState) {
        const flash = getFlashData();
        const flashState = (flash.userStudyState && typeof flash.userStudyState === 'object') ? flash.userStudyState : {};
        const state = (rawState && typeof rawState === 'object') ? rawState : {};
        return {
            wordset_id: resolveWordsetId(state.wordset_id || state.wordsetId || flashState.wordset_id),
            category_ids: toIntList(state.category_ids || state.categoryIds || flashState.category_ids || []),
            starred_word_ids: toIntList(state.starred_word_ids || state.starredWordIds || flashState.starred_word_ids || []),
            star_mode: 'normal',
            fast_transitions: parseBool(
                typeof state.fast_transitions !== 'undefined' ? state.fast_transitions : state.fastTransitions,
                parseBool(flashState.fast_transitions, false)
            )
        };
    }

    function applyStoredStudyStateToRuntime(studyState) {
        const normalized = normalizeStudyState(studyState);
        const flash = getFlashData();
        flash.userStudyState = Object.assign({}, flash.userStudyState || {}, normalized);
        flash.starredWordIds = normalized.starred_word_ids.slice();
        flash.starred_word_ids = normalized.starred_word_ids.slice();
        flash.starMode = 'normal';
        flash.star_mode = 'normal';
        flash.fastTransitions = !!normalized.fast_transitions;
        flash.fast_transitions = !!normalized.fast_transitions;
        if (root.llToolsStudyPrefs && typeof root.llToolsStudyPrefs === 'object') {
            root.llToolsStudyPrefs.starredWordIds = normalized.starred_word_ids.slice();
            root.llToolsStudyPrefs.starred_word_ids = normalized.starred_word_ids.slice();
            root.llToolsStudyPrefs.starMode = 'normal';
            root.llToolsStudyPrefs.star_mode = 'normal';
            root.llToolsStudyPrefs.fastTransitions = !!normalized.fast_transitions;
            root.llToolsStudyPrefs.fast_transitions = !!normalized.fast_transitions;
        }
        return normalized;
    }

    function saveStudyState(rawState, options) {
        const store = getLocalStore();
        const normalized = normalizeStudyState(rawState);
        if (store) {
            store.study_state = cloneValue(normalized);
            saveLocalStore();
        } else if (unreadLocalStoreKey) {
            bufferedStudyState = normalized;
        }
        const opts = (options && typeof options === 'object') ? options : {};
        if (!opts.skipRuntimeUpdate) {
            applyStoredStudyStateToRuntime(normalized);
        }
        return cloneValue(normalized);
    }

    function getStoredStudyState() {
        const store = getLocalStore();
        if (store && store.study_state && typeof store.study_state === 'object') {
            return cloneValue(normalizeStudyState(store.study_state));
        }
        return bufferedStudyState ? cloneValue(bufferedStudyState) : {};
    }

    function emitSyncStateChanged() {
        emitDocumentEvent('lltools:offline-sync-state-changed', getSyncState());
    }

    function resetOfflineSyncContext(token) {
        // An older session may still own a write or a paged read. Only the
        // newest login can request a follow-up, even when the journal is empty.
        pendingSessionSync?.release?.(false);
        pendingSessionSync = token && (inFlight || wordReadbackBusy) ? { token } : null;
        clearPublishedWordReadback();
        wordReadback = null;
        wordPageStorageFailed = false;
        resetSyncRetryBackoff(true);
        savePendingEvents();
    }

    function releasePendingSessionSync() {
        if (!pendingSessionSync || inFlight || wordReadbackBusy) return;
        pendingSessionSync.release?.(true);
        pendingSessionSync = null;
    }

    function setOfflineSyncSession(rawSession) {
        const session = (rawSession && typeof rawSession === 'object') ? rawSession : {};
        const store = getSessionStore();
        if (!store) {
            return {};
        }
        const previousToken = sanitizeString(store.auth_token || '');
        store.auth_token = sanitizeString(session.auth_token || session.authToken || session.token || '');
        store.expires_at = sanitizeString(session.expires_at || session.expiresAt || '');
        store.user = (session.user && typeof session.user === 'object') ? cloneValue(session.user) : {};
        if (store.auth_token !== previousToken) {
            resetOfflineSyncContext(store.auth_token);
        }
        saveSessionStore();
        emitDocumentEvent('lltools:offline-auth-context-updated', getSyncState());
        emitSyncStateChanged();
        return cloneValue(store);
    }

    function clearOfflineSyncSession() {
        const store = getSessionStore();
        if (!store) {
            return;
        }
        const hadToken = !!sanitizeString(store.auth_token || '');
        store.auth_token = '';
        store.expires_at = '';
        store.user = {};
        if (hadToken) {
            resetOfflineSyncContext('');
        }
        saveSessionStore();
        emitDocumentEvent('lltools:offline-auth-context-updated', getSyncState());
        emitSyncStateChanged();
    }

    function getOfflineSyncSession() {
        const store = getSessionStore();
        return store ? cloneValue(store) : {};
    }

    function hasOfflineSyncSession() {
        const session = getOfflineSyncSession();
        return !!sanitizeString(session.auth_token || '');
    }

    function categoryNameToId(name, requireUnique = false) {
        const target = sanitizeString(name);
        if (!target) {
            return 0;
        }
        const categories = Array.isArray(getFlashData().categories) ? getFlashData().categories : [];
        const lowered = target.toLowerCase();
        let matchedId = 0;
        for (let i = 0; i < categories.length; i += 1) {
            const category = categories[i] || {};
            const catName = sanitizeString(category.name).toLowerCase();
            const catSlug = sanitizeString(category.slug).toLowerCase();
            if ((catName && catName === lowered) || (catSlug && catSlug === lowered)) {
                const id = toInt(category.id);
                if (!requireUnique) return id;
                if (matchedId && matchedId !== id) return 0;
                matchedId = id;
            }
        }
        return matchedId;
    }

    function categoryIdForWord(word) {
        if (!word || typeof word !== 'object') {
            return 0;
        }
        const explicit = toInt(word.category_id || word.categoryId);
        if (explicit > 0) {
            return explicit;
        }
        const byName = categoryNameToId(word.__categoryName || word.category_name || word.categoryName || '');
        if (byName > 0) {
            return byName;
        }
        const allCategories = Array.isArray(word.all_categories) ? word.all_categories : [];
        return allCategories.length ? categoryNameToId(allCategories[0]) : 0;
    }

    function resolveWordsetId(raw) {
        const explicit = toInt(raw);
        if (explicit > 0) {
            return explicit;
        }
        const active = toInt(context.wordsetId);
        if (active > 0) {
            return active;
        }
        const flash = getFlashData();
        const userState = flash.userStudyState || {};
        const fromState = toInt(userState.wordset_id);
        if (fromState > 0) {
            return fromState;
        }
        const ids = toIntList(flash.wordsetIds || []);
        return ids.length ? ids[0] : 0;
    }

    function resolveCategoryIds(raw) {
        const explicit = toIntList(raw);
        if (explicit.length) {
            return explicit;
        }
        if (context.categoryIds.length) {
            return context.categoryIds.slice();
        }
        const flash = getFlashData();
        const userState = flash.userStudyState || {};
        return toIntList(userState.category_ids || []);
    }

    function normalizeRecordingTypes(values) {
        const seen = {};
        return (Array.isArray(values) ? values : []).map(function (value) {
            return sanitizeString(value).toLowerCase().replace(/[\s_]+/g, '-').replace(/[^a-z0-9-]/g, '');
        }).filter(function (value) {
            if (!value || seen[value]) {
                return false;
            }
            seen[value] = true;
            return true;
        });
    }

    function progressModeColumn(mode) {
        const normalized = normalizeMode(mode);
        if (normalized === 'learning') { return 'coverage_learning'; }
        if (normalized === 'practice') { return 'coverage_practice'; }
        if (normalized === 'listening') { return 'coverage_listening'; }
        if (normalized === 'gender') { return 'coverage_gender'; }
        if (normalized === 'self-check') { return 'coverage_self_check'; }
        return 'coverage_practice';
    }

    function getDueAtForStage(stage, baseMs) {
        const clamped = Math.max(0, Math.min(6, parseInt(stage, 10) || 0));
        const days = parseInt(DUE_INTERVALS_DAYS[clamped], 10) || 0;
        const base = parseTimestampMs(baseMs, Date.now());
        if (days <= 0) {
            return mysqlUtcFromMs(base + (12 * 60 * 60 * 1000));
        }
        return mysqlUtcFromMs(base + (days * 24 * 60 * 60 * 1000));
    }

    function pendingEventUuids() {
        return new Set(queue.concat(inFlightBatch).map(event => event.event_uuid));
    }

    function getLocalRow(wordId, pendingUuids) {
        const store = getLocalStore();
        if (!store) {
            return null;
        }
        const wid = toInt(wordId);
        const local = store.words[String(wid)];
        const remote = pagedRemoteWords[String(wid)];
        if (!local || !remote) return local || remote || null;
        const localTime = parseTimestampMs(local.updated_at || local.last_seen_at, 0);
        const remoteTime = parseTimestampMs(remote.updated_at || remote.last_seen_at, 0);
        // WordPress timestamps have second precision. An incremental server
        // acknowledgement can supersede the published snapshot in that same
        // second. It must yield to the next complete readback, even on reload.
        const id = local.local_event_uuid;
        const pending = id && (pendingUuids ? pendingUuids.has(id)
            : queue.some(event => event.event_uuid === id) || inFlightBatch.some(event => event.event_uuid === id));
        if (pending && local.paged_base_updated_at === remoteTime) return local;
        const acknowledgedLater = publishedWordReadbackId && local.confirmed_after_snapshot === publishedWordReadbackId;
        return localTime === remoteTime ? (pending || acknowledgedLater ? local : remote) : (localTime > remoteTime ? local : remote);
    }

    function getLocalPromptCardRow(promptCardId) {
        const store = getLocalStore();
        if (!store) {
            return null;
        }
        const cardId = toInt(promptCardId);
        if (!cardId || !store.prompt_cards || typeof store.prompt_cards[String(cardId)] !== 'object') {
            return null;
        }
        return store.prompt_cards[String(cardId)];
    }

    function isStudied(row) {
        if (!row || typeof row !== 'object') {
            return false;
        }
        return (parseInt(row.total_coverage, 10) || 0) > 0
            || (parseInt(row.correct_clean, 10) || 0) > 0
            || (parseInt(row.correct_after_retry, 10) || 0) > 0
            || (parseInt(row.incorrect, 10) || 0) > 0;
    }

    function meetsMastery(row) {
        if (!isStudied(row)) {
            return false;
        }
        if ((parseInt(row.stage, 10) || 0) < MASTERED_STAGE_THRESHOLD) {
            return false;
        }
        const required = normalizeRecordingTypes(row.practice_required_recording_types || []);
        const correct = normalizeRecordingTypes(row.practice_correct_recording_types || []);
        if (required.length) {
            const missing = required.filter(function (type) {
                return correct.indexOf(type) === -1;
            });
            if (missing.length) {
                return false;
            }
        }
        return (parseInt(row.correct_clean, 10) || 0) >= MASTERED_CLEAN_THRESHOLD;
    }

    function hasMasteryUnlock(row) {
        return parseBool(row.mastery_unlocked, false) || meetsMastery(row);
    }

    function difficultyScore(row) {
        if (!isStudied(row)) {
            return -1000;
        }
        const incorrect = Math.max(0, parseInt(row.incorrect, 10) || 0);
        const lapses = Math.max(0, parseInt(row.lapse_count, 10) || 0);
        const clean = Math.max(0, parseInt(row.correct_clean, 10) || 0);
        const retry = Math.max(0, parseInt(row.correct_after_retry, 10) || 0);
        const stage = Math.max(0, parseInt(row.stage, 10) || 0);
        const streak = Math.max(0, parseInt(row.current_correct_streak, 10) || 0);
        const score = (incorrect * 3)
            + (lapses * 2)
            + Math.max(0, 2 - stage)
            - Math.min(4, clean)
            - Math.min(2, retry)
            - Math.min(4, Math.floor((streak * (streak + 1)) / 2));
        return parseBool(row.mastery_unlocked, false) && incorrect > 0 && streak < 2
            ? Math.max(score, HARD_DIFFICULTY_THRESHOLD)
            : score;
    }

    function getStatus(row) {
        if (!isStudied(row)) {
            return 'new';
        }
        if (hasMasteryUnlock(row)) {
            return 'mastered';
        }
        return 'studied';
    }

    function applyRowToWord(word, row) {
        if (!word || typeof word !== 'object' || !row || typeof row !== 'object') {
            return;
        }
        word.practice_required_recording_types = normalizeRecordingTypes(row.practice_required_recording_types || []);
        word.practice_correct_recording_types = normalizeRecordingTypes(row.practice_correct_recording_types || []);
        word.practice_exposure_count = Math.max(0, parseInt(row.coverage_practice, 10) || 0);
        word.progress_total_coverage = Math.max(0, parseInt(row.total_coverage, 10) || 0);
        word.progress_stage = Math.max(0, parseInt(row.stage, 10) || 0);
        word.progress_last_mode = sanitizeString(row.last_mode || 'practice');
        word.progress_last_seen_at = sanitizeString(row.last_seen_at || '');
        word.progress_status = getStatus(row);
        word.status = word.progress_status;
        word.difficulty_score = Math.max(0, difficultyScore(row));
        if (row.gender_progress && typeof row.gender_progress === 'object' && (row.reset_progress || Object.keys(row.gender_progress).length)) {
            word.gender_progress = cloneValue(row.gender_progress);
        }
    }

    function applyPromptCardRowToWord(word, row) {
        if (!word || typeof word !== 'object' || !row || typeof row !== 'object') {
            return;
        }
        const clean = Math.max(0, parseInt(row.correct_clean, 10) || 0);
        const retry = Math.max(0, parseInt(row.correct_after_retry, 10) || 0);
        const incorrect = Math.max(0, parseInt(row.incorrect, 10) || 0);
        const exposure = Math.max(0, parseInt(row.exposure_total, 10) || 0);
        let status = 'new';
        if (parseBool(row.mastery_unlocked, false) || clean >= MASTERED_CLEAN_THRESHOLD) {
            status = 'mastered';
        } else if (exposure > 0 || clean > 0 || retry > 0 || incorrect > 0) {
            status = 'studied';
        }
        word.prompt_card_progress = cloneValue(row);
        word.prompt_card_progress_status = status;
    }

    // Exported card identities are fixed. Index the pack once so an answer,
    // its acknowledgement and an incremental sync touch only the affected
    // cards, including every prompt linked to the same progress word.
    function getOfflinePackIndex() {
        const categories = Object.values(getFlashData().offlineCategoryData || {}).filter(Array.isArray);
        const cached = offlinePackIndex;
        if (cached && cached.categories.length === categories.length && categories.every((cards, i) =>
            cached.categories[i] === cards && cached.sizes[i] === cards.length)) return cached;

        const words = new Map();
        const prompts = new Map();
        function add(index, id, card) {
            if (!id) return;
            const entries = index.get(id);
            if (entries) entries.push(card);
            else index.set(id, [card]);
        }
        for (const cards of categories) {
            for (const card of cards) {
                add(words, wordIdFromWord(card), card);
                add(prompts, promptCardIdFromWord(card), card);
            }
        }
        offlinePackIndex = {
            categories, sizes: categories.map(cards => cards.length),
            words, prompts, wordIds: Array.from(words.keys())
        };
        return offlinePackIndex;
    }

    function updateLoadedProgress(wordRows, promptRows) {
        const pack = getOfflinePackIndex();
        wordRows?.forEach((row, id) => pack.words.get(id)?.forEach(word => applyRowToWord(word, row)));
        promptRows?.forEach((row, id) => pack.prompts.get(id)?.forEach(word => applyPromptCardRowToWord(word, row)));
        const visited = new Set(pack.categories);
        function applyToWords(words) {
            if (!Array.isArray(words) || visited.has(words)) {
                return;
            }
            visited.add(words);
            words.forEach(function (word) {
                const row = wordRows && wordRows.get(wordIdFromWord(word));
                if (row) {
                    applyRowToWord(word, row);
                }
                const promptRow = promptRows && promptRows.get(promptCardIdFromWord(word));
                if (promptRow) {
                    applyPromptCardRowToWord(word, promptRow);
                }
            });
        }

        const flash = getFlashData();
        applyToWords(flash.firstCategoryData);
        [root.wordsByCategory, root.optionWordsByCategory,
            root.LLFlashcards.State && root.LLFlashcards.State.wordsByCategory].forEach(function (collection) {
            Object.values(collection || {}).forEach(applyToWords);
        });
    }

    function applyLocalProgressToWords(words) {
        if (!Array.isArray(words) || !words.length || !canPersistLocally()) {
            return words;
        }
        const pending = publishedWordReadbackId && words.length > 1 ? pendingEventUuids() : null;
        words.forEach(function (word) {
            const row = getLocalRow(wordIdFromWord(word), pending);
            if (row) {
                applyRowToWord(word, row);
            }
            const promptCardRow = getLocalPromptCardRow(promptCardIdFromWord(word));
            if (promptCardRow) {
                applyPromptCardRowToWord(word, promptCardRow);
            }
        });
        return words;
    }

    function normalizeEvent(rawEvent, store) {
        const eventType = sanitizeString(rawEvent.event_type || rawEvent.type).toLowerCase();
        if (!ALLOWED_TYPES[eventType]) {
            return null;
        }
        const timingMs = parseTimestampMs(rawEvent.client_created_at_ms || rawEvent.client_created_at || rawEvent.created_at, Date.now());
        const word = (rawEvent.word && typeof rawEvent.word === 'object') ? rawEvent.word : null;
        const payload = (rawEvent.payload && typeof rawEvent.payload === 'object') ? cloneValue(rawEvent.payload) : {};
        const promptCardId = resolvePromptCardId(rawEvent, word, payload);
        if (promptCardId > 0) {
            payload.prompt_card_id = promptCardId;
        }
        const event = {
            event_uuid: sanitizeString(rawEvent.event_uuid || rawEvent.uuid || buildId('llp')).slice(0, 64),
            event_type: eventType,
            mode: normalizeMode(rawEvent.mode || context.mode || 'practice'),
            word_id: toInt(rawEvent.word_id || rawEvent.wordId || wordIdFromWord(word)),
            category_id: toInt(rawEvent.category_id || rawEvent.categoryId || (word && categoryIdForWord(word))),
            category_name: sanitizeString(rawEvent.category_name || rawEvent.categoryName || (word && word.__categoryName) || ''),
            wordset_id: resolveWordsetId(rawEvent.wordset_id || rawEvent.wordsetId),
            client_created_at: isoFromMs(timingMs),
            client_created_at_ms: timingMs,
            payload: payload
        };
        if (eventType === 'word_outcome') {
            if (typeof rawEvent.is_correct !== 'undefined') {
                event.is_correct = parseBool(rawEvent.is_correct, false);
            } else if (typeof rawEvent.isCorrect !== 'undefined') {
                event.is_correct = parseBool(rawEvent.isCorrect, false);
            } else {
                return null;
            }
            event.had_wrong_before = parseBool(rawEvent.had_wrong_before ?? rawEvent.hadWrongBefore, false);
        }
        if ((eventType === 'word_outcome' || eventType === 'word_exposure') && !event.word_id && !promptCardId) {
            return null;
        }
        if (eventType === 'category_study' && !event.category_id && !event.category_name) {
            return null;
        }
        if (eventType === 'listening_activity' && event.mode !== 'listening') {
            return null;
        }
        if (store) {
            event.device_id = store.device_id;
            event.profile_id = store.profile_id;
        }
        if (isOfflineRuntime()) event.local_sync_attempted = false;
        return event;
    }

    function applyEventsToLocalProgress(events, store) {
        if (!store || !events.length) {
            return;
        }
        const wordRows = new Map();
        const promptRows = new Map();
        for (const event of events) {
            applyEventToLocalProgress(event, store, wordRows, promptRows);
        }
        if (wordRows.size || promptRows.size) {
            updateLoadedProgress(wordRows, promptRows);
        }
    }

    function applyEventToLocalProgress(event, store, wordRows, promptRows) {
        if (event.event_type !== 'word_exposure' && event.event_type !== 'word_outcome') {
            return;
        }
        const wordId = toInt(event.word_id);
        const payload = (event.payload && typeof event.payload === 'object') ? event.payload : {};
        const promptCardId = toInt(payload.prompt_card_id);
        const eventMs = parseTimestampMs(event.client_created_at_ms || event.client_created_at, Date.now());
        if (!wordId && !promptCardId) {
            return;
        }

        if (promptCardId > 0) {
            const promptCardKey = String(promptCardId);
            const promptCardRow = Object.assign({
                prompt_card_id: promptCardId,
                category_id: 0,
                wordset_id: 0,
                first_seen_at: '',
                last_seen_at: '',
                last_mode: 'practice',
                exposure_total: 0,
                correct_clean: 0,
                correct_after_retry: 0,
                incorrect: 0,
                current_correct_streak: 0,
                mastery_unlocked: false,
                updated_at: ''
            }, cloneValue(store.prompt_cards[promptCardKey] || {}));

            promptCardRow.category_id = toInt(event.category_id || promptCardRow.category_id);
            promptCardRow.wordset_id = resolveWordsetId(event.wordset_id || promptCardRow.wordset_id);
            promptCardRow.last_mode = normalizeMode(event.mode);
            promptCardRow.last_seen_at = mysqlUtcFromMs(eventMs);
            promptCardRow.updated_at = promptCardRow.last_seen_at;
            if (!sanitizeString(promptCardRow.first_seen_at)) {
                promptCardRow.first_seen_at = promptCardRow.last_seen_at;
            }

            if (event.event_type === 'word_exposure') {
                promptCardRow.exposure_total = Math.max(0, parseInt(promptCardRow.exposure_total, 10) || 0) + 1;
            } else if (event.event_type === 'word_outcome') {
                if (event.is_correct === true) {
                    if (parseBool(event.had_wrong_before, false)) {
                        promptCardRow.correct_after_retry = Math.max(0, parseInt(promptCardRow.correct_after_retry, 10) || 0) + 1;
                    } else {
                        promptCardRow.correct_clean = Math.max(0, parseInt(promptCardRow.correct_clean, 10) || 0) + 1;
                    }
                    promptCardRow.current_correct_streak = Math.max(0, parseInt(promptCardRow.current_correct_streak, 10) || 0) + 1;
                } else if (event.is_correct === false) {
                    promptCardRow.incorrect = Math.max(0, parseInt(promptCardRow.incorrect, 10) || 0) + 1;
                    promptCardRow.current_correct_streak = 0;
                }

                if ((parseInt(promptCardRow.correct_clean, 10) || 0) >= MASTERED_CLEAN_THRESHOLD) {
                    promptCardRow.mastery_unlocked = true;
                }
            }

            store.prompt_cards[promptCardKey] = promptCardRow;
            promptRows.set(promptCardId, promptCardRow);
        }

        if (!wordId) {
            return;
        }

        const row = applyWordEvent(event, getLocalRow(wordId));
        store.words[String(wordId)] = row;
        wordRows.set(wordId, row);
    }

    function applyWordEvent(event, previous) {
        const payload = event.payload || {};
        const eventMs = parseTimestampMs(event.client_created_at_ms || event.client_created_at, Date.now());
        const row = Object.assign({
            total_coverage: 0,
            coverage_learning: 0,
            coverage_practice: 0,
            coverage_listening: 0,
            coverage_gender: 0,
            coverage_self_check: 0,
            correct_clean: 0,
            correct_after_retry: 0,
            current_correct_streak: 0,
            mastery_unlocked: false,
            incorrect: 0,
            lapse_count: 0,
            stage: 0,
            last_mode: 'practice',
            last_seen_at: '',
            practice_required_recording_types: [],
            practice_correct_recording_types: [],
            gender_progress: {}
        }, cloneValue(previous || {}));

        row.last_mode = normalizeMode(event.mode);
        row.last_seen_at = mysqlUtcFromMs(eventMs);
        row.updated_at = row.last_seen_at;
        row.local_event_uuid = event.event_uuid;
        delete row.confirmed_after_snapshot;

        if (event.event_type === 'word_exposure') {
            row.total_coverage = Math.max(0, parseInt(row.total_coverage, 10) || 0) + 1;
            const modeColumn = progressModeColumn(row.last_mode);
            row[modeColumn] = Math.max(0, parseInt(row[modeColumn], 10) || 0) + 1;
        } else if (event.event_type === 'word_outcome') {
            const alreadyMastered = hasMasteryUnlock(row);
            if (row.last_mode === 'gender' && payload.gender && typeof payload.gender === 'object') {
                row.gender_progress = cloneValue(payload.gender);
            }
            if (row.last_mode === 'practice') {
                const required = normalizeRecordingTypes((payload.available_recording_types || []).concat(row.practice_required_recording_types || []));
                const recordingType = normalizeRecordingTypes([payload.recording_type])[0] || '';
                if (recordingType && required.indexOf(recordingType) === -1) {
                    required.push(recordingType);
                }
                row.practice_required_recording_types = required;
                if (event.is_correct === true && recordingType) {
                    row.practice_correct_recording_types = normalizeRecordingTypes((row.practice_correct_recording_types || []).concat([recordingType]));
                }
            }
            if (row.last_mode === 'self-check') {
                const bucket = sanitizeString(payload.self_check_bucket || '').toLowerCase();
                if (bucket === 'idk') {
                    row.incorrect += 2;
                    row.lapse_count += 2;
                    row.stage = 0;
                } else if (bucket === 'wrong') {
                    row.incorrect += 1;
                    row.lapse_count += 1;
                    row.stage = Math.max(0, (parseInt(row.stage, 10) || 0) - 1);
                } else if (bucket === 'close') {
                    row.correct_after_retry += 1;
                    row.stage = Math.max(1, parseInt(row.stage, 10) || 0);
                } else if (bucket === 'right') {
                    row.correct_clean += 1;
                    row.stage = Math.max(3, Math.min(6, (parseInt(row.stage, 10) || 0) + 2));
                }
            } else if (row.last_mode === 'practice' && sanitizeString(payload.game_slug || '').toLowerCase() === 'speaking-practice') {
                const bucket = sanitizeString(payload.speaking_game_bucket || '').toLowerCase();
                if (bucket === 'wrong') {
                    row.incorrect += 1;
                } else if (bucket === 'close') {
                    row.correct_after_retry += 1;
                    row.stage = Math.max(1, parseInt(row.stage, 10) || 0);
                } else if (bucket === 'right') {
                    row.correct_clean += 1;
                    row.stage = Math.max(3, Math.min(6, (parseInt(row.stage, 10) || 0) + 2));
                }
            } else if (event.is_correct === true) {
                if (parseBool(event.had_wrong_before, false)) {
                    row.correct_after_retry += 1;
                    row.stage = Math.max(1, parseInt(row.stage, 10) || 0);
                } else {
                    row.correct_clean += 1;
                    row.stage = Math.max(0, Math.min(6, (parseInt(row.stage, 10) || 0) + 1));
                }
            } else if (event.is_correct === false) {
                row.incorrect += 1;
                row.lapse_count += 1;
                row.stage = Math.max(0, (parseInt(row.stage, 10) || 0) - 1);
            }

            if (event.is_correct === true) {
                row.current_correct_streak = Math.max(0, parseInt(row.current_correct_streak, 10) || 0) + 1;
            } else if (event.is_correct === false) {
                row.current_correct_streak = 0;
            }
            row.mastery_unlocked = alreadyMastered || meetsMastery(row);
        }

        return row;
    }

    function mergeRemoteProgressRows(rows) {
        const store = getLocalStore();
        if (!store || !rows || typeof rows !== 'object') {
            return 0;
        }
        const changed = new Map();
        const keys = Object.keys(rows);
        const pending = publishedWordReadbackId && keys.length > 1 ? pendingEventUuids() : null;
        keys.forEach(function (key) {
            const wordId = toInt(key);
            if (!wordId || !rows[key] || typeof rows[key] !== 'object') {
                return;
            }
            const existing = getLocalRow(wordId, pending) || {};
            const remote = rows[key];
            const existingTs = parseTimestampMs(existing.updated_at || existing.last_seen_at, 0);
            const remoteTs = parseTimestampMs(remote.updated_at || remote.last_seen_at, 0);
            const merged = Object.assign({}, existingTs > remoteTs ? remote : existing, remoteTs >= existingTs ? remote : existing);
            const published = pagedRemoteWords[key];
            if (published && publishedWordReadbackId && remoteTs >= existingTs
                && remoteTs === parseTimestampMs(published.updated_at || published.last_seen_at, 0)) {
                merged.confirmed_after_snapshot = publishedWordReadbackId;
            }
            merged.practice_required_recording_types = normalizeRecordingTypes((existing.practice_required_recording_types || []).concat(remote.practice_required_recording_types || []));
            merged.practice_correct_recording_types = normalizeRecordingTypes((existing.practice_correct_recording_types || []).concat(remote.practice_correct_recording_types || []));
            merged.mastery_unlocked = hasMasteryUnlock(existing) || hasMasteryUnlock(remote);
            store.words[String(wordId)] = merged;
            changed.set(wordId, merged);
        });
        if (changed.size) {
            updateLoadedProgress(changed);
            saveLocalStore();
        }
        return changed.size;
    }

    async function reportGuestActivity() {
        const flash = getFlashData();
        const nonce = sanitizeString(flash.guestActivityNonce);
        if (isOfflineRuntime() || isUserLoggedIn() || !nonce || typeof root.fetch !== 'function' || guestActivityInFlight) {
            return;
        }

        const now = Date.now();
        const day = new Date(now).toISOString().slice(0, 10);
        if (guestActivityDay === day || now < guestActivityRetryAt) {
            return;
        }

        const url = getAjaxUrl();
        if (!url) {
            return;
        }
        const storageKey = 'lltools_guest_activity_day:' + url;
        const retryKey = 'lltools_guest_activity_retry:' + url;
        try {
            if (root.sessionStorage.getItem(storageKey) === day) {
                guestActivityDay = day;
                return;
            }
            const savedRetryAt = Number(root.sessionStorage.getItem(retryKey));
            if (savedRetryAt > now && savedRetryAt <= now + GUEST_ACTIVITY_MAX_RETRY_MS) {
                guestActivityRetryAt = savedRetryAt;
                return;
            }
        } catch (_) { /* The in-memory marker works with storage disabled. */ }

        const controller = typeof root.AbortController === 'function' ? new root.AbortController() : null;
        let expired = false;
        let timeoutId;
        async function send(requestNonce) {
            const options = {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                referrerPolicy: 'no-referrer',
                keepalive: true,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ action: 'll_tools_record_guest_activity', nonce: requestNonce })
            };
            if (controller) {
                options.signal = controller.signal;
            }
            const response = await root.fetch(url, options);
            const payload = !expired && (response.ok || response.status === 403) ? await response.json() : null;
            return { response, payload };
        }

        async function requestActivity() {
            const initial = await send(nonce);
            const data = initial.payload && initial.payload.data;
            const freshNonce = data && data.nonce;
            if (!expired && !isUserLoggedIn() && initial.response.status === 403
                && typeof freshNonce === 'string' && freshNonce && freshNonce !== nonce) {
                const retried = await send(freshNonce);
                return { ...retried, freshNonce };
            }
            return initial;
        }

        guestActivityRetryAt = now + GUEST_ACTIVITY_RETRY_MS;
        guestActivityInFlight = true;
        try {
            const deadline = new Promise((resolve) => {
                timeoutId = root.setTimeout(() => {
                    expired = true;
                    resolve(null);
                    if (controller) {
                        controller.abort();
                    }
                }, GUEST_ACTIVITY_TIMEOUT_MS);
            });
            const result = await Promise.race([requestActivity(), deadline]);
            if (!result || isUserLoggedIn()) {
                return;
            }
            if (result.freshNonce) {
                flash.guestActivityNonce = result.freshNonce;
            }
            const { response, payload } = result;
            if (response.ok && payload && payload.success === true) {
                guestActivityDay = day;
                root.sessionStorage.setItem(storageKey, day);
                root.sessionStorage.removeItem(retryKey);
                return;
            }
            const disabled = response.status === 403 && payload && payload.data
                && payload.data.code === 'guest_activity_disabled';
            if (disabled || response.status === 429) {
                const delay = disabled ? GUEST_ACTIVITY_DISABLED_RETRY_MS
                    : (response.headers ? retryAfterHeaderDelayMs(response.headers.get('Retry-After'), GUEST_ACTIVITY_MAX_RETRY_MS) : 0);
                guestActivityRetryAt = Math.max(guestActivityRetryAt, Date.now() + delay);
                root.sessionStorage.setItem(retryKey, String(guestActivityRetryAt));
            }
        } catch (_) {
            // Reporting must never interrupt guest study or signed-in progress sync.
        } finally {
            root.clearTimeout(timeoutId);
            guestActivityInFlight = false;
        }
    }

    function enqueue(eventLike) {
        const store = getLocalStore();
        const event = normalizeEvent(eventLike || {}, store);
        if (!event) {
            return null;
        }
        const availableQueueSlots = Math.max(0, MAX_QUEUE - inFlightBatch.length);
        const wasAtCapacity = queue.length >= availableQueueSlots;
        let firstTruncation = false;
        queue.push(event);
        if (queue.length > availableQueueSlots) {
            queue = availableQueueSlots > 0 ? queue.slice(queue.length - availableQueueSlots) : [];
            if (store && !store.queue_was_truncated) {
                store.queue_was_truncated = true;
                firstTruncation = true;
            } else if (isOfflineRuntime() && !store && !bufferedQueueWasTruncated) {
                bufferedQueueWasTruncated = true;
                firstTruncation = true;
            }
        }
        applyEventsToLocalProgress([event], store);
        savePendingEvents();
        // Only activity that reached a round or listening item qualifies.
        if (event.event_type !== 'mode_session_complete') {
            reportGuestActivity();
        }
        if (isOfflineRuntime() && (firstTruncation || (!wasAtCapacity && queue.length >= availableQueueSlots))) {
            emitSyncStateChanged();
        }
        return event.event_uuid;
    }

    function scheduleFlush(delay, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const now = Date.now();
        let ms = Math.max(30, parseInt(delay, 10) || 1200);
        const retryAfterMs = getSyncRetryAfterMs();
        if (retryAfterMs > 0) {
            ms = retryAfterMs;
        }
        const isActivityDebounce = !!opts.activity && retryAfterMs <= 0;
        if (isActivityDebounce && activityFlushWindowStartedAtMs <= 0) {
            activityFlushWindowStartedAtMs = now;
        } else if (!isActivityDebounce) {
            activityFlushWindowStartedAtMs = 0;
        }
        // Keep the quiet-period batch, but do not let uninterrupted play push
        // server persistence (and the Progress-page acknowledgement) forever.
        const activityDeadlineMs = isActivityDebounce
            ? activityFlushWindowStartedAtMs + MAX_ACTIVITY_SYNC_WAIT_MS
            : 0;
        const dueAtMs = retryAfterMs > 0
            ? syncRetryNotBeforeMs
            : Math.min(now + ms, activityDeadlineMs || (now + ms));
        if (
            flushTimer
            && flushTimerKind === 'sync-retry'
            && flushTimerDueAtMs > 0
            && flushTimerDueAtMs <= dueAtMs
        ) {
            return;
        }
        if (flushTimer) {
            clearTimeout(flushTimer);
        }
        flushTimerDueAtMs = dueAtMs;
        flushTimerKind = retryAfterMs > 0
            ? 'sync-retry'
            : (isActivityDebounce ? 'activity-debounce' : 'debounce');
        flushTimer = setTimeout(function () {
            flushTimer = null;
            flushTimerDueAtMs = 0;
            flushTimerKind = '';
            activityFlushWindowStartedAtMs = 0;
            flush();
        }, Math.max(0, Math.ceil(dueAtMs - Date.now())));
    }

    function canSyncNow() {
        if (!$ || typeof $.post !== 'function') {
            return false;
        }
        if (isOfflineRuntime()) {
            const cfg = getOfflineSyncConfig();
            return !!cfg.enabled && !!cfg.ajaxUrl && !!cfg.syncAction && hasOfflineSyncSession();
        }
        return !!getAjaxUrl() && !!getNonce() && isUserLoggedIn();
    }

    function getOfflineStatePayload() {
        const flash = getFlashData();
        const stored = getStoredStudyState();
        const state = Object.assign(
            {},
            (flash.userStudyState && typeof flash.userStudyState === 'object') ? cloneValue(flash.userStudyState) : {},
            stored
        );
        // Launcher choices are persisted separately from the progress journal.
        if (Array.isArray(flash.userStudyState?.category_ids)) {
            state.category_ids = flash.userStudyState.category_ids.slice();
        }
        const prefs = root.llToolsStudyPrefs && typeof root.llToolsStudyPrefs === 'object'
            ? root.llToolsStudyPrefs
            : {};
        if (Array.isArray(prefs.starredWordIds)) {
            state.starred_word_ids = prefs.starredWordIds.slice();
        }
        state.star_mode = 'normal';
        if (typeof prefs.fastTransitions !== 'undefined') {
            state.fast_transitions = !!prefs.fastTransitions;
        }
        return state;
    }

    function preserveOfflineEdits(received, submitted) {
        const current = getOfflineStatePayload();
        for (const key of ['category_ids', 'starred_word_ids']) {
            const ids = current[key];
            if (ids && (ids.length !== submitted[key]?.length || ids.some((id, i) => id !== submitted[key][i]))) {
                received[key] = ids;
            }
        }
        if (current.fast_transitions !== submitted.fast_transitions) {
            received.fast_transitions = current.fast_transitions;
        }
    }

    function collectOfflineWordIds(categoryRows) {
        if (!Array.isArray(categoryRows)) return getOfflinePackIndex().wordIds.slice();
        return Array.from(new Set(categoryRows.map(wordIdFromWord).filter(Boolean)));
    }

    function handleSyncSuccess(data, deferSnapshot) {
        // The active request already consumed any retry timer. Preserve a
        // separate debounce scheduled by newer activity so a partial success
        // cannot strand its failed UUIDs and the newer events together.
        resetSyncRetryBackoff(false);
        const store = getLocalStore();
        if (store && !deferSnapshot) {
            store.last_synced_at = isoFromMs(Date.now());
            store.last_sync_error = '';
            saveLocalStore();
        }
        if (data && typeof data === 'object') {
            if (data.state && typeof data.state === 'object') {
                saveStudyState(data.state);
            }
            if (deferSnapshot) {
                // Apply this request's settings immediately while keeping the last
                // complete set of word rows on screen during the paged read.
                const acknowledgement = Object.assign({}, data, { word_progress_partial: true, scope_word_ids: [], progress_words: {} });
                emitDocumentEvent('lltools:remote-sync-snapshot', acknowledgement);
                emitSyncStateChanged();
                return;
            }
            if (data.progress_words && typeof data.progress_words === 'object') {
                mergeRemoteProgressRows(data.progress_words);
            }
            emitDocumentEvent('lltools:progress-updated', data);
            emitDocumentEvent('lltools:remote-sync-snapshot', data);
        }
        emitSyncStateChanged();
    }

    function handleSyncFailure(batch, errorCode) {
        if (batch.length) {
            // Retried events are older and must stay ahead of events queued
            // while the request was in flight. UUID de-duplication ensures an
            // event restored from a journal cannot be replayed twice locally.
            queue = deduplicatePendingEvents(batch.concat(queue));
            inFlightBatch = [];
            savePendingEvents();
        }
        const store = getLocalStore();
        if (store) {
            store.last_sync_error = sanitizeString(errorCode || 'request_failed');
            saveLocalStore();
        }
        emitSyncStateChanged();
    }

    function getFailedBatchEvents(batch, data) {
        const stats = data && typeof data === 'object' && data.stats && typeof data.stats === 'object'
            ? data.stats
            : {};
        const failedIds = Array.isArray(stats.failed_event_uuids)
            ? stats.failed_event_uuids
            : [];
        const failedCount = Math.max(0, parseInt(stats.failed, 10) || 0);
        if (!failedIds.length) {
            // Older/transitional servers may report a failed count without the
            // per-event UUID list. Retrying the whole idempotent batch is safer
            // than silently dropping the failed event; successful rows return
            // as duplicates on the next pass.
            return failedCount > 0 ? batch.slice() : [];
        }

        const failedSet = {};
        failedIds.forEach(function (value) {
            const eventId = sanitizeString(value);
            if (eventId) {
                failedSet[eventId] = true;
            }
        });

        const failedBatch = batch.filter(function (event) {
            const eventId = sanitizeString(event && event.event_uuid);
            return !!eventId && !!failedSet[eventId];
        });
        // A truncated list cannot identify every failed event. The server
        // deduplicates UUIDs, so replay the batch when any failure is unnamed.
        return failedBatch.length < failedCount ? batch.slice() : failedBatch;
    }

    function postBatch(batch, options, submittedState) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (isOfflineRuntime()) {
            const cfg = getOfflineSyncConfig();
            const session = getOfflineSyncSession();
            const wordIds = toIntList(opts.wordIds || opts.word_ids || collectOfflineWordIds());
            return $.post(cfg.ajaxUrl, {
                action: cfg.syncAction,
                auth_token: sanitizeString(session.auth_token || ''),
                ...(opts.requestWordPages ? { word_progress_version: '1' } : {}),
                events: JSON.stringify(batch || [], function (key, value) { return key === 'local_sync_attempted' ? undefined : value; }),
                state: JSON.stringify(submittedState),
                word_ids: JSON.stringify(wordIds)
            });
        }
        return $.post(getAjaxUrl(), {
            action: 'll_user_study_progress_batch',
            nonce: getNonce(),
            events: JSON.stringify(batch || []),
            wordset_id: resolveWordsetId(opts.wordsetId || opts.wordset_id),
            category_ids: resolveCategoryIds(opts.categoryIds || opts.category_ids)
        });
    }

    function flushBatch(options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (isOfflineRuntime()) {
            const prefs = root.LLFlashcards.OfflineStudyPrefsSync;
            if (!getLocalStore() || !getSessionStore() || (prefs && typeof prefs.getStatus === 'function' && prefs.getStatus().local_storage_failed)) {
                return Promise.resolve({ queued: queue.length, deferred: true, local_storage_failed: true });
            }
        }
        if (inFlight) {
            // Record one unit of follow-up demand without polling an active
            // request. settle() consumes this even when the request fails.
            if (queue.length || opts.allowEmpty) {
                flushRequestedWhileInFlight = true;
            }
            if (opts.waitForInFlight && activeFlushPromise) return activeFlushPromise;
            return Promise.resolve({ queued: queue.length, in_flight: true });
        }
        clearScheduledFlushTimer();
        if (!queue.length && !opts.allowEmpty) {
            return Promise.resolve({ queued: 0 });
        }
        const retryAfterMs = getSyncRetryAfterMs();
        if (retryAfterMs > 0) {
            savePendingEvents();
            if (queue.length) {
                scheduleFlush(retryAfterMs);
            }
            emitSyncStateChanged();
            return Promise.resolve({
                queued: queue.length,
                deferred: true,
                retryable: true,
                retry_after_ms: retryAfterMs,
                error: syncRetryFailureCode || 'request_retryable'
            });
        }
        if (!canSyncNow()) {
            if (!canPersistLocally() && (isOfflineRuntime() || !isUserLoggedIn())) {
                queue = [];
                return Promise.resolve({ queued: 0, skipped: true });
            }
            savePendingEvents();
            emitSyncStateChanged();
            return Promise.resolve({ queued: queue.length, deferred: true });
        }

        inFlight = true;
        const batchJournalGeneration = progressJournalGeneration;
        const offlineToken = isOfflineRuntime() ? getOfflineSyncSession().auth_token : null;
        const batch = queue.slice(0, MAX_BATCH_SIZE);
        if (offlineToken) batch.forEach(event => { event.local_sync_attempted = true; });
        inFlightBatch = batch.slice();
        queue = queue.slice(batch.length);
        // sessionStorage/localStorage writes are synchronous, so a reload after
        // the request starts can recover the exact UUIDs from this batch.
        savePendingEvents();
        emitSyncStateChanged();

        activeFlushPromise = new Promise(function (resolve) {
            let request = null;
            let settled = false;

            function settle(result, failed) {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(deadlineTimer);
                inFlight = false;
                activeFlushPromise = null;
                inFlightBatch = [];
                savePendingEvents();
                const requestedFollowUp = flushRequestedWhileInFlight;
                flushRequestedWhileInFlight = false;
                if (queue.length && canSyncNow() && (!failed || requestedFollowUp)) {
                    scheduleFlush(50);
                }
                releasePendingSessionSync();
                emitSyncStateChanged();
                resolve(result);
            }

            function settleStaleContext(response) {
                if (batchJournalGeneration !== progressJournalGeneration) {
                    settle({ queued: queue.length, stale_context: true }, false);
                    return true;
                }
                if (!offlineToken || offlineToken === getOfflineSyncSession().auth_token) return false;
                // Offline activity belongs to the device journal. Retain only
                // unacknowledged UUIDs, without applying the old session's
                // settings, errors or Retry-After to its replacement.
                const remaining = response && response.success && response.data
                    ? getFailedBatchEvents(batch, response.data) : batch;
                if (remaining.length) queue = deduplicatePendingEvents(remaining.concat(queue));
                settle({ queued: queue.length, stale_context: true }, true);
                return true;
            }

            const deadlineTimer = window.setTimeout(function () {
                if (settled) {
                    return;
                }
                if (settleStaleContext()) {
                    if (request && typeof request.abort === 'function') {
                        try { request.abort('stale_context'); } catch (_) { /* no-op */ }
                    }
                    return;
                }
                handleSyncFailure(batch, 'request_timeout');
                settle({
                    queued: queue.length,
                    failed: true,
                    timed_out: true,
                    error: 'request_timeout'
                }, true);
                if (request && typeof request.abort === 'function') {
                    try { request.abort('timeout'); } catch (_) { /* no-op */ }
                }
            }, getSyncRequestTimeoutMs());

            let submittedState;
            try {
                if (offlineToken) submittedState = getOfflineStatePayload();
                request = postBatch(batch, opts, submittedState);
            } catch (_) {
                if (settleStaleContext()) return;
                handleSyncFailure(batch);
                settle({
                    queued: queue.length,
                    failed: true,
                    error: 'request_failed'
                }, true);
                return;
            }
            request.done(function (res) {
                if (settled || settleStaleContext(res)) return;
                if (res && res.success && res.data) {
                    if (submittedState && res.data.state && typeof res.data.state === 'object') {
                        preserveOfflineEdits(res.data.state, submittedState);
                    }
                    if (opts.partialWordSnapshot) res.data.word_progress_partial = true;
                    handleSyncSuccess(res.data, opts.requestWordPages && toInt(res.data.word_progress_page_size) > 0);
                    const failedBatch = getFailedBatchEvents(batch, res.data);
                    if (failedBatch.length) {
                        handleSyncFailure(failedBatch, 'request_failed');
                    }
                    settle({
                        queued: queue.length,
                        data: res.data,
                        partial_failure: failedBatch.length > 0,
                        failed_event_uuids: failedBatch.map(function (event) {
                            return sanitizeString(event && event.event_uuid);
                        })
                    }, failedBatch.length > 0);
                    return;
                }

                const retryFailure = progressSyncFailureResponse(null, res);
                const retryErrorCode = retryFailure.retryable ? retryFailure.code : '';
                handleSyncFailure(batch, retryErrorCode || 'request_failed');
                const retryAfterMs = applySyncRetryBackoff(retryFailure);
                settle({
                    queued: queue.length,
                    failed: true,
                    error: retryErrorCode || retryFailure.message || 'request_failed',
                    retryable: retryAfterMs > 0,
                    retry_after_ms: retryAfterMs
                }, true);
            }).fail(function (jqXHR, _textStatus, errorThrown) {
                if (settled || settleStaleContext()) return;
                const retryFailure = progressSyncFailureResponse(jqXHR);
                const retryErrorCode = retryFailure.retryable ? retryFailure.code : '';
                handleSyncFailure(batch, retryErrorCode || 'request_failed');
                const retryAfterMs = applySyncRetryBackoff(retryFailure);
                settle({
                    queued: queue.length,
                    failed: true,
                    error: retryErrorCode || sanitizeString(errorThrown || retryFailure.message || 'request_failed'),
                    retryable: retryAfterMs > 0,
                    retry_after_ms: retryAfterMs
                }, true);
            });
        });
        return activeFlushPromise;
    }

    function openWordPageDatabase() {
        if (!wordPageDatabase) {
            wordPageDatabase = new Promise(function (resolve, reject) {
                const request = root.indexedDB.open('lltools-offline-word-progress-v1', 1);
                request.onupgradeneeded = function () { request.result.createObjectStore('pages'); };
                request.onsuccess = function () { resolve(request.result); };
                request.onerror = function () { reject(request.error); };
            }).catch(function (error) { wordPageDatabase = null; throw error; });
        }
        return wordPageDatabase;
    }

    function wordReadbackKey() {
        const session = getSessionStore();
        const userId = toInt(session && session.user && session.user.id);
        return session && session.auth_token && userId
            ? JSON.stringify([getOfflineSyncConfig().ajaxUrl, getWordsetStorageSuffix(), userId])
            : '';
    }

    function wordPageRange(key) {
        return root.IDBKeyRange.bound([key, -3], [key, Number.MAX_SAFE_INTEGER]);
    }

    async function loadWordReadback(key) {
        if (wordReadback && wordReadback.key === key) return wordReadback;
        const database = await openWordPageDatabase();
        const state = { key: key, header: null, next: 0, rows: {}, complete: null };
        await new Promise(function (resolve, reject) {
            const tx = database.transaction('pages');
            const request = tx.objectStore('pages').openCursor(wordPageRange(key));
            request.onsuccess = function () {
                const cursor = request.result;
                if (!cursor) return;
                const offset = cursor.key[1];
                if (offset === -3) state.complete = { header: cursor.value, rows: {} };
                else if (offset === -2) state.header = cursor.value;
                else if (offset === -1) state.next = cursor.value.next;
                else if (state.header && offset === state.header.generation) Object.assign(state.rows, cursor.value);
                else if (state.complete && offset === state.complete.header.generation) Object.assign(state.complete.rows, cursor.value);
                cursor.continue();
            };
            tx.oncomplete = resolve;
            tx.onabort = function () { reject(tx.error); };
        });
        if (state.complete && state.header && state.complete.header.generation === state.header.generation) state.complete.rows = state.rows;
        if (wordReadbackKey() === key && (!wordReadback || wordReadback.key !== key)) wordReadback = state;
        return state;
    }

    async function saveWordPage(state, offset, count, rows, begin) {
        const database = await openWordPageDatabase();
        await new Promise(function (resolve, reject) {
            const tx = database.transaction('pages', 'readwrite');
            const pages = tx.objectStore('pages');
            // Allocate a staging generation or verify its cursor in the same transaction
            // as the page write. Another tab can refresh the same account and wordset.
            let replaced = false;
            const read = pages.get([state.key, begin ? -3 : -1]);
            read.onsuccess = function () {
                const prior = read.result;
                if (begin) {
                    state.header.generation = prior ? 1 - prior.generation : 0;
                    const start = [state.key, state.header.generation, 0];
                    const end = [state.key, state.header.generation, Number.MAX_SAFE_INTEGER];
                    pages.delete(root.IDBKeyRange.bound(start, end));
                    pages.put(state.header, [state.key, -2]);
                } else if (!prior || prior.id !== state.header.id || prior.next !== offset) {
                    replaced = true;
                    tx.abort();
                    return;
                }
                pages.put(rows, [state.key, state.header.generation, offset]);
                pages.put({ id: state.header.id, next: offset + count }, [state.key, -1]);
                if (offset + count === state.header.ids.length) pages.put(state.header, [state.key, -3]);
            };
            tx.oncomplete = resolve;
            tx.onabort = function () { reject(replaced ? { code: 'snapshot_replaced' } : tx.error); };
        });
        state.next = offset + count;
        Object.assign(state.rows, rows);
        if (state.next === state.header.ids.length) state.complete = { header: state.header, rows: state.rows };
        wordPageStorageFailed = false;
    }

    function readWordPage(ajaxUrl, token, ids) {
        return new Promise(function (resolve, reject) {
            const request = $.post(ajaxUrl, {
                action: 'll_tools_offline_app_word_progress_v1',
                auth_token: token,
                word_ids: JSON.stringify(ids)
            });
            const timer = root.setTimeout(function () {
                reject({ code: 'request_timeout' });
                if (typeof request.abort === 'function') request.abort('timeout');
            }, getSyncRequestTimeoutMs());
            request.done(function (res) {
                root.clearTimeout(timer);
                if (res && res.success && res.data && res.data.word_progress_version === 1) resolve(res.data);
                else reject(progressSyncFailureResponse(null, res));
            }).fail(function (xhr) {
                root.clearTimeout(timer);
                reject(progressSyncFailureResponse(xhr));
            });
        });
    }

    function sameWordPage(ids, received, start) {
        return Array.isArray(received) && received.length > 0
            && received.every(function (id, index) { return id === ids[start + index]; });
    }

    function clearPublishedWordReadback() {
        const ids = Object.keys(pagedRemoteWords).map(toInt);
        if (ids.length) publishWordReadback({ rows: {}, header: { ids: ids, base: {} } });
    }

    function publishWordReadback(state, restoring) {
        const previousRows = pagedRemoteWords;
        pagedRemoteWords = state.rows;
        publishedWordReadbackId = state.header.id || '';
        const changes = new Map();
        const rows = {};
        const pending = pendingEventUuids();
        const store = getLocalStore();
        const unsent = new Map();
        for (const event of queue) {
            if (event.local_sync_attempted || !event.word_id || (event.event_type !== 'word_exposure' && event.event_type !== 'word_outcome')) continue;
            const list = unsent.get(event.word_id) || [];
            list.push(event);
            unsent.set(event.word_id, list);
        }
        let rebased = false;
        state.header.ids.forEach(function (id) {
            if (!restoring && store && state.rows[id] && unsent.has(id)) {
                // Only replay UUIDs which have never been posted. The server can
                // already include a committed request whose acknowledgement was lost.
                store.words[String(id)] = unsent.get(id).reduce(function (row, event) {
                    return applyWordEvent(event, row);
                }, state.rows[id]);
                store.words[String(id)].paged_base_updated_at = parseTimestampMs(state.rows[id].updated_at || state.rows[id].last_seen_at, 0);
                rebased = true;
            }
            const row = getLocalRow(id, pending);
            if (row) {
                rows[id] = row;
                changes.set(id, row);
            } else if (previousRows[id]) {
                changes.set(id, { reset_progress: true, gender_progress: {} });
            }
        });
        if (rebased) saveLocalStore(store);
        updateLoadedProgress(changes);
        const data = Object.assign({}, state.header.base, { progress_words: rows, scope_word_ids: state.header.ids });
        emitDocumentEvent('lltools:progress-updated', data);
        emitDocumentEvent('lltools:remote-sync-snapshot', data);
        return data;
    }

    async function syncWordPages(ids, opts, key) {
        wordReadbackBusy = true;
        emitSyncStateChanged();
        const token = getOfflineSyncSession().auth_token;
        const stillCurrent = function () { return key === wordReadbackKey() && token === getSessionStore().auth_token; };
        let result = { queued: queue.length };
        try {
            let state = await loadWordReadback(key);
            if (!stillCurrent()) return { stale_context: true };
            const header = state.header;
            const resume = header && state.next < ids.length
                && header.ids.length === ids.length && sameWordPage(ids, header.ids, 0);
            if (!resume) {
                // A downgraded server still supplies the original 5,000-ID view.
                const first = ids.slice(0, 5000);
                result = await flushBatch(Object.assign({}, opts, { wordIds: first, requestWordPages: true }));
                if (!stillCurrent()) return { stale_context: true };
                const data = result.data;
                if (!data || !toInt(data.word_progress_page_size)) return result;
                delete result.data;
                const accepted = data.scope_word_ids;
                if (!Array.isArray(accepted) || (accepted.length && !sameWordPage(first, accepted, 0))) throw { code: 'request_failed' };
                const base = Object.assign({}, data);
                delete base.scope_word_ids;
                delete base.progress_words;
                // The write acknowledgement has already applied these settings.
                // A later page or next launch must not restore them over newer edits.
                delete base.state;
                delete base.goals;
                state = {
                    key: key, complete: state.complete, rows: {}, next: 0,
                    header: { id: buildId('snapshot'), ids: ids, size: Math.min(1000, toInt(data.word_progress_page_size)), base: base }
                };
                await saveWordPage(state, 0, accepted.length, data.progress_words || {}, true);
                if (!stillCurrent()) return { stale_context: true };
                wordReadback = state;
            }
            while (state.next < ids.length) {
                const page = ids.slice(state.next, state.next + state.header.size);
                const data = await readWordPage(getOfflineSyncConfig().ajaxUrl, token, page);
                if (!stillCurrent()) return { stale_context: true };
                if (!sameWordPage(page, data.scope_word_ids, 0)) throw { code: 'request_failed' };
                await saveWordPage(state, state.next, data.scope_word_ids.length, data.progress_words || {});
                if (!stillCurrent()) return { stale_context: true };
            }
            result.data = publishWordReadback(state);
            const store = getLocalStore();
            if (store) {
                store.last_synced_at = isoFromMs(Date.now());
                store.last_sync_error = '';
                saveLocalStore(store);
            }
            emitSyncStateChanged();
            return result;
        } catch (failure) {
            if (!stillCurrent()) return { stale_context: true };
            wordPageStorageFailed = !!(failure && failure.name && /Error$/.test(failure.name));
            const code = typeof (failure && failure.code) === 'string' ? failure.code : 'request_failed';
            if (code === 'snapshot_replaced') wordReadback = null;
            handleSyncFailure([], code);
            const delay = failure && failure.retryable ? applySyncRetryBackoff(failure) : 0;
            return Object.assign(result, { failed: true, error: code, retry_after_ms: delay, local_storage_failed: wordPageStorageFailed });
        } finally {
            wordReadbackBusy = false;
            releasePendingSessionSync();
            emitSyncStateChanged();
            if (queue.length && canSyncNow()) scheduleFlush(50);
        }
    }

    function flush(options) {
        const opts = options || {};
        if (wordReadbackBusy) return Promise.resolve({ queued: queue.length, in_flight: true });
        if (!isOfflineRuntime() || (!queue.length && !opts.allowEmpty) || !canSyncNow() || !getLocalStore()
            || getSyncRetryAfterMs() > 0 || !wordReadbackKey()) return flushBatch(opts);
        const requested = opts.wordIds || opts.word_ids;
        const ids = requested ? toIntList(requested) : getOfflinePackIndex().wordIds;
        if (ids.length <= 1000) return flushBatch({ ...opts, wordIds: ids });
        if (!opts.allowEmpty) {
            const changedIds = toIntList(queue.slice(0, MAX_BATCH_SIZE).map(function (event) { return event.word_id; }));
            return flushBatch(Object.assign({}, opts, { wordIds: changedIds, partialWordSnapshot: true }));
        }
        if (inFlight) return Promise.resolve({ queued: queue.length, in_flight: true });
        return syncWordPages(ids, opts, wordReadbackKey());
    }

    function syncFromServer(options) {
        const opts = { ...options, allowEmpty: true };
        const pending = pendingSessionSync;
        if (!pending) return flush(opts);
        if (!pending.promise) {
            pending.promise = new Promise(resolve => { pending.release = resolve; }).then(current =>
                current && getSessionStore()?.auth_token === pending.token ? flush(opts) : { stale_context: true });
        }
        return pending.promise;
    }

    function setContext(nextContext) {
        const next = (nextContext && typeof nextContext === 'object') ? nextContext : {};
        const previousJournalDescriptor = getWpProgressJournalDescriptor();
        const previousWordsetId = resolveWordsetId(0);
        if (typeof next.mode !== 'undefined') {
            context.mode = normalizeMode(next.mode);
        }
        if (typeof next.wordsetId !== 'undefined' || typeof next.wordset_id !== 'undefined') {
            context.wordsetId = resolveWordsetId(next.wordsetId || next.wordset_id);
        }
        if (typeof next.categoryIds !== 'undefined' || typeof next.category_ids !== 'undefined') {
            context.categoryIds = resolveCategoryIds(next.categoryIds || next.category_ids);
        }
        if (!previousJournalDescriptor && resolveWordsetId(0) !== previousWordsetId) {
            resetSyncRetryBackoff(true);
            if (isOfflineRuntime()) {
                savePendingEvents();
            }
        }
        handleProgressJournalTransition(previousJournalDescriptor);
        return {
            mode: context.mode,
            wordset_id: context.wordsetId,
            category_ids: context.categoryIds.slice()
        };
    }

    function setAuthContext(nextAuth) {
        const auth = (nextAuth && typeof nextAuth === 'object') ? nextAuth : {};
        const flash = getFlashData();
        const study = getStudyData();
        const previousJournalDescriptor = getWpProgressJournalDescriptor();
        if (typeof auth.ajaxUrl !== 'undefined' || typeof auth.ajaxurl !== 'undefined') {
            flash.ajaxurl = sanitizeString(auth.ajaxUrl || auth.ajaxurl || '');
        }
        if (typeof auth.nonce !== 'undefined' || typeof auth.userStudyNonce !== 'undefined') {
            flash.userStudyNonce = sanitizeString(auth.nonce || auth.userStudyNonce || '');
        }
        flash.isUserLoggedIn = typeof auth.isUserLoggedIn === 'undefined'
            ? flash.isUserLoggedIn
            : !!auth.isUserLoggedIn;
        if (typeof auth.progressStorageScope !== 'undefined' || typeof auth.progress_storage_scope !== 'undefined') {
            flash.progressStorageScope = sanitizeString(auth.progressStorageScope || auth.progress_storage_scope || '');
        }
        if (study && typeof study === 'object') {
            study.ajaxUrl = flash.ajaxurl;
            study.nonce = flash.userStudyNonce;
        }
        handleProgressJournalTransition(previousJournalDescriptor);
        savePendingEvents();
        if (queue.length && canSyncNow()) {
            scheduleFlush(80);
        }
        emitDocumentEvent('lltools:offline-auth-context-updated', getSyncState());
        emitSyncStateChanged();
        return getSyncState();
    }

    function trackWordExposure(raw) {
        const entry = raw || {};
        const word = (entry.word && typeof entry.word === 'object') ? entry.word : null;
        const payload = cloneValue((entry.payload && typeof entry.payload === 'object') ? entry.payload : {});
        const promptCardId = resolvePromptCardId(entry, word, payload);
        const wordId = toInt(entry.wordId || entry.word_id || wordIdFromWord(word));
        if (!wordId && !promptCardId) {
            return null;
        }
        if (promptCardId > 0) {
            payload.prompt_card_id = promptCardId;
        }
        const eventId = enqueue({
            event_type: 'word_exposure',
            mode: entry.mode || context.mode,
            word: word,
            word_id: wordId,
            category_id: entry.categoryId || entry.category_id || (word && categoryIdForWord(word)),
            category_name: entry.categoryName || entry.category_name || (word && word.__categoryName) || '',
            wordset_id: entry.wordsetId || entry.wordset_id,
            prompt_card_id: promptCardId,
            payload: payload
        });
        if (eventId) {
            scheduleFlush(entry.flushDelay || 1400, { activity: true });
        }
        return eventId;
    }

    function trackWordOutcome(raw) {
        const entry = raw || {};
        const word = (entry.word && typeof entry.word === 'object') ? entry.word : null;
        const payload = cloneValue((entry.payload && typeof entry.payload === 'object') ? entry.payload : {});
        const promptCardId = resolvePromptCardId(entry, word, payload);
        const wordId = toInt(entry.wordId || entry.word_id || wordIdFromWord(word));
        const hasCorrect = (typeof entry.isCorrect !== 'undefined' || typeof entry.is_correct !== 'undefined');
        if ((!wordId && !promptCardId) || !hasCorrect) {
            return null;
        }
        if (promptCardId > 0) {
            payload.prompt_card_id = promptCardId;
        }
        const eventId = enqueue({
            event_type: 'word_outcome',
            mode: entry.mode || context.mode,
            word: word,
            word_id: wordId,
            category_id: entry.categoryId || entry.category_id || (word && categoryIdForWord(word)),
            category_name: entry.categoryName || entry.category_name || (word && word.__categoryName) || '',
            wordset_id: entry.wordsetId || entry.wordset_id,
            is_correct: typeof entry.isCorrect !== 'undefined' ? entry.isCorrect : entry.is_correct,
            had_wrong_before: entry.hadWrongBefore ?? entry.had_wrong_before,
            prompt_card_id: promptCardId,
            payload: payload
        });
        if (eventId) {
            scheduleFlush(entry.flushDelay || 900, { activity: true });
            try {
                if ($ && typeof $.fn !== 'undefined' && typeof document !== 'undefined') {
                    $(document).trigger('lltools:flashcard-word-outcome-queued', [{
                        event_id: eventId,
                        mode: normalizeMode(entry.mode || context.mode),
                        word_id: wordId,
                        prompt_card_id: promptCardId
                    }]);
                }
            } catch (_) { /* no-op */ }
        }
        return eventId;
    }

    function trackCategoryStudy(raw) {
        const entry = raw || {};
        const categoryId = toInt(entry.categoryId || entry.category_id || categoryNameToId(entry.categoryName || entry.category_name));
        const categoryName = sanitizeString(entry.categoryName || entry.category_name || '');
        if (!categoryId && !categoryName) {
            return null;
        }
        const payload = (entry.payload && typeof entry.payload === 'object') ? cloneValue(entry.payload) : {};
        if (typeof payload.units === 'undefined' && typeof entry.units !== 'undefined') {
            payload.units = Math.max(1, parseInt(entry.units, 10) || 1);
        }
        const eventId = enqueue({
            event_type: 'category_study',
            mode: entry.mode || context.mode || 'listening',
            word_id: entry.wordId || entry.word_id,
            category_id: categoryId,
            category_name: categoryName,
            wordset_id: entry.wordsetId || entry.wordset_id,
            payload: payload
        });
        if (eventId) {
            scheduleFlush(entry.flushDelay || 1400, { activity: true });
        }
        return eventId;
    }

    function trackListeningActivity({categoryName, wordsetId} = {}) {
        // Lesson names can repeat across courses. Only use the current launch's unambiguous ID.
        const courses = toIntList(getFlashData().wordsetIds);
        const sameCourse = courses.length === 1 && courses[0] === resolveWordsetId(wordsetId);
        const eventId = enqueue({
            event_type: 'listening_activity',
            mode: 'listening',
            category_id: sameCourse ? categoryNameToId(categoryName, true) : 0,
            category_name: categoryName,
            wordset_id: wordsetId
        });
        if (eventId) scheduleFlush(800, { activity: true });
        return eventId;
    }

    function trackModeSessionComplete(raw) {
        const entry = raw || {};
        const payload = (entry.payload && typeof entry.payload === 'object') ? cloneValue(entry.payload) : {};
        const categories = resolveCategoryIds(entry.categoryIds || entry.category_ids);
        if (categories.length) {
            payload.category_ids = categories.slice();
        }
        const eventId = enqueue({
            event_type: 'mode_session_complete',
            mode: entry.mode || context.mode,
            category_id: toInt(entry.categoryId || entry.category_id),
            category_name: sanitizeString(entry.categoryName || entry.category_name || ''),
            wordset_id: entry.wordsetId || entry.wordset_id,
            payload: payload
        });
        if (eventId) {
            scheduleFlush(entry.flushDelay || 800, { activity: true });
        }
        return eventId;
    }

    function clearQueue() {
        if (isOfflineRuntime() && !getLocalStore()) {
            return;
        }
        queue = [];
        resetSyncRetryBackoff(true);
        savePendingEvents();
        if (isOfflineRuntime()) {
            emitSyncStateChanged();
        }
    }

    function getSyncState() {
        const store = getLocalStore();
        const session = getSessionStore();
        const connected = !!(session && sanitizeString(session.auth_token));
        const retryAfterMs = getSyncRetryAfterMs();
        return {
            queued: queue.length,
            pending: queue.length + inFlightBatch.length,
            reading_word_progress: wordReadbackBusy,
            queue_at_capacity: queue.length + inFlightBatch.length >= MAX_QUEUE,
            queue_was_truncated: bufferedQueueWasTruncated || !!(store && store.queue_was_truncated),
            local_storage_failed: isOfflineRuntime() && (!store || !session || localStoreWriteFailed || wordPageStorageFailed),
            can_sync: canSyncNow(),
            backing_off: retryAfterMs > 0,
            retry_after_ms: retryAfterMs,
            retry_error: retryAfterMs > 0 ? syncRetryFailureCode : '',
            local_persistence: canPersistLocally(),
            last_synced_at: store ? sanitizeString(store.last_synced_at || '') : '',
            last_sync_error: store ? sanitizeString(store.last_sync_error || '') : '',
            connected: connected,
            device_id: store ? store.device_id : '',
            profile_id: store ? store.profile_id : '',
            auth: {
                token: sanitizeString(session && session.auth_token || ''),
                expires_at: sanitizeString(session && session.expires_at || ''),
                user: session && session.user ? cloneValue(session.user) : {},
                last_sync_at: store ? sanitizeString(store.last_synced_at || '') : '',
                last_error: store ? sanitizeString(store.last_sync_error || '') : ''
            },
            auth_user: session && session.user ? cloneValue(session.user) : {}
        };
    }

    function getLocalIdentity() {
        const store = getLocalStore();
        return store ? {
            device_id: sanitizeString(store.device_id || ''),
            profile_id: sanitizeString(store.profile_id || '')
        } : {
            device_id: '',
            profile_id: ''
        };
    }

    if (canPersistLocally()) {
        getLocalStore();
        const key = wordReadbackKey();
        if (key && root.indexedDB) {
            loadWordReadback(key).then(function (state) {
                if (key === wordReadbackKey() && state.complete && pagedRemoteWords !== state.complete.rows
                    && (!wordReadback || !wordReadback.complete || wordReadback.complete.header.id === state.complete.header.id)) {
                    publishWordReadback(state.complete, true);
                }
            }).catch(function () { /* A new sync can retry unavailable storage. */ });
        }
    } else {
        restoreWpProgressJournal();
    }

    if (typeof document !== 'undefined' && document.addEventListener) {
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        });
    }
    if (root && typeof root.addEventListener === 'function') {
        root.addEventListener('online', function () {
            if (queue.length || (isOfflineRuntime() && hasOfflineSyncSession())) {
                syncFromServer();
            }
        });
    }

    root.LLFlashcards.ProgressTracker = {
        setContext: setContext,
        setAuthContext: setAuthContext,
        setOfflineSyncSession: setOfflineSyncSession,
        clearOfflineSyncSession: clearOfflineSyncSession,
        getOfflineSyncSession: getOfflineSyncSession,
        setOfflineSyncAuth: setOfflineSyncSession,
        clearOfflineSyncAuth: clearOfflineSyncSession,
        flush: flush,
        flushSoon: scheduleFlush,
        syncFromServer: syncFromServer,
        clearQueue: clearQueue,
        getQueueSize: function () { return queue.length; },
        getPendingWordOutcomeIds: getPendingWordOutcomeIds,
        hasPendingWordsetSync: hasPendingWordsetSync,
        getSyncState: getSyncState,
        getOfflineSyncState: getSyncState,
        getLocalIdentity: getLocalIdentity,
        getStoredStudyState: getStoredStudyState,
        saveStudyState: saveStudyState,
        canPersistLocally: canPersistLocally,
        canSyncNow: canSyncNow,
        applyLocalProgressToWords: applyLocalProgressToWords,
        hydrateWords: applyLocalProgressToWords,
        decorateWordsForLocalProgress: applyLocalProgressToWords,
        mergeRemoteProgressRows: mergeRemoteProgressRows,
        collectOfflineWordIds: collectOfflineWordIds,
        normalizeMode: normalizeMode,
        categoryNameToId: categoryNameToId,
        categoryIdForWord: categoryIdForWord,
        trackWordExposure: trackWordExposure,
        trackWordOutcome: trackWordOutcome,
        trackCategoryStudy: trackCategoryStudy,
        trackListeningActivity: trackListeningActivity,
        trackModeSessionComplete: trackModeSessionComplete
    };
})(window, window.jQuery);
