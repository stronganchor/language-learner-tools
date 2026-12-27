(function (root) {
    'use strict';

    const $ = root.jQuery;
    const offlinePayload = (root.llToolsOfflineData && typeof root.llToolsOfflineData === 'object')
        ? root.llToolsOfflineData
        : {};
    const flashcards = (offlinePayload.flashcards && typeof offlinePayload.flashcards === 'object')
        ? offlinePayload.flashcards
        : {};
    const messages = (offlinePayload.messages && typeof offlinePayload.messages === 'object')
        ? offlinePayload.messages
        : {};
    const app = (offlinePayload.app && typeof offlinePayload.app === 'object')
        ? offlinePayload.app
        : {};
    const gamesPayload = (offlinePayload.games && typeof offlinePayload.games === 'object')
        ? offlinePayload.games
        : {};
    const launcherConfig = (app.launcher && typeof app.launcher === 'object')
        ? app.launcher
        : {};
    const syncConfig = Object.assign(
        {},
        (flashcards.offlineSync && typeof flashcards.offlineSync === 'object') ? flashcards.offlineSync : {},
        (app.sync && typeof app.sync === 'object') ? app.sync : {}
    );
    const syncConfigMessages = (syncConfig.messages && typeof syncConfig.messages === 'object')
        ? syncConfig.messages
        : {};
    const modeUi = (flashcards.modeUi && typeof flashcards.modeUi === 'object')
        ? flashcards.modeUi
        : {};
    const documentRef = typeof document !== 'undefined' ? document : null;

    const launcherMessages = {
        selectionLabel: String(messages.offlineSelectCategories || 'Select categories to study together'),
        selectionWords: String(messages.offlineSelectionWords || '%d words'),
        noCategories: String(messages.offlineNoCategories || 'No categories are available in this offline app.'),
        clearSelection: String(messages.offlineClearSelection || 'Clear Selection'),
        selectAll: String(messages.offlineSelectAll || 'Select All'),
        deselectAll: String(messages.offlineDeselectAll || 'Deselect All'),
        modePractice: String(messages.offlineModePractice || 'Practice'),
        modeLearning: String(messages.offlineModeLearning || 'Learn'),
        modeListening: String(messages.offlineModeListening || 'Listen'),
        modeGender: String(messages.offlineModeGender || 'Gender'),
        modeSelfCheck: String(messages.offlineModeSelfCheck || 'Self check'),
        selectCategory: String(messages.offlineSelectCategory || 'Select category: %s'),
        modeCategoryLabel: String(messages.offlineModeCategoryLabel || '%1$s: %2$s'),
        learningUnavailable: String(messages.offlineLearningUnavailable || 'Learning mode is not available for this selection.'),
        genderUnavailable: String(messages.offlineGenderUnavailable || 'Gender mode is not available for this selection.'),
        noMatchingCategories: String(messages.offlineNoMatchingCategories || 'No categories match your search.'),
        noCategoriesSelected: String(messages.noCategoriesSelected || 'Select at least one category.'),
        somethingWentWrong: String(messages.somethingWentWrong || 'Something went wrong')
    };
    const recommendationMessages = {
        loading: String(messages.offlineNextLoading || 'Loading next recommendation...'),
        empty: String(messages.offlineNextEmpty || 'Start with a category below, or connect sync to get the next study step.'),
        ready: String(messages.offlineNextReady || 'Recommended: %1$s in %2$s (%3$d words).'),
        readyNoCount: String(messages.offlineNextReadyNoCount || 'Recommended: %1$s in %2$s.'),
        wordCount: String(messages.offlineNextWords || '%d words')
    };
    const syncMessages = {
        localOnlyLabel: String(syncConfigMessages.localOnlyLabel || 'Local progress only'),
        connectedAsLabel: String(syncConfigMessages.connectedAsLabel || 'Connected as %s'),
        connectButton: String(syncConfigMessages.connectButton || 'Connect account'),
        disconnectButton: String(syncConfigMessages.disconnectButton || 'Disconnect'),
        syncNowButton: String(syncConfigMessages.syncNowButton || 'Sync now'),
        syncPendingLabel: String(syncConfigMessages.syncPendingLabel || '%d pending'),
        syncIdleLabel: String(syncConfigMessages.syncIdleLabel || 'All caught up'),
        syncFailedLabel: String(syncConfigMessages.syncFailedLabel || 'Sync failed. Your local progress is still saved.'),
        syncTimeoutLabel: String(syncConfigMessages.syncTimeoutLabel || 'The request timed out. Please try again.'),
        queueFullLabel: String(syncConfigMessages.queueFullLabel || 'The sync queue is full. Sync your progress before continuing.'),
        queueTruncatedLabel: String(syncConfigMessages.queueTruncatedLabel || 'Some earlier activity could not be kept for sync.'),
        localStorageFailedLabel: String(syncConfigMessages.localStorageFailedLabel || 'Recent progress could not be saved on this device.'),
        syncFormTitle: String(syncConfigMessages.syncFormTitle || 'Connect to Sync'),
        syncIdentifierLabel: String(syncConfigMessages.syncIdentifierLabel || 'Username or email'),
        syncPasswordLabel: String(syncConfigMessages.syncPasswordLabel || 'Password'),
        syncSubmitButton: String(syncConfigMessages.syncSubmitButton || 'Sign in'),
        syncInvalidLoginLabel: String(syncConfigMessages.syncInvalidLoginLabel || launcherMessages.somethingWentWrong),
        syncLoginRateLimitLabel: String(syncConfigMessages.syncLoginRateLimitLabel || launcherMessages.somethingWentWrong),
        syncCancelButton: String(syncConfigMessages.syncCancelButton || 'Cancel'),
        syncSignedOutLabel: String(syncConfigMessages.syncSignedOutLabel || 'Disconnected. The app will keep storing progress locally.'),
        syncInProgressLabel: String(syncConfigMessages.syncInProgressLabel || 'Syncing...'),
        showPasswordLabel: String(syncConfigMessages.showPasswordLabel || 'Show password'),
        hidePasswordLabel: String(syncConfigMessages.hidePasswordLabel || 'Hide password')
    };
    const MODE_ORDER = ['learning', 'practice', 'listening', 'gender', 'self-check'];
    const OFFLINE_STT_MAX_DURATION_SECONDS = 15;
    const OFFLINE_STT_TARGET_SAMPLE_RATE = 16000;
    const OFFLINE_STT_MAX_PCM_SAMPLES = OFFLINE_STT_MAX_DURATION_SECONDS * OFFLINE_STT_TARGET_SAMPLE_RATE;
    const OFFLINE_STT_MAX_BLOB_BYTES = 8 * 1024 * 1024;

    function getProgressTracker() {
        return root.LLFlashcards && root.LLFlashcards.ProgressTracker
            ? root.LLFlashcards.ProgressTracker
            : null;
    }

    function toInt(value) {
        const parsed = parseInt(value, 10);
        return parsed > 0 ? parsed : 0;
    }

    function getOfflineAppStateStorageKey() {
        const wordsetId = toInt(
            (flashcards.userStudyState && flashcards.userStudyState.wordset_id)
            || (Array.isArray(flashcards.wordsetIds) ? flashcards.wordsetIds[0] : 0)
        );
        return 'lltools_offline_app_state_v1::wordset:' + String(wordsetId || 0);
    }

    function loadOfflineAppState() {
        try {
            const raw = root.localStorage.getItem(getOfflineAppStateStorageKey());
            if (!raw) {
                return { selected_category_ids: [] };
            }
            const decoded = JSON.parse(raw);
            if (!decoded || typeof decoded !== 'object') {
                return { selected_category_ids: [] };
            }
            return {
                selected_category_ids: Array.isArray(decoded.selected_category_ids)
                    ? decoded.selected_category_ids.map(toInt).filter(Boolean)
                    : []
            };
        } catch (_) {
            return { selected_category_ids: [] };
        }
    }

    function saveOfflineAppState(nextState) {
        const state = (nextState && typeof nextState === 'object') ? nextState : {};
        const payload = {
            selected_category_ids: Array.isArray(state.selected_category_ids)
                ? state.selected_category_ids.map(toInt).filter(Boolean)
                : []
        };
        try {
            root.localStorage.setItem(getOfflineAppStateStorageKey(), JSON.stringify(payload));
            return true;
        } catch (_) {
            return false;
        }
    }

    function persistSelectedCategoryIds(categoryIds) {
        const normalized = Array.isArray(categoryIds) ? categoryIds.map(toInt).filter(Boolean) : [];
        saveOfflineAppState({ selected_category_ids: normalized });
        if (root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyState) {
            root.llToolsFlashcardsData.userStudyState.category_ids = normalized.slice();
        }
    }

    function applyOfflineStudyState(state) {
        const next = (state && typeof state === 'object') ? state : {};
        if (root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyState) {
            root.llToolsFlashcardsData.userStudyState.wordset_id = toInt(next.wordset_id || root.llToolsFlashcardsData.userStudyState.wordset_id);
            root.llToolsFlashcardsData.userStudyState.category_ids = Array.isArray(next.category_ids)
                ? next.category_ids.map(toInt).filter(Boolean)
                : (root.llToolsFlashcardsData.userStudyState.category_ids || []);
            root.llToolsFlashcardsData.userStudyState.starred_word_ids = Array.isArray(next.starred_word_ids)
                ? next.starred_word_ids.map(toInt).filter(Boolean)
                : (root.llToolsFlashcardsData.userStudyState.starred_word_ids || []);
            root.llToolsFlashcardsData.userStudyState.star_mode = String(next.star_mode || root.llToolsFlashcardsData.userStudyState.star_mode || 'normal');
            root.llToolsFlashcardsData.userStudyState.fast_transitions = !!(next.fast_transitions ?? root.llToolsFlashcardsData.userStudyState.fast_transitions);

            const syncedState = root.llToolsFlashcardsData.userStudyState;
            const starredWordIds = Array.isArray(syncedState.starred_word_ids)
                ? syncedState.starred_word_ids.map(toInt).filter(Boolean)
                : [];
            const starMode = String(syncedState.star_mode || 'normal');
            const fastTransitions = !!syncedState.fast_transitions;

            root.llToolsFlashcardsData.starredWordIds = starredWordIds.slice();
            root.llToolsFlashcardsData.starred_word_ids = starredWordIds.slice();
            root.llToolsFlashcardsData.starMode = starMode;
            root.llToolsFlashcardsData.star_mode = starMode;
            root.llToolsFlashcardsData.fastTransitions = fastTransitions;
            root.llToolsFlashcardsData.fast_transitions = fastTransitions;

            if (root.llToolsStudyPrefs && typeof root.llToolsStudyPrefs === 'object') {
                root.llToolsStudyPrefs.starredWordIds = starredWordIds.slice();
                root.llToolsStudyPrefs.starred_word_ids = starredWordIds.slice();
                root.llToolsStudyPrefs.starMode = starMode;
                root.llToolsStudyPrefs.star_mode = starMode;
                root.llToolsStudyPrefs.fastTransitions = fastTransitions;
                root.llToolsStudyPrefs.fast_transitions = fastTransitions;
            }
        }
        persistSelectedCategoryIds((root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyState && root.llToolsFlashcardsData.userStudyState.category_ids) || []);

        if (documentRef && typeof documentRef.dispatchEvent === 'function') {
            documentRef.dispatchEvent(new CustomEvent('lltools:offline-app-state-updated', {
                detail: {
                    state: (root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyState) || {}
                }
            }));
        }
    }

    root.llToolsFlashcardsData = Object.assign({
        runtimeMode: 'offline',
        plugin_dir: './plugin/',
        mode: 'random',
        quiz_mode: 'practice',
        ajaxurl: '',
        ajaxNonce: '',
        isUserLoggedIn: false,
        userStudyNonce: '',
        wordsetFallback: false,
        wordsetIds: [],
        categories: [],
        categoriesPreselected: false,
        firstCategoryData: [],
        firstCategoryName: '',
        imageSize: 'small',
        maxOptionsOverride: 9,
        userStudyState: {
            wordset_id: 0,
            category_ids: [],
            starred_word_ids: [],
            star_mode: 'normal',
            fast_transitions: false
        },
        availableModes: MODE_ORDER.slice(),
        sessionWordIds: [],
        session_word_ids: [],
        offlineCategoryData: {}
    }, flashcards);

    const storedAppState = loadOfflineAppState();
    if (root.llToolsFlashcardsData && root.llToolsFlashcardsData.userStudyState
        && Array.isArray(storedAppState.selected_category_ids)
        && storedAppState.selected_category_ids.length
    ) {
        root.llToolsFlashcardsData.userStudyState.category_ids = storedAppState.selected_category_ids.slice();
    }

    root.llToolsFlashcardsMessages = Object.assign({}, messages);

    function normalizePreviewItem(previewItem) {
        const source = (previewItem && typeof previewItem === 'object') ? previewItem : {};
        const type = String(source.type || 'text') === 'image' ? 'image' : 'text';

        if (type === 'image') {
            return {
                type: 'image',
                url: String(source.url || ''),
                alt: String(source.alt || ''),
                ratio: String(source.ratio || ''),
                width: Math.max(0, parseInt(source.width, 10) || 0),
                height: Math.max(0, parseInt(source.height, 10) || 0)
            };
        }

        return {
            type: 'text',
            label: String(source.label || '')
        };
    }

    function normalizeCategory(category) {
        const source = (category && typeof category === 'object') ? category : {};
        const preview = Array.isArray(source.preview)
            ? source.preview.map(normalizePreviewItem).filter(function (item) {
                return (item.type === 'image' && item.url !== '') || (item.type === 'text' && item.label !== '');
            })
            : [];

        return {
            id: parseInt(source.id, 10) || 0,
            slug: String(source.slug || ''),
            name: String(source.name || ''),
            translation: String(source.translation || ''),
            mode: String(source.mode || ''),
            option_type: String(source.option_type || ''),
            prompt_type: String(source.prompt_type || ''),
            learning_option_type: String(source.learning_option_type || ''),
            learning_prompt_type: String(source.learning_prompt_type || ''),
            use_titles: !!source.use_titles,
            word_count: Math.max(0, parseInt(source.word_count || source.count, 10) || 0),
            learning_supported: !!source.learning_supported,
            sign_language_mode: !!source.sign_language_mode,
            gender_supported: !!source.gender_supported,
            aspect_bucket: String(source.aspect_bucket || 'no-image'),
            preview_aspect_ratio: String(source.preview_aspect_ratio || ''),
            preview: preview,
            preview_limit: Math.max(1, parseInt(source.preview_limit, 10) || 2),
            has_images: !!source.has_images
        };
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatMessage(template, replacements) {
        let output = String(template || '');
        if (!Array.isArray(replacements) || !replacements.length) {
            return output;
        }

        replacements.forEach(function (value, index) {
            const replacement = String(value);
            output = output.replace(new RegExp('%' + (index + 1) + '\\$s', 'g'), replacement);
            output = output.replace(new RegExp('%' + (index + 1) + '\\$d', 'g'), replacement);
            output = output.replace('%s', replacement);
            output = output.replace('%d', replacement);
        });

        return output;
    }

    function shuffleRows(rows) {
        const copy = Array.isArray(rows) ? rows.slice() : [];
        for (let index = copy.length - 1; index > 0; index -= 1) {
            const nextIndex = Math.floor(Math.random() * (index + 1));
            const current = copy[index];
            copy[index] = copy[nextIndex];
            copy[nextIndex] = current;
        }
        return copy;
    }

    function showAlert(message) {
        if (typeof root.alert === 'function') {
            root.alert(message);
            return;
        }
        if (root.console && typeof root.console.warn === 'function') {
            root.console.warn(message);
        }
    }

    function getOfflineWordsetId() {
        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        const userState = (flashData.userStudyState && typeof flashData.userStudyState === 'object')
            ? flashData.userStudyState
            : {};
        return toInt(
            userState.wordset_id
            || flashData.genderWordsetId
            || (Array.isArray(flashData.wordsetIds) ? flashData.wordsetIds[0] : 0)
        );
    }

    function collectOfflineWordIds(categoryRows) {
        const tracker = root.LLFlashcards && root.LLFlashcards.ProgressTracker;
        if (tracker && typeof tracker.collectOfflineWordIds === 'function') {
            return tracker.collectOfflineWordIds(categoryRows);
        }
        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        const offlineCategoryData = (flashData.offlineCategoryData && typeof flashData.offlineCategoryData === 'object')
            ? flashData.offlineCategoryData
            : {};
        const ids = [];
        const seen = {};

        const collections = Array.isArray(categoryRows) ? [categoryRows] : Object.values(offlineCategoryData);
        collections.forEach(function (rows) {
            if (!Array.isArray(rows)) return;
            rows.forEach(function (word) {
                const wordId = toInt(word && (word.progress_word_id ?? word.id));
                if (!wordId || seen[wordId]) {
                    return;
                }
                seen[wordId] = true;
                ids.push(wordId);
            });
        });

        return ids;
    }

    function buildOfflineSyncApi() {
        const getTracker = function () {
            return root.LLFlashcards && root.LLFlashcards.ProgressTracker
                ? root.LLFlashcards.ProgressTracker
                : null;
        };
        const getPrefsSync = function () {
            return root.LLFlashcards && root.LLFlashcards.OfflineStudyPrefsSync
                ? root.LLFlashcards.OfflineStudyPrefsSync
                : null;
        };

        return {
            configureAuth: function (auth) {
                const tracker = getTracker();
                const prefsSync = getPrefsSync();
                if (tracker && typeof tracker.setAuthContext === 'function') {
                    tracker.setAuthContext(auth || {});
                }

                const syncProgress = tracker && typeof tracker.syncFromServer === 'function'
                    ? tracker.syncFromServer({
                        wordsetId: getOfflineWordsetId(),
                        wordIds: collectOfflineWordIds()
                    })
                    : Promise.resolve({ skipped: true });

                return Promise.resolve(syncProgress).then(function () {
                    if (prefsSync && typeof prefsSync.flush === 'function') {
                        return prefsSync.flush(true);
                    }
                    return { skipped: true };
                }).then(function () {
                    const progressState = tracker && typeof tracker.getSyncState === 'function'
                        ? tracker.getSyncState()
                        : {};
                    const prefsState = prefsSync && typeof prefsSync.getStatus === 'function'
                        ? prefsSync.getStatus()
                        : {};
                    return {
                        progress: progressState,
                        prefs: prefsState
                    };
                });
            },
            flush: function () {
                const tracker = getTracker();
                const prefsSync = getPrefsSync();
                const progressFlush = tracker && typeof tracker.flush === 'function'
                    ? tracker.flush({ wordsetId: getOfflineWordsetId() })
                    : Promise.resolve({ skipped: true });

                return Promise.resolve(progressFlush).then(function (progress) {
                    if (prefsSync && typeof prefsSync.flush === 'function') {
                        return Promise.resolve(prefsSync.flush(false)).then(function (prefs) {
                            return { progress: progress, prefs: prefs };
                        });
                    }
                    return { progress: progress, prefs: { skipped: true } };
                });
            },
            getState: function () {
                const tracker = getTracker();
                const prefsSync = getPrefsSync();
                return {
                    progress: tracker && typeof tracker.getSyncState === 'function'
                        ? tracker.getSyncState()
                        : {},
                    prefs: prefsSync && typeof prefsSync.getStatus === 'function'
                        ? prefsSync.getStatus()
                        : {}
                };
            },
            collectWordIds: collectOfflineWordIds
        };
    }

    function resetLaunchUi() {
        if (!documentRef) {
            return;
        }

        const popup = documentRef.getElementById('ll-tools-flashcard-popup');
        const quizPopup = documentRef.getElementById('ll-tools-flashcard-quiz-popup');
        if (popup) {
            popup.style.display = 'none';
        }
        if (quizPopup) {
            quizPopup.style.display = 'none';
        }
        if (documentRef.body) {
            documentRef.body.classList.remove('ll-tools-flashcard-open');
        }
    }

    function getModeConfig(mode) {
        const fallbacks = {
            learning: { icon: '🎓', svg: '' },
            practice: { icon: '❓', svg: '' },
            listening: { icon: '🎧', svg: '' },
            gender: { icon: '⚥', svg: '' },
            'self-check': { icon: '✔✖', svg: '' }
        };
        const fallback = fallbacks[mode] || fallbacks.practice;
        const source = (modeUi[mode] && typeof modeUi[mode] === 'object') ? modeUi[mode] : {};

        return {
            icon: String(source.icon || fallback.icon || ''),
            svg: String(source.svg || fallback.svg || ''),
            className: String(source.className || (mode + '-mode'))
        };
    }

    function normalizeMode(mode) {
        const normalized = String(mode || '').trim().toLowerCase();
        return MODE_ORDER.indexOf(normalized) !== -1 ? normalized : 'practice';
    }

    function getModeLabel(mode) {
        const normalizedMode = normalizeMode(mode);
        const labelKeyMap = {
            learning: 'modeLearning',
            practice: 'modePractice',
            listening: 'modeListening',
            gender: 'modeGender',
            'self-check': 'modeSelfCheck'
        };
        const launcherLabel = launcherMessages[labelKeyMap[normalizedMode] || 'modePractice'];
        if (launcherLabel) {
            return launcherLabel;
        }
        const modeConfig = (modeUi[normalizedMode] && typeof modeUi[normalizedMode] === 'object')
            ? modeUi[normalizedMode]
            : {};
        const fallback = normalizedMode === 'self-check'
            ? 'Self check'
            : (normalizedMode.charAt(0).toUpperCase() + normalizedMode.slice(1));
        return String(modeConfig.resultsButtonText || modeConfig.switchLabel || fallback);
    }

    function getConfiguredModes(flashData) {
        const raw = (flashData && Array.isArray(flashData.availableModes)) ? flashData.availableModes : MODE_ORDER;
        const normalized = [];
        raw.forEach(function (mode) {
            const nextMode = normalizeMode(mode);
            if (normalized.indexOf(nextMode) === -1) {
                normalized.push(nextMode);
            }
        });
        return normalized.length ? normalized : MODE_ORDER.slice();
    }

    function isModeSupportedForCategory(mode, category, flashData) {
        const normalizedMode = normalizeMode(mode);
        const sourceCategory = (category && typeof category === 'object') ? category : {};
        const data = (flashData && typeof flashData === 'object') ? flashData : {};
        if (normalizedMode === 'learning') {
            return !!sourceCategory.learning_supported;
        }
        if (normalizedMode === 'listening') {
            return !!sourceCategory.listening_supported;
        }
        if (normalizedMode === 'gender') {
            return !!data.genderEnabled && !!sourceCategory.gender_supported;
        }
        return true;
    }

    function isModeSupportedForSelection(mode, selectedCategories, flashData) {
        const categories = Array.isArray(selectedCategories) ? selectedCategories : [];
        if (!categories.length) {
            return false;
        }
        if (normalizeMode(mode) === 'listening') {
            return categories.some(function (category) {
                return isModeSupportedForCategory('listening', category, flashData);
            });
        }
        return categories.every(function (category) {
            return isModeSupportedForCategory(mode, category, flashData);
        });
    }

    function getCardModesForCategory(category, flashData) {
        const configuredModes = getConfiguredModes(flashData);
        const ordered = ['learning', 'practice', 'listening', 'gender', 'self-check'];
        return ordered.filter(function (mode) {
            if (configuredModes.indexOf(mode) === -1) {
                return false;
            }
            if (mode === 'gender' || mode === 'listening') {
                return isModeSupportedForCategory(mode, category, flashData);
            }
            return true;
        });
    }

    function getSelectionModes(categories, flashData) {
        const configuredModes = getConfiguredModes(flashData);
        const hasGender = (Array.isArray(categories) ? categories : []).some(function (category) {
            return !!(category && category.gender_supported);
        });
        return ['learning', 'practice', 'listening', 'gender', 'self-check'].filter(function (mode) {
            if (configuredModes.indexOf(mode) === -1) {
                return false;
            }
            if (mode === 'listening') {
                return isModeSupportedForSelection(mode, categories, flashData);
            }
            if (mode === 'gender') {
                return !!flashData.genderEnabled && hasGender;
            }
            return true;
        });
    }

    function getModeIconMarkup(mode, className) {
        const cfg = getModeConfig(mode);
        const safeClassName = escapeHtml(String(className || 'll-offline-mode-icon'));

        if (cfg.svg) {
            return '<span class="' + safeClassName + '" aria-hidden="true">' + cfg.svg + '</span>';
        }

        return '<span class="' + safeClassName + '" aria-hidden="true">' + escapeHtml(cfg.icon || '') + '</span>';
    }

    function getLauncherCategories(flashData) {
        const normalizedQuizCategories = Array.isArray(flashData.categories)
            ? flashData.categories.map(normalizeCategory).filter(function (category) {
                return category.name !== '';
            })
            : [];
        const quizById = {};
        const quizByName = {};

        normalizedQuizCategories.forEach(function (category) {
            if (category.id > 0) {
                quizById[category.id] = category;
            }
            if (category.name !== '') {
                quizByName[category.name] = category;
            }
        });

        const launcherSource = Array.isArray(launcherConfig.categories) && launcherConfig.categories.length
            ? launcherConfig.categories
            : normalizedQuizCategories;

        return launcherSource.map(function (category) {
            const normalizedLauncherCategory = normalizeCategory(category);
            const fallbackCategory = (normalizedLauncherCategory.id > 0 && quizById[normalizedLauncherCategory.id])
                ? quizById[normalizedLauncherCategory.id]
                : (quizByName[normalizedLauncherCategory.name] || {});
            const mergedCategory = Object.assign({}, fallbackCategory, normalizedLauncherCategory);

            if ((!Array.isArray(mergedCategory.preview) || !mergedCategory.preview.length) && fallbackCategory.preview) {
                mergedCategory.preview = Array.isArray(fallbackCategory.preview)
                    ? fallbackCategory.preview.slice()
                    : [];
            }

            if (!mergedCategory.word_count) {
                mergedCategory.word_count = Math.max(0, parseInt(fallbackCategory.word_count, 10) || 0);
            }

            return normalizeCategory(mergedCategory);
        }).filter(function (category) {
            return category.id > 0 && category.name !== '';
        });
    }

    function uniqueIntList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : []).map(function (value) {
            return parseInt(value, 10) || 0;
        }).filter(function (id) {
            if (!id || seen[id]) {
                return false;
            }
            seen[id] = true;
            return true;
        });
    }

    function normalizeRecommendedMode(mode) {
        const normalized = String(mode || '').trim().toLowerCase();
        if (normalized === 'selfcheck') {
            return 'self-check';
        }
        return MODE_ORDER.indexOf(normalized) !== -1 ? normalized : '';
    }

    function normalizeLauncherSortKey(sortKey) {
        const normalized = String(sortKey || '').trim().toLowerCase();
        if ([
            'default',
            'alpha-asc',
            'alpha-desc',
            'progress-desc',
            'progress-asc',
            'recent-desc',
            'recent-asc'
        ].indexOf(normalized) !== -1) {
            return normalized;
        }
        return 'default';
    }

    function getOfflineLauncherSortStorageKey() {
        return 'lltools_offline_launcher_sort_v1::wordset:' + String(getOfflineWordsetId() || 0);
    }

    function loadOfflineLauncherSortKey() {
        try {
            return normalizeLauncherSortKey(root.localStorage.getItem(getOfflineLauncherSortStorageKey()) || 'default');
        } catch (_) {
            return 'default';
        }
    }

    function saveOfflineLauncherSortKey(sortKey) {
        try {
            root.localStorage.setItem(getOfflineLauncherSortStorageKey(), normalizeLauncherSortKey(sortKey));
        } catch (_) { /* no-op */ }
    }

    function renderPreviewMarkup(category) {
        const previewItems = Array.isArray(category.preview) ? category.preview.slice(0, category.preview_limit || 2) : [];
        const markup = [];
        const limit = Math.max(1, parseInt(category.preview_limit, 10) || 2);

        previewItems.forEach(function (previewItem) {
            if (previewItem.type === 'image' && previewItem.url) {
                const ratioStyle = previewItem.ratio
                    ? ' style="aspect-ratio: ' + escapeHtml(previewItem.ratio) + ' !important;"'
                    : '';
                const widthAttr = previewItem.width > 0 ? ' width="' + previewItem.width + '"' : '';
                const heightAttr = previewItem.height > 0 ? ' height="' + previewItem.height + '"' : '';
                markup.push(
                    '<span class="ll-wordset-preview-item ll-wordset-preview-item--image"' + ratioStyle + '>' +
                        '<img src="' + escapeHtml(previewItem.url) + '" alt="' + escapeHtml(previewItem.alt || '') + '"' + widthAttr + heightAttr + ' loading="lazy" decoding="async">' +
                    '</span>'
                );
                return;
            }

            if (previewItem.type === 'text' && previewItem.label) {
                markup.push(
                    '<span class="ll-wordset-preview-item ll-wordset-preview-item--text">' +
                        '<span class="ll-wordset-preview-text" dir="auto">' + escapeHtml(previewItem.label) + '</span>' +
                    '</span>'
                );
            }
        });

        while (markup.length < limit) {
            markup.push('<span class="ll-wordset-preview-item ll-wordset-preview-item--empty" aria-hidden="true"></span>');
        }

        return markup.join('');
    }

    function renderRecommendedPreviewMarkup(previewItems) {
        const items = Array.isArray(previewItems) ? previewItems.slice(0, 2) : [];
        const markup = [];

        items.forEach(function (previewItem) {
            if (previewItem.type === 'image' && previewItem.url) {
                markup.push(
                    '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--image">' +
                        '<img src="' + escapeHtml(previewItem.url) + '" alt="' + escapeHtml(previewItem.alt || '') + '" loading="lazy" decoding="async">' +
                    '</span>'
                );
                return;
            }

            if (previewItem.type === 'text' && previewItem.label) {
                markup.push(
                    '<span class="ll-wordset-next-thumb ll-wordset-next-thumb--text">' +
                        '<span class="ll-wordset-next-thumb__text" dir="auto">' + escapeHtml(previewItem.label) + '</span>' +
                    '</span>'
                );
            }
        });

        while (markup.length < 2) {
            markup.push('<span class="ll-wordset-next-thumb ll-wordset-next-thumb--empty" aria-hidden="true"></span>');
        }

        return markup.join('');
    }

    function buildSelectionActionMarkup(mode) {
        const label = getModeLabel(mode);
        return getModeIconMarkup(mode, 'll-vocab-lesson-mode-icon') +
            '<span class="ll-vocab-lesson-mode-label">' + escapeHtml(label) + '</span>';
    }

    function buildCategoryActionMarkup(mode, category, flashData) {
        const label = getModeLabel(mode);
        const ariaLabel = formatMessage(launcherMessages.modeCategoryLabel, [label, category.name]);
        const disabled = !isModeSupportedForCategory(mode, category, flashData) ? ' disabled' : '';

        return '<button class="ll-wordset-card__quiz-btn' +
                '" data-ll-offline-category-mode data-mode="' + mode + '" data-cat-id="' + category.id + '"' +
                ' type="button" aria-label="' + escapeHtml(ariaLabel) + '"' + disabled + '>' +
                getModeIconMarkup(mode, 'll-wordset-card__quiz-icon') +
            '</button>';
    }

    function launchOfflineSelection(categoryIds, mode, categories, offlineCategoryData, sessionWordIds, options = {}) {
        const normalizedMode = normalizeMode(mode);
        const wantedLookup = {};
        const wantedIds = Array.isArray(categoryIds) ? categoryIds : [];
        const normalizedSessionWordIds = uniqueIntList(sessionWordIds || []);

        wantedIds.forEach(function (categoryId) {
            const normalizedId = parseInt(categoryId, 10) || 0;
            if (normalizedId > 0) {
                wantedLookup[normalizedId] = true;
            }
        });

        const selectedCategories = categories.filter(function (category) {
            return !!wantedLookup[category.id];
        });

        if (!selectedCategories.length) {
            showAlert(launcherMessages.noCategoriesSelected);
            return;
        }

        if (normalizedMode === 'learning' && !isModeSupportedForSelection('learning', selectedCategories, root.llToolsFlashcardsData)) {
            showAlert(launcherMessages.learningUnavailable);
            return;
        }

        if (normalizedMode === 'gender' && !isModeSupportedForSelection('gender', selectedCategories, root.llToolsFlashcardsData)) {
            showAlert(launcherMessages.genderUnavailable);
            return;
        }

        if (normalizedMode === 'listening' && !isModeSupportedForSelection('listening', selectedCategories, root.llToolsFlashcardsData)) {
            return;
        }

        const firstCategory = selectedCategories[0];
        const firstRows = shuffleRows(offlineCategoryData[firstCategory.name]);
        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        const selectedNames = selectedCategories.map(function (category) {
            return category.name;
        }).filter(Boolean);
        const selectedIds = selectedCategories.map(function (category) {
            return category.id;
        }).filter(function (categoryId) {
            return categoryId > 0;
        });
        const prefs = (root.llToolsStudyPrefs && typeof root.llToolsStudyPrefs === 'object')
            ? root.llToolsStudyPrefs
            : {};
        const starredWordIds = Array.isArray(prefs.starredWordIds)
            ? prefs.starredWordIds.slice()
            : (Array.isArray(flashData.starredWordIds) ? flashData.starredWordIds.slice() : []);
        const starMode = String(prefs.starMode || prefs.star_mode || flashData.starMode || flashData.star_mode || 'normal');
        const fastTransitions = !!(prefs.fastTransitions ?? prefs.fast_transitions ?? flashData.fastTransitions ?? flashData.fast_transitions ?? false);

        flashData.runtimeMode = 'offline';
        flashData.categories = selectedCategories.slice();
        flashData.categoriesPreselected = true;
        flashData.firstCategoryName = String(firstCategory.name || '');
        flashData.firstCategoryData = firstRows;
        flashData.quiz_mode = normalizedMode;
        flashData.availableModes = getConfiguredModes(flashData);
        flashData.offlineCategoryData = offlineCategoryData;
        flashData.sessionWordIds = normalizedSessionWordIds.slice();
        flashData.session_word_ids = normalizedSessionWordIds.slice();
        flashData.userStudyState = Object.assign({}, flashData.userStudyState || {}, {
            wordset_id: Array.isArray(flashData.wordsetIds) && flashData.wordsetIds.length
                ? (parseInt(flashData.wordsetIds[0], 10) || 0)
                : 0,
            starred_word_ids: starredWordIds.slice(),
            star_mode: starMode,
            fast_transitions: fastTransitions
        });
        flashData.starredWordIds = starredWordIds.slice();
        flashData.starred_word_ids = starredWordIds.slice();
        flashData.starMode = starMode;
        flashData.star_mode = starMode;
        flashData.fastTransitions = fastTransitions;
        flashData.fast_transitions = fastTransitions;
        flashData.lastLaunchPlan = {
            mode: normalizedMode,
            category_ids: selectedIds.slice(),
            session_word_ids: normalizedSessionWordIds.slice()
        };
        if (options.learnNewFromGame) {
            // With one new word, Learning borrows choices from this lesson's option pool.
            flashData.lastLaunchPlan.details = { priority_focus: 'new' };
        }
        flashData.last_launch_plan = Object.assign({}, flashData.lastLaunchPlan);
        if (normalizedMode === 'gender') {
            flashData.genderLaunchSource = 'direct';
        }
        root.llToolsFlashcardsData = flashData;
        if (!options.learnNewFromGame) persistSelectedCategoryIds(selectedIds);

        if (root.llToolsStudyPrefs && typeof root.llToolsStudyPrefs === 'object') {
            root.llToolsStudyPrefs.starredWordIds = starredWordIds.slice();
            root.llToolsStudyPrefs.starred_word_ids = starredWordIds.slice();
            root.llToolsStudyPrefs.starMode = starMode;
            root.llToolsStudyPrefs.star_mode = starMode;
            root.llToolsStudyPrefs.fastTransitions = fastTransitions;
            root.llToolsStudyPrefs.fast_transitions = fastTransitions;
        }

        const popup = documentRef ? documentRef.getElementById('ll-tools-flashcard-popup') : null;
        const quizPopup = documentRef ? documentRef.getElementById('ll-tools-flashcard-quiz-popup') : null;
        if (popup) {
            popup.style.display = '';
        }
        if (quizPopup) {
            quizPopup.style.display = '';
        }
        if (documentRef && documentRef.body) {
            documentRef.body.classList.add('ll-tools-flashcard-open');
        }

        if (typeof root.initFlashcardWidget !== 'function') {
            resetLaunchUi();
            showAlert(launcherMessages.somethingWentWrong);
            return;
        }

        let launchResult = null;
        try {
            launchResult = root.initFlashcardWidget(selectedNames, normalizedMode);
        } catch (error) {
            resetLaunchUi();
            if (root.console && typeof root.console.error === 'function') {
                root.console.error('Offline flashcard launch failed.', error);
            }
            showAlert(launcherMessages.somethingWentWrong);
            return;
        }

        if (launchResult && typeof launchResult.catch === 'function') {
            launchResult.catch(function (error) {
                resetLaunchUi();
                if (root.console && typeof root.console.error === 'function') {
                    root.console.error('Offline flashcard launch failed.', error);
                }
                showAlert(launcherMessages.somethingWentWrong);
            });
        }
    }

    function getOfflineGamesViewToggleButtons() {
        return documentRef
            ? Array.prototype.slice.call(documentRef.querySelectorAll('[data-ll-offline-view-toggle]'))
            : [];
    }

    function setOfflineActiveView(nextView) {
        if (!documentRef) {
            return;
        }

        const targetView = String(nextView || 'study');
        Array.prototype.forEach.call(documentRef.querySelectorAll('[data-ll-offline-view]'), function (section) {
            const viewName = String(section.getAttribute('data-ll-offline-view') || '');
            section.hidden = viewName !== targetView;
        });

        getOfflineGamesViewToggleButtons().forEach(function (button) {
            const viewName = String(button.getAttribute('data-target-view') || '');
            button.setAttribute('aria-pressed', viewName === targetView ? 'true' : 'false');
        });
    }

    function blobToBase64(blob) {
        return new Promise(function (resolve, reject) {
            if (!root.FileReader) {
                reject(new Error('file_reader_unavailable'));
                return;
            }

            const reader = new root.FileReader();
            reader.onerror = function () {
                reject(new Error('file_reader_failed'));
            };
            reader.onload = function () {
                const result = String(reader.result || '');
                const commaIndex = result.indexOf(',');
                resolve(commaIndex === -1 ? result : result.slice(commaIndex + 1));
            };
            reader.readAsDataURL(blob);
        });
    }

    function bytesToBase64(bytes) {
        if (!bytes || typeof bytes.length !== 'number') {
            return '';
        }

        let binary = '';
        const chunkSize = 0x2000;
        for (let offset = 0; offset < bytes.length; offset += chunkSize) {
            const chunk = bytes.subarray(offset, Math.min(bytes.length, offset + chunkSize));
            binary += String.fromCharCode.apply(null, Array.prototype.slice.call(chunk));
        }

        if (typeof root.btoa === 'function') {
            return root.btoa(binary);
        }

        throw new Error('base64_encoding_unavailable');
    }

    function decodeAudioDataCompat(audioContext, arrayBuffer) {
        return new Promise(function (resolve, reject) {
            let settled = false;
            function resolveOnce(value) {
                if (!settled) {
                    settled = true;
                    resolve(value);
                }
            }
            function rejectOnce(error) {
                if (!settled) {
                    settled = true;
                    reject(error);
                }
            }

            try {
                const promise = audioContext.decodeAudioData(
                    arrayBuffer,
                    resolveOnce,
                    rejectOnce
                );
                if (promise && typeof promise.then === 'function') {
                    promise.then(resolveOnce).catch(rejectOnce);
                }
            } catch (error) {
                rejectOnce(error);
            }
        });
    }

    function mixAudioBufferToMono(audioBuffer) {
        const frameCount = Math.max(0, Number(audioBuffer && audioBuffer.length) || 0);
        const channelCount = Math.max(1, Number(audioBuffer && audioBuffer.numberOfChannels) || 1);
        const mono = new Float32Array(frameCount);
        if (!frameCount) {
            return mono;
        }

        for (let channelIndex = 0; channelIndex < channelCount; channelIndex += 1) {
            const channelData = audioBuffer.getChannelData(channelIndex);
            for (let frameIndex = 0; frameIndex < frameCount; frameIndex += 1) {
                mono[frameIndex] += channelData[frameIndex] || 0;
            }
        }

        if (channelCount > 1) {
            for (let frameIndex = 0; frameIndex < frameCount; frameIndex += 1) {
                mono[frameIndex] /= channelCount;
            }
        }

        return mono;
    }

    function resampleFloat32Linear(samples, sourceSampleRate, targetSampleRate) {
        const sourceRate = Math.max(1, Number(sourceSampleRate) || 1);
        const targetRate = Math.max(1, Number(targetSampleRate) || 1);
        if (!(samples instanceof Float32Array) || !samples.length || sourceRate === targetRate) {
            return samples instanceof Float32Array ? samples : new Float32Array(0);
        }

        const targetLength = Math.max(1, Math.round(samples.length * (targetRate / sourceRate)));
        const output = new Float32Array(targetLength);
        const ratio = sourceRate / targetRate;

        for (let index = 0; index < targetLength; index += 1) {
            const sourcePosition = index * ratio;
            const leftIndex = Math.floor(sourcePosition);
            const rightIndex = Math.min(samples.length - 1, leftIndex + 1);
            const interpolation = sourcePosition - leftIndex;
            const leftSample = samples[leftIndex] || 0;
            const rightSample = samples[rightIndex] || 0;
            output[index] = (leftSample * (1 - interpolation)) + (rightSample * interpolation);
        }

        return output;
    }

    function float32ToPcm16Base64(samples) {
        const source = samples instanceof Float32Array ? samples : new Float32Array(0);
        const bytes = new Uint8Array(source.length * 2);
        const view = new DataView(bytes.buffer);

        for (let index = 0; index < source.length; index += 1) {
            const value = Math.max(-1, Math.min(1, Number(source[index]) || 0));
            const int16 = value < 0 ? Math.round(value * 0x8000) : Math.round(value * 0x7FFF);
            view.setInt16(index * 2, int16, true);
        }

        return bytesToBase64(bytes);
    }

    function blobToPcmPayload(blob, targetSampleRate) {
        const AudioContextCtor = root.AudioContext || root.webkitAudioContext;
        const desiredSampleRate = Math.max(8000, Number(targetSampleRate) || 16000);
        if (!AudioContextCtor || !blob || typeof blob.arrayBuffer !== 'function') {
            return Promise.reject(new Error('audio_decode_unavailable'));
        }
        if (Number(blob.size) > OFFLINE_STT_MAX_BLOB_BYTES) {
            return Promise.reject(new Error('offline_stt_audio_too_large'));
        }

        const audioContext = new AudioContextCtor();
        return blob.arrayBuffer()
            .then(function (arrayBuffer) {
                return decodeAudioDataCompat(audioContext, arrayBuffer.slice(0));
            })
            .then(function (audioBuffer) {
                const sourceSampleRate = Math.max(1, Number(audioBuffer && audioBuffer.sampleRate) || desiredSampleRate);
                const sourceSampleCount = Math.max(0, Number(audioBuffer && audioBuffer.length) || 0);
                const durationSeconds = Math.max(
                    Number(audioBuffer && audioBuffer.duration) || 0,
                    sourceSampleCount / sourceSampleRate
                );
                if (durationSeconds > OFFLINE_STT_MAX_DURATION_SECONDS) {
                    throw new Error('offline_stt_audio_too_long');
                }
                const monoSamples = mixAudioBufferToMono(audioBuffer);
                const pcmSamples = resampleFloat32Linear(monoSamples, sourceSampleRate, desiredSampleRate);
                if (pcmSamples.length > OFFLINE_STT_MAX_PCM_SAMPLES) {
                    throw new Error('offline_stt_audio_too_long');
                }
                return {
                    pcm16Base64: float32ToPcm16Base64(pcmSamples),
                    sampleRate: desiredSampleRate,
                    channels: 1
                };
            })
            .finally(function () {
                if (audioContext && typeof audioContext.close === 'function') {
                    try {
                        audioContext.close();
                    } catch (_) {
                        // ignore
                    }
                }
            });
    }

    function getEmbeddedSttRuntime() {
        if (root.LLToolsOfflineEmbeddedStt && typeof root.LLToolsOfflineEmbeddedStt === 'object') {
            return root.LLToolsOfflineEmbeddedStt;
        }
        if (root.Capacitor && root.Capacitor.Plugins && root.Capacitor.Plugins.LLToolsOfflineStt) {
            return root.Capacitor.Plugins.LLToolsOfflineStt;
        }
        if (root.LLToolsOfflineAndroid && typeof root.LLToolsOfflineAndroid === 'object') {
            return root.LLToolsOfflineAndroid;
        }
        return null;
    }

    function buildOfflineSpeakingBridge() {
        function resolveEntryModel(entry) {
            if (entry && entry.embedded_model && typeof entry.embedded_model === 'object') {
                return entry.embedded_model;
            }
            if (entry && entry.offline_stt && typeof entry.offline_stt === 'object') {
                return entry.offline_stt;
            }
            return null;
        }

        return {
            checkSpeakingAvailability: function (entry) {
                const model = resolveEntryModel(entry);
                if (!model || !String(model.webPath || '').trim()) {
                    return Promise.resolve(false);
                }

                const runtime = getEmbeddedSttRuntime();
                if (!runtime) {
                    return Promise.resolve(false);
                }

                if (typeof runtime.isEmbeddedSttAvailable === 'function') {
                    try {
                        const result = runtime.isEmbeddedSttAvailable(model);
                        return Promise.resolve(result).then(function (payload) {
                            if (payload && typeof payload === 'object' && Object.prototype.hasOwnProperty.call(payload, 'available')) {
                                return !!payload.available;
                            }
                            return !!payload;
                        }).catch(function () {
                            return false;
                        });
                    } catch (_) {
                        return Promise.resolve(false);
                    }
                }

                return Promise.resolve(
                    typeof runtime.transcribePcm === 'function'
                    || typeof runtime.transcribe === 'function'
                    || typeof runtime.transcribeSpeakingAttempt === 'function'
                    || typeof runtime.transcribeBase64 === 'function'
                );
            },
            transcribeSpeakingAttempt: function (blob, run) {
                const runtime = getEmbeddedSttRuntime();
                const model = run && run.embeddedModel && typeof run.embeddedModel === 'object'
                    ? run.embeddedModel
                    : {};
                if (!runtime) {
                    return Promise.reject(new Error('embedded_stt_unavailable'));
                }
                if (blob && Number(blob.size) > OFFLINE_STT_MAX_BLOB_BYTES) {
                    return Promise.reject(new Error('offline_stt_audio_too_large'));
                }

                if (typeof runtime.transcribePcm === 'function') {
                    return blobToPcmPayload(blob, OFFLINE_STT_TARGET_SAMPLE_RATE).then(function (pcmPayload) {
                        return runtime.transcribePcm({
                            pcm16Base64: pcmPayload.pcm16Base64,
                            sampleRate: pcmPayload.sampleRate,
                            channels: pcmPayload.channels,
                            model: model
                        });
                    });
                }

                if (typeof runtime.transcribe === 'function') {
                    return Promise.resolve(runtime.transcribe({
                        audioBlob: blob,
                        mimeType: blob && blob.type ? String(blob.type) : '',
                        model: model
                    }));
                }

                return blobToBase64(blob).then(function (audioBase64) {
                    if (typeof runtime.transcribeSpeakingAttempt === 'function') {
                        return runtime.transcribeSpeakingAttempt(audioBase64, String(blob.type || ''), String(model.webPath || ''));
                    }
                    if (typeof runtime.transcribeBase64 === 'function') {
                        return runtime.transcribeBase64({
                            audioBase64: audioBase64,
                            mimeType: String(blob.type || ''),
                            model: model
                        });
                    }
                    throw new Error('embedded_stt_unavailable');
                });
            },
            scoreSpeakingAttempt: function (run, transcript) {
                const target = (run && run.prompt && run.prompt.target && typeof run.prompt.target === 'object')
                    ? run.prompt.target
                    : {};
                const targetField = String(run && run.targetField || target.speaking_target_field || '');
                const displayTexts = (target.speaking_display_texts && typeof target.speaking_display_texts === 'object')
                    ? {
                        title: String(target.speaking_display_texts.title || ''),
                        ipa: String(target.speaking_display_texts.ipa || ''),
                        target_text: String(target.speaking_display_texts.target_text || ''),
                        target_field: String(target.speaking_display_texts.target_field || targetField),
                        target_label: String(target.speaking_display_texts.target_label || target.speaking_target_label || '')
                    }
                    : {
                        title: String(target.title || ''),
                        ipa: '',
                        target_text: String(target.speaking_target_text || ''),
                        target_field: targetField,
                        target_label: String(target.speaking_target_label || '')
                    };
                const targetText = String(target.speaking_target_text || displayTexts.target_text || '');
                const scoring = root.LLToolsOfflineSpeakingScore;
                const normalizedTarget = scoring.normalizeSpeakingText(targetText, targetField);
                const normalizedTranscript = scoring.normalizeSpeakingText(transcript, targetField);
                const score = scoring.speakingSimilarityScore(normalizedTarget, normalizedTranscript, targetField);
                return Promise.resolve({
                    word_id: toInt(target.id),
                    target_field: targetField,
                    target_label: String(target.speaking_target_label || displayTexts.target_label || ''),
                    target_text: targetText,
                    normalized_target_text: normalizedTarget,
                    normalized_transcript_text: normalizedTranscript,
                    score: score,
                    bucket: scoring.speakingScoreBucket(score),
                    display_texts: displayTexts,
                    best_correct_audio_url: String(target.speaking_best_correct_audio_url || '')
                });
            }
        };
    }

    function getOfflineGamesCatalog() {
        const base = gamesPayload.catalog || {};
        const flash = root.llToolsFlashcardsData || {};
        const legacyStarter = (flash.categories || []).find(category => category.name === 'Hayvanlar 1');
        const starter = toInt(gamesPayload.starterCategoryId ?? (legacyStarter && legacyStarter.id));
        const progress = collectOfflineWordIds().map(id => ({ id }));
        const tracker = getProgressTracker();
        if (tracker && typeof tracker.applyLocalProgressToWords === 'function') {
            tracker.applyLocalProgressToWords(progress);
        }
        const studied = new Map(progress.filter(word => ['studied', 'mastered'].includes(word.progress_status))
            .map(word => [word.id, word.progress_status]));
        // An exported deck has no current daily board. Only rank cards that
        // pass the local profile's existing study or starter eligibility.
        const starIds = (root.llToolsStudyPrefs && root.llToolsStudyPrefs.starredWordIds)
            || flash.starredWordIds || (flash.userStudyState && flash.userStudyState.starred_word_ids);
        const starred = new Set(Array.isArray(starIds) ? starIds.map(toInt).filter(Boolean) : []);
        function eligible(words, categoryId) {
            return (words || []).filter(word => studied.size
                ? studied.has(toInt(word.id))
                : !!starter && (categoryId === starter || toInt(word.category_id) === starter
                    || (word.category_ids || []).some(id => toInt(id) === starter)))
                .map(word => {
                    const id = toInt(word.id);
                    const status = studied.get(id) || 'new';
                    return Object.assign({}, word, { progress_status: status,
                        game_priority: starred.has(id) ? 2 : (status === 'studied' ? 1 : 0) });
                });
        }
        const catalog = {};
        Object.keys(base).forEach(slug => {
            const entry = base[slug];
            if (slug === 'line-up') {
                const sequences = (entry.sequences || []).map(sequence => {
                    const words = eligible(sequence.words, toInt(sequence.category_id));
                    const cap = toInt(entry.sequence_word_cap) || 24;
                    const ids = new Set(words.slice().sort((a, b) => b.game_priority - a.game_priority)
                        .slice(0, cap).map(word => word.id));
                    const selected = words.filter(word => ids.has(word.id));
                    return Object.assign({}, sequence, { words: selected, word_count: ids.size,
                        game_priority: selected.reduce((sum, word) => sum + word.game_priority, 0),
                        studied_word_count: selected.filter(word => word.progress_status === 'studied').length });
                }).filter(sequence => sequence.word_count >= (toInt(entry.minimum_sequence_length) || 3))
                    .sort((a, b) => b.game_priority - a.game_priority || b.studied_word_count - a.studied_word_count);
                const count = sequences.length;
                catalog[slug] = Object.assign({}, entry, { sequences, available_sequence_count: count,
                    available_word_count: count, launch_sequence_count: Math.min(count, entry.launch_sequence_cap || count),
                    launchable: count > 0 });
                return;
            }
            const words = eligible(entry.words);
            catalog[slug] = Object.assign({}, entry, { words, available_word_count: words.length,
                launch_word_count: Math.min(words.length, entry.launch_word_cap || words.length),
                launchable: words.length >= (toInt(entry.minimum_word_count) || 5) });
        });
        return catalog;
    }

    function initOfflineGames(learnNewWords) {
        if (!documentRef || !gamesPayload || !Object.keys(gamesPayload).length) {
            return;
        }

        const gamesView = documentRef.getElementById('ll-offline-games-view');
        if (!gamesView) {
            return;
        }

        const viewToggleButtons = getOfflineGamesViewToggleButtons();
        const bridge = buildOfflineSpeakingBridge();
        bridge.getCatalog = getOfflineGamesCatalog;
        bridge.learnNewWords = learnNewWords;
        let gamesInitialized = false;

        function ensureGamesInitialized() {
            if (!root.LLWordsetGames || typeof root.LLWordsetGames.init !== 'function') {
                return;
            }
            if (gamesInitialized) {
                if (root.LLWordsetGames.refreshOfflineCatalog) root.LLWordsetGames.refreshOfflineCatalog();
                return;
            }

            const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
                ? root.llToolsFlashcardsData
                : {};
            const categories = Array.isArray(flashData.categories) ? flashData.categories : [];
            root.LLWordsetGames.init(gamesView, {
                runtimeMode: 'offline',
                ajaxUrl: '',
                nonce: '',
                isLoggedIn: true,
                wordsetId: Array.isArray(flashData.wordsetIds) && flashData.wordsetIds.length ? toInt(flashData.wordsetIds[0]) : 0,
                visibleCategoryIds: categories.map(function (category) {
                    return toInt(category && category.id);
                }).filter(Boolean),
                i18n: Object.assign({}, messages, (gamesPayload.i18n && typeof gamesPayload.i18n === 'object') ? gamesPayload.i18n : {}),
                games: gamesPayload,
                offlineBridge: bridge
            });
            gamesInitialized = true;
        }

        viewToggleButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const targetView = String(button.getAttribute('data-target-view') || 'study');
                setOfflineActiveView(targetView);
                if (targetView === 'games') {
                    ensureGamesInitialized();
                }
            });
        });

        if ($) {
            $(documentRef).on('lltools:remote-sync-snapshot lltools:offline-auth-context-updated', function () {
                if (gamesInitialized && !gamesView.hidden) ensureGamesInitialized();
            });
        }

        gamesView.addEventListener('click', function (event) {
            const target = event.target;
            if (!target || typeof target.closest !== 'function') {
                return;
            }

            const backLink = target.closest('[data-ll-wordset-games-back]');
            if (backLink) {
                event.preventDefault();
                setOfflineActiveView('study');
            }
        });
    }

    function initOfflineSyncPanel() {
        if (!documentRef) {
            return;
        }

        const tracker = getProgressTracker();
        const panel = documentRef.getElementById('ll-offline-sync-panel');
        const statusEl = documentRef.getElementById('ll-offline-sync-status');
        const metaEl = documentRef.getElementById('ll-offline-sync-meta');
        const feedbackEl = documentRef.getElementById('ll-offline-sync-feedback');
        const queueWarningEl = documentRef.getElementById('ll-offline-queue-warning');
        const connectButton = documentRef.getElementById('ll-offline-sync-connect');
        const syncNowButton = documentRef.getElementById('ll-offline-sync-now');
        const disconnectButton = documentRef.getElementById('ll-offline-sync-disconnect');
        const sheet = documentRef.getElementById('ll-offline-sync-sheet');
        const form = documentRef.getElementById('ll-offline-sync-form');
        const identifierInput = documentRef.getElementById('ll-offline-sync-identifier');
        const passwordInput = documentRef.getElementById('ll-offline-sync-password');
        const passwordToggle = documentRef.getElementById('ll-offline-sync-password-toggle');
        const cancelButton = documentRef.getElementById('ll-offline-sync-cancel');
        const submitButton = documentRef.getElementById('ll-offline-sync-submit');
        const sheetFeedbackEl = documentRef.getElementById('ll-offline-sync-sheet-feedback');
        const sheetTitleEl = documentRef.getElementById('ll-offline-sync-sheet-title');

        if (!panel || !statusEl || !metaEl || !connectButton || !syncNowButton || !disconnectButton || !sheet
            || !form || !identifierInput || !passwordInput || !passwordToggle || !cancelButton || !submitButton
            || !tracker || typeof tracker.syncFromServer !== 'function' || typeof tracker.setOfflineSyncSession !== 'function'
            || typeof tracker.clearOfflineSyncSession !== 'function' || !syncConfig.enabled
            || !String(syncConfig.ajaxUrl || '').trim()
        ) {
            return;
        }

        connectButton.textContent = syncMessages.connectButton;
        syncNowButton.textContent = syncMessages.syncNowButton;
        disconnectButton.textContent = syncMessages.disconnectButton;
        cancelButton.textContent = syncMessages.syncCancelButton;
        submitButton.textContent = syncMessages.syncSubmitButton;
        if (sheetTitleEl) {
            sheetTitleEl.textContent = syncMessages.syncFormTitle;
        }
        passwordToggle.setAttribute('aria-label', syncMessages.showPasswordLabel);
        panel.hidden = false;
        let sheetReturnFocus = null;
        let loginGeneration = 0;
        let activeLoginRequest = null;
        let stateSnapshotVersion = 0;
        let disconnectedLocally = false;

        function setFeedback(element, message, isError) {
            if (!element) {
                return;
            }
            const text = String(message || '');
            element.hidden = !text;
            element.textContent = text;
            element.setAttribute('role', isError ? 'alert' : 'status');
            element.setAttribute('aria-live', isError ? 'assertive' : 'polite');
            element.style.color = isError ? '#8e2b18' : '#1f5f4a';
        }

        function closeSheet(restoreFocus) {
            loginGeneration += 1;
            if (activeLoginRequest) {
                activeLoginRequest.abort();
                activeLoginRequest = null;
            }
            submitButton.disabled = false;
            sheet.hidden = true;
            setFeedback(sheetFeedbackEl, '', false);
            passwordInput.value = '';
            passwordInput.type = 'password';
            passwordToggle.setAttribute('aria-pressed', 'false');
            passwordToggle.setAttribute('aria-label', syncMessages.showPasswordLabel);
            if (restoreFocus !== false && sheetReturnFocus && typeof sheetReturnFocus.focus === 'function') {
                sheetReturnFocus.focus();
            }
            sheetReturnFocus = null;
        }

        function openSheet() {
            setFeedback(sheetFeedbackEl, '', false);
            sheetReturnFocus = documentRef.activeElement || connectButton;
            sheet.hidden = false;
            if (identifierInput && !identifierInput.value) {
                identifierInput.focus();
            } else {
                passwordInput.focus();
            }
        }

        function updatePanel(info) {
            const state = (info && typeof info === 'object') ? info : tracker.getSyncState();
            const auth = (state.auth && typeof state.auth === 'object') ? state.auth : {};
            const user = (auth.user && typeof auth.user === 'object') ? auth.user : null;
            const connected = !!(state.connected && user && user.id);
            if (connected) disconnectedLocally = false;
            const pending = Math.max(0, parseInt(state.pending, 10) || 0);
            statusEl.textContent = connected
                ? formatMessage(syncMessages.connectedAsLabel, [user.display_name || user.login || ''])
                : syncMessages.localOnlyLabel;

            if (connected && state.reading_word_progress) {
                metaEl.textContent = syncMessages.syncInProgressLabel;
            } else if (pending > 0) {
                metaEl.textContent = formatMessage(syncMessages.syncPendingLabel, [pending]);
            } else if (connected && auth.last_sync_at) {
                metaEl.textContent = syncMessages.syncIdleLabel;
            } else {
                metaEl.textContent = '';
            }

            connectButton.hidden = connected;
            syncNowButton.hidden = !connected;
            disconnectButton.hidden = !connected;

            const queueWarning = [
                state.local_storage_failed && syncMessages.localStorageFailedLabel,
                state.queue_at_capacity && syncMessages.queueFullLabel,
                state.queue_was_truncated && syncMessages.queueTruncatedLabel
            ].filter(Boolean).join(' ');
            if (queueWarningEl && queueWarningEl.textContent !== queueWarning) {
                setFeedback(queueWarningEl, queueWarning, true);
            }
            const syncError = auth.last_error || state.retry_error;
            if (disconnectedLocally) {
                setFeedback(feedbackEl, syncMessages.syncSignedOutLabel, false);
            } else {
                setFeedback(feedbackEl, syncError ? getSyncFailureMessage(syncError, state) : '', !!syncError);
            }
        }

        function getSyncFailureMessage(code, state) {
            if (code === 'request_timeout') {
                return syncMessages.syncTimeoutLabel;
            }
            return state.local_storage_failed ? launcherMessages.somethingWentWrong : syncMessages.syncFailedLabel;
        }

        function postSyncAction(action, payload) {
            const formData = new root.FormData();
            formData.append('action', action);
            Object.keys(payload || {}).forEach(function (key) {
                formData.append(key, String(payload[key] || ''));
            });
            const controller = typeof root.AbortController === 'function' ? new root.AbortController() : null;
            const timeoutMs = Math.max(250, Math.min(120000, toInt(syncConfig.requestTimeoutMs) || 30000));
            let abortRequest = null;
            const request = new Promise(function (resolve, reject) {
                let settled = false;
                let timeoutId = 0;
                const finish = function (error, value) {
                    if (settled) return;
                    settled = true;
                    root.clearTimeout(timeoutId);
                    if (error) reject(error);
                    else resolve(value);
                };
                abortRequest = function () {
                    const error = new Error(launcherMessages.somethingWentWrong);
                    error.llToolsCancelled = true;
                    finish(error);
                    if (controller) controller.abort();
                };
                timeoutId = root.setTimeout(function () {
                    // The deadline covers headers and body parsing, even when
                    // abort is unsupported or the transport ignores its signal.
                    finish(new Error(syncMessages.syncTimeoutLabel));
                    if (controller) controller.abort();
                }, timeoutMs);
                const options = { method: 'POST', body: formData, credentials: 'omit' };
                if (controller) options.signal = controller.signal;
                Promise.resolve().then(function () {
                    if (settled) return;
                    return root.fetch(String(syncConfig.ajaxUrl || ''), options);
                }).then(function (response) {
                    if (settled) return;
                    return response.text().then(function (rawText) {
                        if (settled) return;
                        let parsed = null;
                        try {
                            parsed = rawText ? JSON.parse(rawText) : null;
                        } catch (_) {
                            parsed = null;
                        }
                        if (response.ok && parsed && parsed.success) {
                            finish(null, parsed.data || {});
                            return;
                        }
                        let failureLabel = launcherMessages.somethingWentWrong;
                        if (response.status === 401) {
                            failureLabel = syncMessages.syncInvalidLoginLabel;
                        } else if (response.status === 429) {
                            failureLabel = syncMessages.syncLoginRateLimitLabel;
                        }
                        finish(new Error(failureLabel));
                    });
                }).catch(function () {
                    finish(new Error(launcherMessages.somethingWentWrong));
                });
            });
            request.abort = function () { if (abortRequest) abortRequest(); };
            return request;
        }

        function syncNow(options) {
            const opts = (options && typeof options === 'object') ? options : {};
            const silent = !!opts.silent;
            const generation = loginGeneration;
            const version = stateSnapshotVersion;
            if (!silent) {
                setFeedback(feedbackEl, syncMessages.syncInProgressLabel, false);
            }
            return tracker.syncFromServer({
                wordIds: collectOfflineWordIds()
            }).then(function (result) {
                if (generation !== loginGeneration || result?.stale_context) return result;
                const payload = result && result.data && typeof result.data === 'object' ? result.data : null;
                // The bundled tracker publishes settings before the promise
                // resolves. Only older trackers need the response fallback.
                if (payload && payload.state && version === stateSnapshotVersion) {
                    applyOfflineStudyState(payload.state);
                }
                const state = tracker.getSyncState();
                updatePanel(state);
                if (!silent) {
                    if (result && result.local_storage_failed) {
                        // Older exported shells have no separate queue warning.
                        const message = queueWarningEl && state.local_storage_failed ? '' : syncMessages.localStorageFailedLabel;
                        setFeedback(feedbackEl, message, true);
                    } else if (result && (result.failed || result.partial_failure || result.retryable)) {
                        setFeedback(feedbackEl, getSyncFailureMessage(result.error, state), true);
                    } else if (result && result.in_flight) {
                        setFeedback(feedbackEl, syncMessages.syncInProgressLabel, false);
                    } else if (Math.max(0, parseInt(state.pending, 10) || 0) > 0) {
                        setFeedback(feedbackEl, formatMessage(syncMessages.syncPendingLabel, [state.pending]), false);
                    } else if (result && !result.deferred && !result.skipped) {
                        setFeedback(feedbackEl, syncMessages.syncIdleLabel, false);
                    }
                }
                return result;
            }).catch(function (error) {
                if (generation !== loginGeneration) return { stale_context: true };
                const state = tracker.getSyncState();
                updatePanel(state);
                if (!silent) {
                    setFeedback(feedbackEl, getSyncFailureMessage('', state), true);
                }
                return { failed: true, error: error && error.message ? error.message : 'request_failed' };
            });
        }

        passwordToggle.addEventListener('click', function () {
            const nextVisible = passwordToggle.getAttribute('aria-pressed') !== 'true';
            passwordToggle.setAttribute('aria-pressed', nextVisible ? 'true' : 'false');
            passwordInput.type = nextVisible ? 'text' : 'password';
            passwordToggle.setAttribute('aria-label', nextVisible ? syncMessages.hidePasswordLabel : syncMessages.showPasswordLabel);
        });

        connectButton.addEventListener('click', openSheet);
        cancelButton.addEventListener('click', closeSheet);
        sheet.addEventListener('click', function (event) {
            if (event.target === sheet) {
                closeSheet();
            }
        });
        sheet.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeSheet();
                return;
            }
            if (event.key !== 'Tab') {
                return;
            }

            const focusable = Array.prototype.slice.call(sheet.querySelectorAll(
                'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
            )).filter(function (element) {
                return !element.hidden;
            });
            if (!focusable.length) {
                event.preventDefault();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && documentRef.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && documentRef.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (activeLoginRequest) return;
            setFeedback(sheetFeedbackEl, '', false);
            const identifier = String(identifierInput.value || '').trim();
            const password = String(passwordInput.value || '');
            if (!identifier || !password) {
                setFeedback(sheetFeedbackEl, launcherMessages.somethingWentWrong, true);
                return;
            }

            submitButton.disabled = true;
            const generation = ++loginGeneration;
            const request = postSyncAction(syncConfig.loginAction || 'll_tools_offline_app_login', {
                identifier: identifier,
                password: password,
                device_id: tracker.getSyncState().device_id || '',
                profile_id: tracker.getSyncState().profile_id || ''
            });
            activeLoginRequest = request;
            request.then(function (payload) {
                if (generation !== loginGeneration) return;
                activeLoginRequest = null;
                tracker.setOfflineSyncSession({
                    auth_token: payload.auth_token || '',
                    expires_at: payload.expires_at || '',
                    user: payload.user || null
                });
                closeSheet(false);
                updatePanel();
                return syncNow({ silent: false });
            }).catch(function (error) {
                if (generation !== loginGeneration || (error && error.llToolsCancelled)) return;
                setFeedback(sheetFeedbackEl, error && error.message ? error.message : launcherMessages.somethingWentWrong, true);
            }).finally(function () {
                if (generation !== loginGeneration) return;
                activeLoginRequest = null;
                submitButton.disabled = false;
            });
        });

        syncNowButton.addEventListener('click', function () {
            syncNow({ silent: false });
        });

        disconnectButton.addEventListener('click', function () {
            closeSheet(false);
            const state = tracker.getSyncState();
            const auth = state && state.auth ? state.auth : {};
            const token = String(auth.token || '');
            const clearLocal = function () {
                disconnectedLocally = true;
                tracker.clearOfflineSyncSession();
                updatePanel();
            };

            if (!token) {
                clearLocal();
                return;
            }

            // Local disconnect must not depend on the network, nor may a late
            // response clear a subsequently established session.
            clearLocal();
            postSyncAction(syncConfig.logoutAction || 'll_tools_offline_app_logout', {
                auth_token: token
            }).catch(function () {
                return null;
            });
        });

        if ($ && typeof $.fn !== 'undefined') {
            $(document).on('lltools:offline-sync-state-changed', function (_event, info) {
                updatePanel(info);
            });
            $(document).on('lltools:remote-sync-snapshot', function (_event, payload) {
                if (payload && payload.state && typeof payload.state === 'object') {
                    stateSnapshotVersion++;
                    applyOfflineStudyState(payload.state);
                }
                updatePanel();
            });
        }

        updatePanel();

        const initialState = tracker.getSyncState();
        if (initialState.connected) {
            syncNow({ silent: true });
        }
    }

    function initOfflineLauncher() {
        if (!documentRef) {
            return;
        }

        const rootEl = documentRef.getElementById('ll-tools-flashcard-container');
        const launcherEl = documentRef.getElementById('ll-offline-launcher');
        const gridEl = documentRef.getElementById('ll-offline-category-grid');
        const emptyEl = documentRef.getElementById('ll-offline-category-empty');
        const selectionBarEl = documentRef.getElementById('ll-offline-selection-bar');
        const selectionTextEl = documentRef.getElementById('ll-offline-selection-text');
        const selectAllButton = documentRef.getElementById('ll-offline-select-all');
        const searchInputEl = documentRef.querySelector('[data-ll-offline-category-search]');
        const sortRootEl = documentRef.querySelector('[data-ll-offline-sort-root]');
        const sortToggleEl = documentRef.querySelector('[data-ll-offline-sort-toggle]');
        const sortMenuEl = documentRef.querySelector('[data-ll-offline-sort-menu]');
        const sortOptionEls = sortMenuEl ? Array.prototype.slice.call(sortMenuEl.querySelectorAll('[data-ll-offline-sort-option]')) : [];
        const selectionButtons = {
            learning: documentRef.getElementById('ll-offline-launch-learning-selected'),
            practice: documentRef.getElementById('ll-offline-launch-practice-selected'),
            listening: documentRef.getElementById('ll-offline-launch-listening-selected'),
            gender: documentRef.getElementById('ll-offline-launch-gender-selected'),
            'self-check': documentRef.getElementById('ll-offline-launch-self-check-selected')
        };
        const clearSelectionButton = documentRef.getElementById('ll-offline-selection-clear');
        const nextCardEl = documentRef.getElementById('ll-offline-next-card');
        const nextTextEl = documentRef.getElementById('ll-offline-next-text');
        const nextIconEl = documentRef.getElementById('ll-offline-next-icon');
        const nextPreviewEl = documentRef.getElementById('ll-offline-next-preview');
        const nextCountEl = documentRef.getElementById('ll-offline-next-count');

        if (!rootEl || !launcherEl || !gridEl || !emptyEl || !selectionBarEl || !selectAllButton || !clearSelectionButton) {
            return;
        }

        const flashData = (root.llToolsFlashcardsData && typeof root.llToolsFlashcardsData === 'object')
            ? root.llToolsFlashcardsData
            : {};
        const offlineCategoryData = (flashData.offlineCategoryData && typeof flashData.offlineCategoryData === 'object')
            ? flashData.offlineCategoryData
            : {};
        const categories = getLauncherCategories(flashData).map(function (category, index) {
            const rows = Array.isArray(offlineCategoryData[category.name]) ? offlineCategoryData[category.name] : [];
            const previewText = Array.isArray(category.preview) ? category.preview.map(function (item) {
                return item && item.type === 'text' ? String(item.label || '') : '';
            }).join(' ') : '';
            return Object.assign({}, category, {
                default_order: index,
                // Offline packs already contain these rows. Check once, including legacy
                // packs without metadata and prompt-card audio, without loading any media.
                listening_supported: rows.some(function (row) {
                    if (!row || typeof row !== 'object') return false;
                    if (String(row.audio || '').trim() || String(row.prompt_audio || '').trim()) return true;
                    return Array.isArray(row.audio_files) && row.audio_files.some(function (file) {
                        return !!(file && String(file.url || file.audio || '').trim());
                    });
                }),
                word_ids: collectOfflineWordIds(rows),
                search_text: [
                    String(category.name || ''),
                    String(category.translation || ''),
                    previewText
                ].join(' ').toLowerCase()
            });
        });
        const categoriesById = new Map(categories.map(category => [category.id, category]));
        const categoryMetrics = new Map();
        let visibleCategories = [];
        let selectedIds = [];
        let searchQuery = '';
        let sortKey = loadOfflineLauncherSortKey();
        let nextActivity = null;
        let recommendationQueue = [];
        let wordProgressById = {};
        let categoryProgressById = {};

        function getCategoryById(categoryId) {
            return categoriesById.get(toInt(categoryId)) || null;
        }

        function compareCategoryLabels(left, right) {
            return String(left || '').localeCompare(String(right || ''), undefined, {
                numeric: true,
                sensitivity: 'base'
            });
        }

        // Sorting and card rendering share a single pass over each visible
        // lesson's word IDs until the next full or partial progress snapshot.
        function buildCategoryMetrics(category) {
            if (categoryMetrics.has(category.id)) return categoryMetrics.get(category.id);
            const snapshot = categoryProgressById[category.id] || {};
            let lastSeenAt = String(snapshot.last_seen_at || '').trim();
            const totalWords = Math.max(0, parseInt(category.word_count, 10) || 0);
            let masteredWords = 0;
            let studiedTotal = 0;

            for (const wordId of category.word_ids) {
                const row = wordProgressById[wordId];
                if (!row) continue;
                const candidate = String(row.last_seen_at || row.updated_at || '').trim();
                if (candidate > lastSeenAt) lastSeenAt = candidate;
                const status = String(row.progress_status || '').trim().toLowerCase();
                if (status === 'mastered') masteredWords++;
                if (status === 'mastered' || status === 'studied') studiedTotal++;
            }

            const studiedWords = Math.max(0, studiedTotal - masteredWords);
            const newWords = Math.max(0, totalWords - studiedTotal);
            const progressScore = totalWords > 0
                ? (((masteredWords * 2) + studiedWords) / (totalWords * 2))
                : 0;

            const metrics = {
                total_words: totalWords,
                mastered_words: masteredWords,
                studied_total: studiedTotal,
                studied_words: studiedWords,
                new_words: newWords,
                progress_score: progressScore,
                exposure_total: Math.max(0, parseInt(snapshot.exposure_total, 10) || 0),
                last_seen_at: lastSeenAt
            };
            categoryMetrics.set(category.id, metrics);
            return metrics;
        }

        function buildCategoryProgressMarkup(category) {
            const metrics = buildCategoryMetrics(category);
            const totalWords = Math.max(1, metrics.total_words);
            const masteredPct = Math.max(0, Math.min(100, (metrics.mastered_words * 100) / totalWords));
            const studiedPct = Math.max(0, Math.min(100 - masteredPct, (metrics.studied_words * 100) / totalWords));
            const newPct = Math.max(0, 100 - masteredPct - studiedPct);

            return '' +
                '<div class="ll-wordset-card__progress" aria-hidden="true">' +
                    '<span class="ll-wordset-card__progress-track">' +
                        '<span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--mastered" style="width: ' + masteredPct.toFixed(2) + '%;"></span>' +
                        '<span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--studied" style="width: ' + studiedPct.toFixed(2) + '%;"></span>' +
                        '<span class="ll-wordset-card__progress-segment ll-wordset-card__progress-segment--new" style="width: ' + newPct.toFixed(2) + '%;"></span>' +
                    '</span>' +
                '</div>';
        }

        function getFilteredAndSortedCategories() {
            const query = searchQuery.trim().toLowerCase();
            const filtered = categories.filter(function (category) {
                if (!query) {
                    return true;
                }
                return String(category.search_text || '').indexOf(query) !== -1;
            });

            const normalizedSort = normalizeLauncherSortKey(sortKey);
            if (normalizedSort === 'default') return filtered;
            return filtered.sort(function (left, right) {
                const fallbackCompare = function () {
                    const defaultCompare = (parseInt(left.default_order, 10) || 0) - (parseInt(right.default_order, 10) || 0);
                    if (defaultCompare !== 0) {
                        return defaultCompare;
                    }
                    return compareCategoryLabels(left.name, right.name);
                };

                if (normalizedSort === 'alpha-asc' || normalizedSort === 'alpha-desc') {
                    const alphaCompare = compareCategoryLabels(left.name, right.name);
                    if (alphaCompare !== 0) {
                        return normalizedSort === 'alpha-desc' ? (-1 * alphaCompare) : alphaCompare;
                    }
                    return fallbackCompare();
                }

                const leftMetrics = buildCategoryMetrics(left);
                const rightMetrics = buildCategoryMetrics(right);

                if (normalizedSort === 'progress-desc' || normalizedSort === 'progress-asc') {
                    if (leftMetrics.progress_score !== rightMetrics.progress_score) {
                        return normalizedSort === 'progress-asc'
                            ? (leftMetrics.progress_score - rightMetrics.progress_score)
                            : (rightMetrics.progress_score - leftMetrics.progress_score);
                    }
                    if (leftMetrics.mastered_words !== rightMetrics.mastered_words) {
                        return normalizedSort === 'progress-asc'
                            ? (leftMetrics.mastered_words - rightMetrics.mastered_words)
                            : (rightMetrics.mastered_words - leftMetrics.mastered_words);
                    }
                    if (leftMetrics.studied_total !== rightMetrics.studied_total) {
                        return normalizedSort === 'progress-asc'
                            ? (leftMetrics.studied_total - rightMetrics.studied_total)
                            : (rightMetrics.studied_total - leftMetrics.studied_total);
                    }
                    if (leftMetrics.new_words !== rightMetrics.new_words) {
                        return normalizedSort === 'progress-asc'
                            ? (leftMetrics.new_words - rightMetrics.new_words)
                            : (rightMetrics.new_words - leftMetrics.new_words);
                    }
                    const recentCompare = String(rightMetrics.last_seen_at || '').localeCompare(String(leftMetrics.last_seen_at || ''));
                    if (recentCompare !== 0) {
                        return normalizedSort === 'progress-asc' ? (-1 * recentCompare) : recentCompare;
                    }
                    return fallbackCompare();
                }

                if (normalizedSort === 'recent-desc' || normalizedSort === 'recent-asc') {
                    const recentCompare = String(rightMetrics.last_seen_at || '').localeCompare(String(leftMetrics.last_seen_at || ''));
                    if (recentCompare !== 0) {
                        return normalizedSort === 'recent-asc' ? (-1 * recentCompare) : recentCompare;
                    }
                    if (leftMetrics.exposure_total !== rightMetrics.exposure_total) {
                        return normalizedSort === 'recent-asc'
                            ? (leftMetrics.exposure_total - rightMetrics.exposure_total)
                            : (rightMetrics.exposure_total - leftMetrics.exposure_total);
                    }
                }

                return fallbackCompare();
            });
        }

        function getRecommendationCategories(activity) {
            return uniqueIntList(activity && activity.category_ids).map(getCategoryById).filter(Boolean);
        }

        function normalizeRecommendationActivity(raw) {
            if (!raw || typeof raw !== 'object') {
                return null;
            }

            const mode = normalizeRecommendedMode(raw.mode || '');
            const categoryIds = uniqueIntList(raw.category_ids || []).filter(function (categoryId) {
                return !!getCategoryById(categoryId);
            });
            if (!mode || !categoryIds.length) {
                return null;
            }

            return {
                mode: mode,
                category_ids: categoryIds,
                session_word_ids: uniqueIntList(raw.session_word_ids || []),
                details: (raw.details && typeof raw.details === 'object') ? raw.details : {}
            };
        }

        function buildFallbackRecommendation() {
            if (!categories.length) {
                return null;
            }

            for (let index = 0; index < categories.length; index += 1) {
                if (isModeSupportedForCategory('learning', categories[index], flashData)) {
                    return {
                        mode: 'learning',
                        category_ids: [categories[index].id],
                        session_word_ids: []
                    };
                }
            }

            return {
                mode: 'practice',
                category_ids: [categories[0].id],
                session_word_ids: []
            };
        }

        function recommendationWordCount(activity) {
            const normalized = normalizeRecommendationActivity(activity);
            if (!normalized) {
                return 0;
            }

            if (normalized.session_word_ids.length) {
                return normalized.session_word_ids.length;
            }

            return getRecommendationCategories(normalized).reduce(function (total, category) {
                return total + Math.max(0, parseInt(category.word_count, 10) || 0);
            }, 0);
        }

        function recommendationCategoryText(activity) {
            const normalized = normalizeRecommendationActivity(activity);
            const labels = getRecommendationCategories(normalized).map(function (category) {
                return String(category.name || '').trim();
            }).filter(Boolean);

            if (labels.length) {
                return labels.join(', ');
            }

            return String(messages.categoriesLabel || 'Categories');
        }

        function recommendationPreviewItems(activity) {
            const normalized = normalizeRecommendationActivity(activity);
            const preview = [];
            const seenText = {};

            getRecommendationCategories(normalized).forEach(function (category) {
                (Array.isArray(category.preview) ? category.preview : []).forEach(function (item) {
                    if (preview.length >= 2) {
                        return;
                    }
                    if (item.type === 'image' && item.url) {
                        preview.push({
                            type: 'image',
                            url: String(item.url || ''),
                            alt: String(item.alt || '')
                        });
                        return;
                    }
                    const label = String(item.label || '').trim();
                    if (!label || seenText[label]) {
                        return;
                    }
                    seenText[label] = true;
                    preview.push({
                        type: 'text',
                        label: label
                    });
                });
            });

            return preview;
        }

        function recommendationIsLaunchable(activity) {
            const normalized = normalizeRecommendationActivity(activity);
            if (!normalized) {
                return false;
            }
            const activityCategories = getRecommendationCategories(normalized);
            if (!activityCategories.length) {
                return false;
            }
            if (getConfiguredModes(flashData).indexOf(normalized.mode) === -1) {
                return false;
            }
            return isModeSupportedForSelection(normalized.mode, activityCategories, flashData);
        }

        function resolveRecommendedActivity() {
            const direct = normalizeRecommendationActivity(nextActivity);
            if (recommendationIsLaunchable(direct)) {
                return direct;
            }

            for (let index = 0; index < recommendationQueue.length; index += 1) {
                const queued = normalizeRecommendationActivity(recommendationQueue[index]);
                if (recommendationIsLaunchable(queued)) {
                    return queued;
                }
            }

            const fallback = buildFallbackRecommendation();
            return recommendationIsLaunchable(fallback) ? fallback : null;
        }

        function applyRecommendationPayload(payload) {
            const source = (payload && typeof payload === 'object') ? payload : {};
            if (Object.prototype.hasOwnProperty.call(source, 'next_activity')) {
                nextActivity = normalizeRecommendationActivity(source.next_activity);
            }
            if (Object.prototype.hasOwnProperty.call(source, 'recommendation_queue')) {
                recommendationQueue = (Array.isArray(source.recommendation_queue) ? source.recommendation_queue : []).map(function (item) {
                    return normalizeRecommendationActivity(item);
                }).filter(Boolean);
            }
        }

        function renderRecommendationCard() {
            if (!nextCardEl || !nextTextEl || !nextIconEl || !nextPreviewEl) {
                return;
            }

            const activity = resolveRecommendedActivity();
            const selectionActive = selectedIds.length > 0;
            const launchable = !selectionActive && recommendationIsLaunchable(activity);

            nextCardEl.classList.toggle('is-disabled', !launchable);
            nextCardEl.disabled = !launchable;
            nextCardEl.setAttribute('aria-disabled', launchable ? 'false' : 'true');

            if (!activity) {
                nextTextEl.textContent = recommendationMessages.empty;
                nextIconEl.innerHTML = '';
                nextPreviewEl.innerHTML = renderRecommendedPreviewMarkup([]);
                if (nextCountEl) {
                    nextCountEl.hidden = true;
                    nextCountEl.textContent = '';
                }
                nextCardEl.setAttribute('aria-label', recommendationMessages.empty);
                return;
            }

            const modeLabel = getModeLabel(activity.mode);
            const categoryLabel = recommendationCategoryText(activity);
            const wordCount = recommendationWordCount(activity);
            const ariaLabel = wordCount > 0
                ? formatMessage(recommendationMessages.ready, [modeLabel, categoryLabel, wordCount])
                : formatMessage(recommendationMessages.readyNoCount, [modeLabel, categoryLabel]);

            nextTextEl.innerHTML =
                '<span class="ll-wordset-next-card__line" dir="auto">' + escapeHtml(modeLabel) + '</span>' +
                '<span class="ll-wordset-next-card__line ll-wordset-next-card__line--muted" dir="auto">' + escapeHtml(categoryLabel) + '</span>';
            nextIconEl.innerHTML = getModeIconMarkup(activity.mode, 'll-vocab-lesson-mode-icon');
            nextPreviewEl.innerHTML = renderRecommendedPreviewMarkup(recommendationPreviewItems(activity));
            nextCardEl.setAttribute('aria-label', ariaLabel);

            if (nextCountEl) {
                if (wordCount > 0) {
                    nextCountEl.hidden = false;
                    nextCountEl.textContent = String(wordCount);
                    nextCountEl.setAttribute('title', formatMessage(recommendationMessages.wordCount, [wordCount]));
                } else {
                    nextCountEl.hidden = true;
                    nextCountEl.textContent = '';
                    nextCountEl.removeAttribute('title');
                }
            }
        }

        function applyProgressPayload(payload) {
            const source = (payload && typeof payload === 'object') ? payload : {};
            const nextWordProgress = source.word_progress_partial ? wordProgressById : {};
            if (source.word_progress_partial) {
                (source.scope_word_ids || []).forEach(function (id) { delete nextWordProgress[id]; });
            }
            const rawWordProgress = (source.progress_words && typeof source.progress_words === 'object') ? source.progress_words : {};
            Object.keys(rawWordProgress).forEach(function (wordId) {
                const normalizedWordId = parseInt(wordId, 10) || 0;
                if (normalizedWordId > 0 && rawWordProgress[wordId] && typeof rawWordProgress[wordId] === 'object') {
                    nextWordProgress[normalizedWordId] = rawWordProgress[wordId];
                }
            });
            wordProgressById = nextWordProgress;

            const nextCategoryProgress = {};
            const rawCategoryProgress = (source.category_progress && typeof source.category_progress === 'object') ? source.category_progress : {};
            Object.keys(rawCategoryProgress).forEach(function (categoryId) {
                const normalizedCategoryId = parseInt(categoryId, 10) || 0;
                if (normalizedCategoryId > 0 && rawCategoryProgress[categoryId] && typeof rawCategoryProgress[categoryId] === 'object') {
                    nextCategoryProgress[normalizedCategoryId] = rawCategoryProgress[categoryId];
                }
            });
            categoryProgressById = nextCategoryProgress;
            categoryMetrics.clear();
        }

        function closeSortMenu() {
            if (!sortRootEl || !sortToggleEl || !sortMenuEl) {
                return;
            }
            sortRootEl.classList.remove('is-open');
            sortToggleEl.setAttribute('aria-expanded', 'false');
            sortMenuEl.hidden = true;
        }

        function openSortMenu() {
            if (!sortRootEl || !sortToggleEl || !sortMenuEl) {
                return;
            }
            sortRootEl.classList.add('is-open');
            sortToggleEl.setAttribute('aria-expanded', 'true');
            sortMenuEl.hidden = false;
        }

        function syncSortUi() {
            if (!sortRootEl || !sortToggleEl || !sortMenuEl || !sortOptionEls.length) {
                return;
            }
            const normalizedSort = normalizeLauncherSortKey(sortKey);
            sortRootEl.classList.toggle('has-custom-sort', normalizedSort !== 'default');
            sortOptionEls.forEach(function (optionEl) {
                const optionSort = normalizeLauncherSortKey(optionEl.getAttribute('data-ll-offline-sort-option') || 'default');
                const isActive = optionSort === normalizedSort;
                optionEl.setAttribute('aria-checked', isActive ? 'true' : 'false');
                optionEl.classList.toggle('is-active', isActive);
            });
        }

        function setSortKey(nextSort) {
            sortKey = normalizeLauncherSortKey(nextSort);
            saveOfflineLauncherSortKey(sortKey);
            syncSortUi();
            renderCategoryCards();
        }

        function setModeButtonDisabled(buttonEl, disabled) {
            if (!buttonEl) {
                return;
            }

            buttonEl.disabled = !!disabled;
            buttonEl.setAttribute('aria-disabled', disabled ? 'true' : 'false');
            buttonEl.classList.toggle('is-disabled', !!disabled);
        }

        function syncSelectionButtons(selectedCategories) {
            const modes = getSelectionModes(selectedCategories.length ? selectedCategories : categories, flashData);
            Object.keys(selectionButtons).forEach(function (mode) {
                const buttonEl = selectionButtons[mode];
                if (!buttonEl) {
                    return;
                }
                const visible = modes.indexOf(mode) !== -1;
                buttonEl.hidden = !visible;
                if (!visible) {
                    return;
                }
                buttonEl.innerHTML = buildSelectionActionMarkup(mode);
                setModeButtonDisabled(buttonEl, !isModeSupportedForSelection(mode, selectedCategories, flashData));
            });
        }

        function setSelectedIds(nextIds, persist = true) {
            const wanted = new Set(uniqueIntList(nextIds));
            selectedIds = categories.filter(category => wanted.has(category.id)).map(category => category.id);
            if (persist) persistSelectedCategoryIds(selectedIds);
        }

        function toggleVisibleSelections() {
            const visible = new Set(visibleCategories.map(category => category.id));
            const selected = new Set(selectedIds);
            const allSelected = visibleCategories.every(category => selected.has(category.id));
            setSelectedIds(allSelected
                ? selectedIds.filter(id => !visible.has(id))
                : selectedIds.concat([...visible]));
        }

        function syncSelectionUi() {
            const selectedCategories = selectedIds.map(getCategoryById);
            const selected = new Set(selectedIds);
            for (const input of gridEl.querySelectorAll('[data-ll-offline-category-select]')) {
                input.checked = selected.has(toInt(input.getAttribute('data-cat-id')));
            }
            const selectedCount = selectedCategories.length;
            const selectedWordCount = selectedCategories.reduce(function (total, category) {
                return total + Math.max(0, parseInt(category.word_count, 10) || 0);
            }, 0);
            const selectionActive = selectedCount > 0;
            const allSelected = visibleCategories.length > 0 && visibleCategories.every(category => selected.has(category.id));

            launcherEl.classList.toggle('ll-wordset-selection-active', selectionActive);
            rootEl.classList.toggle('ll-wordset-selection-active', selectionActive);
            selectionBarEl.hidden = !selectionActive;

            if (selectionTextEl) {
                selectionTextEl.textContent = selectionActive
                    ? formatMessage(launcherMessages.selectionWords, [selectedWordCount])
                    : launcherMessages.selectionLabel;
            }

            selectAllButton.textContent = allSelected ? launcherMessages.deselectAll : launcherMessages.selectAll;
            selectAllButton.hidden = visibleCategories.length < 2;
            selectAllButton.disabled = visibleCategories.length < 1;
            selectAllButton.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
            syncSelectionButtons(selectedCategories);
            renderRecommendationCard();
        }

        function renderCategoryCards() {
            visibleCategories = getFilteredAndSortedCategories();

            if (!visibleCategories.length) {
                emptyEl.hidden = false;
                emptyEl.textContent = categories.length && searchQuery.trim() !== ''
                    ? launcherMessages.noMatchingCategories
                    : launcherMessages.noCategories;
                gridEl.innerHTML = '';
                syncSelectionUi();
                return;
            }

            emptyEl.hidden = true;
            gridEl.innerHTML = visibleCategories.map(function (category) {
                const selectLabel = formatMessage(launcherMessages.selectCategory, [category.name]);
                const previewStyle = category.preview_aspect_ratio
                    ? ' style="--ll-wordset-preview-aspect: ' + escapeHtml(category.preview_aspect_ratio) + ';"'
                    : '';

                return '' +
                    '<article class="ll-wordset-card" role="listitem" data-category-id="' + category.id + '" data-cat-id="' + category.id + '" data-word-count="' + category.word_count + '">' +
                        '<div class="ll-wordset-card__top">' +
                            '<label class="ll-wordset-card__select" aria-label="' + escapeHtml(selectLabel) + '">' +
                                '<input type="checkbox" value="' + category.id + '" data-ll-offline-category-select data-cat-id="' + category.id + '">' +
                                '<span class="ll-wordset-card__select-box" aria-hidden="true"></span>' +
                            '</label>' +
                            '<div class="ll-wordset-card__heading">' +
                                '<h2 class="ll-wordset-card__title">' + escapeHtml(category.name) + '</h2>' +
                            '</div>' +
                            '<span class="ll-wordset-card__hide-spacer" aria-hidden="true"></span>' +
                        '</div>' +
                        '<div class="ll-wordset-card__lesson-link">' +
                            '<div class="ll-wordset-card__preview ' + (category.has_images ? 'has-images' : 'has-text') + '"' + previewStyle + '>' +
                                renderPreviewMarkup(category) +
                            '</div>' +
                        '</div>' +
                        buildCategoryProgressMarkup(category) +
                        '<div class="ll-wordset-card__quiz-actions">' +
                            getCardModesForCategory(category, flashData).map(function (mode) {
                                return buildCategoryActionMarkup(mode, category, flashData);
                            }).join('') +
                        '</div>' +
                    '</article>';
            }).join('');

            syncSelectionUi();
        }

        launcherEl.addEventListener('change', function (event) {
            const target = event.target;
            if (!target || typeof target.matches !== 'function' || !target.matches('[data-ll-offline-category-select]')) {
                return;
            }

            const categoryId = parseInt(target.getAttribute('data-cat-id') || '', 10) || 0;
            if (!categoryId) {
                return;
            }

            if (target.checked) {
                if (selectedIds.indexOf(categoryId) === -1) {
                    selectedIds.push(categoryId);
                }
            } else {
                selectedIds = selectedIds.filter(function (selectedId) {
                    return selectedId !== categoryId;
                });
            }

            setSelectedIds(selectedIds);

            syncSelectionUi();
        });

        launcherEl.addEventListener('click', function (event) {
            const target = event.target;
            const isElement = target && typeof target.closest === 'function';
            if (!isElement) {
                return;
            }

            const categoryModeButton = target.closest('[data-ll-offline-category-mode]');
            if (categoryModeButton) {
                const categoryId = parseInt(categoryModeButton.getAttribute('data-cat-id') || '', 10) || 0;
                if (!categoryId) {
                    return;
                }
                launchOfflineSelection([categoryId], categoryModeButton.getAttribute('data-mode') || 'practice', categories, offlineCategoryData);
                return;
            }

            const selectedModeButton = target.closest('[data-ll-offline-launch-selected]');
            if (selectedModeButton) {
                launchOfflineSelection(selectedIds.slice(), selectedModeButton.getAttribute('data-mode') || 'practice', categories, offlineCategoryData);
                return;
            }

            if (target.closest('[data-ll-offline-next]')) {
                const activity = resolveRecommendedActivity();
                if (!recommendationIsLaunchable(activity)) {
                    return;
                }
                launchOfflineSelection(
                    activity.category_ids || [],
                    activity.mode || 'practice',
                    categories,
                    offlineCategoryData,
                    activity.session_word_ids || []
                );
                return;
            }

            if (target.closest('#ll-offline-selection-clear')) {
                setSelectedIds([]);
                syncSelectionUi();
                return;
            }

            if (target.closest('#ll-offline-select-all')) {
                toggleVisibleSelections();
                syncSelectionUi();
            }
        });

        documentRef.addEventListener('lltools:offline-app-state-updated', function (event) {
            const detail = event && event.detail && typeof event.detail === 'object' ? event.detail : {};
            const state = detail.state && typeof detail.state === 'object' ? detail.state : {};
            setSelectedIds(state.category_ids, false);
            syncSelectionUi();
        });

        if (searchInputEl) {
            searchInputEl.addEventListener('input', function (event) {
                const target = event && event.target ? event.target : null;
                searchQuery = String(target && target.value ? target.value : '');
                renderCategoryCards();
            });
        }

        if (sortToggleEl && sortMenuEl) {
            sortToggleEl.addEventListener('click', function () {
                if (sortMenuEl.hidden) {
                    openSortMenu();
                } else {
                    closeSortMenu();
                }
            });
        }

        if (sortMenuEl) {
            sortMenuEl.addEventListener('click', function (event) {
                const target = event.target;
                const optionEl = target && typeof target.closest === 'function'
                    ? target.closest('[data-ll-offline-sort-option]')
                    : null;
                if (!optionEl) {
                    return;
                }
                setSortKey(optionEl.getAttribute('data-ll-offline-sort-option') || 'default');
                closeSortMenu();
            });
        }

        documentRef.addEventListener('click', function (event) {
            if (!sortRootEl) {
                return;
            }
            const target = event.target;
            if (target && typeof target.closest === 'function' && target.closest('[data-ll-offline-sort-root]')) {
                return;
            }
            closeSortMenu();
        });

        if ($ && typeof $.fn !== 'undefined') {
            $(document).on('lltools:remote-sync-snapshot', function (_event, payload) {
                applyProgressPayload(payload);
                applyRecommendationPayload(payload);
                renderCategoryCards();
            });
        }

        setSelectedIds(flashData.userStudyState?.category_ids, false);
        syncSortUi();
        renderCategoryCards();

        return function learnNewWords({ slug, categoryIds } = {}) {
            if (slug !== 'bubble-pop' && slug !== 'space-shooter') return;
            setOfflineActiveView('study');
            if (!getConfiguredModes(flashData).includes('learning') || typeof root.initFlashcardWidget !== 'function') return;

            const tracker = getProgressTracker();
            const prefs = root.llToolsStudyPrefs || {};
            const starMode = prefs.starMode || prefs.star_mode || flashData.starMode || flashData.star_mode;
            const onlyStarred = starMode === 'only'
                ? new Set(uniqueIntList(prefs.starredWordIds || flashData.starredWordIds))
                : null;
            // A starter game can contain unstudied words. Prefer a different exported
            // lesson, then try the played lessons if they still have new vocabulary.
            const played = new Set(uniqueIntList(categoryIds));
            const candidates = categories.filter(category => isModeSupportedForCategory('learning', category, flashData))
                .sort((a, b) => Number(played.has(a.id)) - Number(played.has(b.id)));
            const setSize = 12; // One regular Learning set.
            const batchSize = 4 * setSize;
            for (const category of candidates) {
                const rows = offlineCategoryData[category.name];
                if (!Array.isArray(rows) || rows.length < 2) continue;
                const fresh = new Set();
                // Check local progress in small batches without modifying the pack.
                // Linked prompts share the answer word's progress and session slot.
                for (let start = 0; start < rows.length && fresh.size < setSize; start += batchSize) {
                    const targets = rows.slice(start, start + batchSize).filter(row => row
                        && (!onlyStarred || onlyStarred.has(toInt(row.id)))
                        && !root.LLFlashcards?.Selection?.isWordBlockedFromPromptRounds?.(row));
                    const progress = collectOfflineWordIds(targets).map(id => ({ id }));
                    tracker?.applyLocalProgressToWords?.(progress);
                    for (const word of progress) {
                        const status = word.progress_status || wordProgressById[word.id]?.progress_status || 'new';
                        if (status === 'new') fresh.add(word.id);
                        if (fresh.size === setSize) break;
                    }
                }
                if (!fresh.size) continue;
                launchOfflineSelection([category.id], 'learning', categories, offlineCategoryData, [...fresh], { learnNewFromGame: true });
                return;
            }
        };
    }

    if (documentRef) {
        documentRef.documentElement.classList.add('ll-tools-offline-runtime');
        if (documentRef.title && app.title) {
            documentRef.title = String(app.title);
        }

        const title = documentRef.querySelector('.ll-offline-app-title');
        if (title && app.title) {
            title.textContent = String(app.title);
        }

        const wordset = documentRef.querySelector('.ll-offline-app-wordset');
        if (wordset && app.wordsetName) {
            wordset.textContent = String(app.wordsetName);
        }

        const rootEl = documentRef.getElementById('ll-tools-flashcard-container');
        if (rootEl) {
            rootEl.setAttribute('data-wordset', String(root.llToolsFlashcardsData.wordset || ''));
            rootEl.setAttribute('data-wordset-fallback', root.llToolsFlashcardsData.wordsetFallback ? '1' : '0');
        }

        initOfflineSyncPanel();
        const learnNewWords = initOfflineLauncher();
        initOfflineGames(learnNewWords);
        setOfflineActiveView('study');
    }

    root.LLToolsOfflineSync = buildOfflineSyncApi();
    if (root.llToolsFlashcardsData && root.llToolsFlashcardsData.isUserLoggedIn) {
        try {
            root.LLToolsOfflineSync.configureAuth({
                ajaxUrl: root.llToolsFlashcardsData.ajaxurl || '',
                nonce: root.llToolsFlashcardsData.userStudyNonce || '',
                isUserLoggedIn: !!root.llToolsFlashcardsData.isUserLoggedIn
            });
        } catch (_) { /* no-op */ }
    }
})(window);
