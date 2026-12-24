/**
 * flashcard-options.js
 *
 * Manages the configuration and dynamic adjustment of flashcard options based on user interactions and quiz performance.
 */
(function ($) {
    const Util = (window.LLFlashcards = window.LLFlashcards || {}).Util || {};
    /**
     * FlashcardOptions Module
     *
     * Handles the logic for determining the number of options per flashcard round, enforcing limits, and adjusting based on user performance.
     */

    const IMAGE_SIZE_OPTIONS = ['small', 'medium', 'large'];
    const baseImageSize = (function () {
        const configured = (window.llToolsFlashcardsData && window.llToolsFlashcardsData.imageSize) || 'small';
        return IMAGE_SIZE_OPTIONS.includes(configured) ? configured : 'small';
    })();

    function normalizeCategoryLookupKey(value) {
        return String(value || '').trim().toLowerCase();
    }

    function findCategoryConfigFallback(categoryName) {
        const target = normalizeCategoryLookupKey(categoryName);
        const categories = (window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.categories))
            ? window.llToolsFlashcardsData.categories
            : [];
        if (!target) {
            return null;
        }

        for (let idx = 0; idx < categories.length; idx += 1) {
            const category = categories[idx];
            if (!category || typeof category !== 'object') {
                continue;
            }

            const name = normalizeCategoryLookupKey(category.name);
            const slug = normalizeCategoryLookupKey(category.slug);
            if ((slug && slug === target) || (name && name === target)) {
                return category;
            }
        }

        return null;
    }

    function determineResponsiveImageSize(baseSize) {
        if (typeof window === 'undefined') {
            return baseSize;
        }

        const docEl = (typeof document !== 'undefined' && document.documentElement)
            ? document.documentElement
            : { clientWidth: 0, clientHeight: 0 };
        const viewportWidth = Math.max(0, window.innerWidth || docEl.clientWidth || 0);
        const viewportHeight = Math.max(0, window.innerHeight || docEl.clientHeight || 0);

        if (!viewportWidth || !viewportHeight) {
            return baseSize;
        }

        const minDimension = Math.min(viewportWidth, viewportHeight);
        const viewportArea = viewportWidth * viewportHeight;

        let adjusted = baseSize;

        if (adjusted === 'large' && (minDimension <= 420 || viewportArea <= 240000)) {
            adjusted = 'medium';
        }

        if ((adjusted === 'medium' && (minDimension <= 360 || viewportArea <= 180000))
            || (baseSize === 'large' && (minDimension <= 360 || viewportArea <= 180000))) {
            adjusted = 'small';
        }

        return adjusted;
    }

    function applyResponsiveImageSize() {
        const effectiveSize = determineResponsiveImageSize(baseImageSize);
        if (window.llToolsFlashcardsData) {
            window.llToolsFlashcardsData.baseImageSize = baseImageSize;
            window.llToolsFlashcardsData.effectiveImageSize = effectiveSize;
            window.llToolsFlashcardsData.imageSize = effectiveSize;
        }
        return effectiveSize;
    }

    (function scheduleResponsiveImageSize() {
        applyResponsiveImageSize();
        setTimeout(applyResponsiveImageSize, 0);

        if (typeof document !== 'undefined') {
            const reapply = applyResponsiveImageSize;
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', reapply);
            } else {
                setTimeout(reapply, 0);
            }
        }

        if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
            let resizeTimer = null;
            window.addEventListener('resize', function () {
                if (resizeTimer) clearTimeout(resizeTimer);
                resizeTimer = setTimeout(function () {
                    resizeTimer = null;
                    applyResponsiveImageSize();
                }, 150);
            });
        }
    })();

    const FlashcardOptions = (function () {
        // Constants for option limits
        const MINIMUM_NUMBER_OF_OPTIONS = 2;
        const MAXIMUM_NUMBER_OF_OPTIONS = (llToolsFlashcardsData.maxOptionsOverride) ? parseInt(llToolsFlashcardsData.maxOptionsOverride, 10) : 9;
        const MAXIMUM_TEXT_OPTIONS = 4; // Limit text-based quizzes to 4 options per round
        const MAX_ROWS = 3;
        const MAX_TEXT_CARD_WIDTH = 200;

        // Internal state
        let defaultNumberOfOptions = 2; // Default value for number of options
        const categoryOptionsCount = {}; // Tracks the current effective option count for each category

        function clampOptionsCount(count) {
            const parsed = parseInt(count, 10);
            const fallback = parseInt(defaultNumberOfOptions, 10);
            const normalized = Number.isFinite(parsed)
                ? parsed
                : (Number.isFinite(fallback) ? fallback : MINIMUM_NUMBER_OF_OPTIONS);
            return Math.min(Math.max(MINIMUM_NUMBER_OF_OPTIONS, normalized), MAXIMUM_NUMBER_OF_OPTIONS);
        }

        function resetCategoryOptionsCount() {
            Object.keys(categoryOptionsCount).forEach(function (categoryName) {
                delete categoryOptionsCount[categoryName];
            });
        }

        function parseNonNegativeInteger(value) {
            const parsed = parseInt(value, 10);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        }

        function getSeededCategoryOptionCount(categoryName) {
            return checkMinMax(defaultNumberOfOptions, categoryName);
        }

        function getWordProgressCoverage(word) {
            if (!word || typeof word !== 'object') {
                return 0;
            }

            // Prefer the overall persisted coverage snapshot, but keep in-session practice
            // exposure growth as a live fallback until the next page refresh.
            return Math.max(
                parseNonNegativeInteger(word.progress_total_coverage),
                parseNonNegativeInteger(word.practice_exposure_count)
            );
        }

        function getWordProgressStatus(word) {
            const rawStatus = String(word && word.progress_status || '').trim().toLowerCase();
            const coverage = getWordProgressCoverage(word);

            if (rawStatus === 'mastered') {
                return 'mastered';
            }
            if (rawStatus === 'studied') {
                return 'studied';
            }
            if (coverage > 0) {
                return 'studied';
            }
            return 'new';
        }

        function getProgressDrivenOptionCount(categoryName, targetWord) {
            const seededCount = getSeededCategoryOptionCount(categoryName);
            if (!targetWord || typeof targetWord !== 'object') {
                return seededCount;
            }

            const effectiveMax = checkMinMax(MAXIMUM_NUMBER_OF_OPTIONS, categoryName);
            const progressStatus = getWordProgressStatus(targetWord);
            const progressCoverage = getWordProgressCoverage(targetWord);

            if (progressStatus === 'mastered') {
                return effectiveMax;
            }

            // Grow newly studied words one option at a time as the learner accumulates
            // real interactions, then let higher-coverage studied words stay at the cap.
            const grownCount = MINIMUM_NUMBER_OF_OPTIONS + progressCoverage;
            return checkMinMax(Math.max(seededCount, grownCount), categoryName);
        }

        function isForcedReplayTarget(targetWord) {
            return !!(targetWord && targetWord.__practiceForcedReplay);
        }

        function getEffectiveOptionCount(categoryName, targetWord) {
            const progressedCount = getProgressDrivenOptionCount(categoryName, targetWord);
            if (!isForcedReplayTarget(targetWord)) {
                return progressedCount;
            }

            // Wrong-answer replays should ease the next round instead of adding a
            // new distractor because the word was just seen again.
            return checkMinMax(Math.max(MINIMUM_NUMBER_OF_OPTIONS, progressedCount - 1), categoryName);
        }

        /**
         * Helper function to get the maximum card size based on the plugin's imageSize setting.
         *
         * @returns {number} The maximum card size in pixels.
         */
        function getMaxCardSize() {
            switch (llToolsFlashcardsData.imageSize) {
                case 'medium':
                    return 200;
                case 'large':
                    return 250;
                default:
                    return 150;  // small
            }
        }

        function getOptionCardHeightFallback(cardWidth, mode, $cards) {
            const normalizedMode = String(mode || '').trim().toLowerCase();
            const hasImageCaptionCard = !!($cards && $cards.filter('.ll-answer-option-image-caption-card').length);

            if (normalizedMode === 'image_text_translation' || hasImageCaptionCard) {
                return cardWidth + 68;
            }

            return cardWidth;
        }

        function withMeasuredCards($cards, measure) {
            // Measure the whole hidden round in its real flex layout. Moving one card
            // offscreen changes its available width and can hide caption wrapping.
            const previous = $cards.toArray().map(function (card) {
                const saved = { card: card, display: card.style.display, visibility: card.style.visibility };
                card.style.display = 'flex';
                card.style.visibility = 'hidden';
                return saved;
            });
            try {
                return measure();
            } finally {
                previous.forEach(function (saved) {
                    saved.card.style.display = saved.display;
                    saved.card.style.visibility = saved.visibility;
                });
            }
        }

        function getOptionContentBounds() {
            const cards = window.LLFlashcards && window.LLFlashcards.Cards;
            return cards && typeof cards.getOptionContentBounds === 'function'
                ? cards.getOptionContentBounds()
                : null;
        }

        function canFitRenderedCards() {
            const $container = $('#ll-tools-flashcard');
            const $cards = $container.find('.flashcard-container');
            // A playable round always needs two choices; the viewport fitter handles
            // unusually small screens after those minimum choices are revealed.
            if ($cards.length <= MINIMUM_NUMBER_OF_OPTIONS) return true;

            return withMeasuredCards($cards, function () {
                const bounds = getOptionContentBounds();
                if (!bounds) return true;
                const rows = new Set();
                const fits = $cards.toArray().every(function (card) {
                    const rect = card.getBoundingClientRect();
                    rows.add(Math.round(rect.top));
                    return rect.top >= bounds.top - 1 && rect.bottom <= bounds.bottom
                        && rect.left >= bounds.left - 1 && rect.right <= bounds.right + 1;
                });
                return fits && rows.size <= ($container.hasClass('audio-line-layout') ? 4 : MAX_ROWS);
            });
        }

        function getCategoryOptionPool(categoryName) {
            const optionPoolMap = (window.optionWordsByCategory && typeof window.optionWordsByCategory === 'object')
                ? window.optionWordsByCategory
                : window.wordsByCategory;
            const list = optionPoolMap && optionPoolMap[categoryName];
            return Array.isArray(list) ? list : [];
        }

        /**
         * Ensures the number of options is within the defined minimum and maximum limits.
         *
         * @param {number} optionsCount - The desired number of options.
         * @param {string} categoryName - The name of the category.
         * @returns {number} The adjusted number of options.
         */
        function checkMinMax(optionsCount, categoryName) {
            let maxOptionsCount = MAXIMUM_NUMBER_OF_OPTIONS;

            // Use the per-category display mode (text limits differ)
            const mode = (typeof window.getCategoryDisplayMode === 'function')
                ? window.getCategoryDisplayMode(categoryName)
                : null;

            let promptType = null;
            let optionTypeFromConfig = mode;
            if (typeof window.getCategoryConfig === 'function') {
                try {
                    const cfg = window.getCategoryConfig(categoryName) || {};
                    promptType = cfg.prompt_type || null;
                    optionTypeFromConfig = cfg.option_type || cfg.mode || mode;
                } catch (_) { /* no-op */ }
            } else if (window.llToolsFlashcardsData && Array.isArray(window.llToolsFlashcardsData.categories)) {
                const cfg = (Util && typeof Util.getCategoryConfig === 'function')
                    ? (Util.getCategoryConfig(categoryName) || findCategoryConfigFallback(categoryName) || {})
                    : (findCategoryConfigFallback(categoryName) || {});
                promptType = cfg.prompt_type || null;
                optionTypeFromConfig = cfg.option_type || cfg.mode || mode;
            }

            if (mode === 'text' || mode === 'text_audio' || mode === 'text_title' || mode === 'text_translation') {
                maxOptionsCount = Math.min(maxOptionsCount, MAXIMUM_TEXT_OPTIONS);
            }

            const isImagePromptAudioOptions = (Util.promptTypeHasImage ? Util.promptTypeHasImage(promptType) : (promptType === 'image')) &&
                (optionTypeFromConfig === 'audio' || optionTypeFromConfig === 'text_audio');
            if (isImagePromptAudioOptions) {
                maxOptionsCount = Math.min(maxOptionsCount, 4);
            }

            // Also cap by how many words are actually available in that category
            const optionPool = getCategoryOptionPool(categoryName);
            if (optionPool.length) {
                maxOptionsCount = Math.min(maxOptionsCount, optionPool.length);
            }

            maxOptionsCount = Math.max(MINIMUM_NUMBER_OF_OPTIONS, maxOptionsCount);
            return Math.min(Math.max(MINIMUM_NUMBER_OF_OPTIONS, optionsCount), maxOptionsCount);
        }

        /**
         * Initializes the option counts for all categories based on the default number of options.
         *
         * @param {number} [numberOfOptions] - Optional initial number of options to set.
         */
        function initializeOptionsCount(numberOfOptions) {
            const parsedCount = parseInt(numberOfOptions, 10);
            if (Number.isFinite(parsedCount) && parsedCount > 0) {
                defaultNumberOfOptions = clampOptionsCount(parsedCount);
            }
            resetCategoryOptionsCount();

            const categoryNames = Array.isArray(window.categoryNames) ? window.categoryNames : [];
            categoryNames.forEach(categoryName => {
                setInitialOptionsCount(categoryName);
            });
        }

        /**
         * Sets the initial option count for a specific category.
         *
         * @param {string} categoryName - The name of the category.
         */
        function setInitialOptionsCount(categoryName) {
            categoryOptionsCount[categoryName] = getSeededCategoryOptionCount(categoryName);
        }

        /**
         * Calculates the number of options for the current round based on overall word progress.
         *
         * @param {Array} wrongIndexes - Array tracking indexes of wrong answers.
         * @param {boolean} isFirstRound - Indicates if it's the first round of the quiz.
         * @param {string} currentCategoryName - The name of the current category.
         * @param {Object} [targetWord] - The selected target word for the round.
         * @returns {number} The calculated number of options for the round.
         */
        function calculateNumberOfOptions(wrongIndexes, isFirstRound, currentCategoryName, targetWord) {
            // Learning mode uses its own counter
            if (window.LLFlashcards && window.LLFlashcards.State && window.LLFlashcards.State.isLearningMode) {
                wrongIndexes.length = 0;
                return Math.max(MINIMUM_NUMBER_OF_OPTIONS, window.LLFlashcards.State.learningModeOptionsCount || 2);
            }

            wrongIndexes.length = 0; // Reset wrongIndexes for the next round
            const clampedCount = getEffectiveOptionCount(currentCategoryName, targetWord);
            categoryOptionsCount[currentCategoryName] = clampedCount;
            return clampedCount;
        }

        /**
         * Determines whether more flashcard options can be added based on the current layout constraints.
         *
         * @returns {boolean} True if more cards can be added; otherwise, false.
         */
        function canAddMoreCards() {
            const $container = $('#ll-tools-flashcard');
            const $cards = $container.find('.flashcard-container');

            if ($cards.length < MINIMUM_NUMBER_OF_OPTIONS) {
                return true;
            }

            // Determine card width for the current mode
            const size = getMaxCardSize();
            const mode = (typeof window.getCurrentDisplayMode === 'function')
                ? window.getCurrentDisplayMode()
                : null;

            let cardWidth = (mode === 'text' || mode === 'text_audio' || mode === 'text_title' || mode === 'text_translation') ? MAX_TEXT_CARD_WIDTH : size;

            return withMeasuredCards($cards, function () {
                const cs = window.getComputedStyle($container[0]);
                const rowGap = parseFloat(cs.rowGap) || 0;
                const columnGap = parseFloat(cs.columnGap) || 0;
                const fallbackCardHeight = getOptionCardHeightFallback(cardWidth, mode, $cards);
                let cardHeight = 0;
                let measuredWidth = 0;
                $cards.each(function () {
                    measuredWidth = Math.max(measuredWidth, $(this).outerWidth(true) || 0);
                    cardHeight = Math.max(cardHeight, $(this).outerHeight(true) || 0);
                });
                cardWidth = measuredWidth || cardWidth;
                cardHeight = cardHeight || fallbackCardHeight;
                const containerWidth = Math.max(1, $container.width());
                const isAudioLineLayout = $container.hasClass('audio-line-layout');
                const perRow = isAudioLineLayout ? 1
                    : Math.max(1, Math.floor((containerWidth + columnGap) / (cardWidth + columnGap)));
                const $contentArea = $('#ll-tools-flashcard-content');
                const $heightScope = $contentArea.length ? $contentArea : $container;
                const bounds = getOptionContentBounds();
                const gridTop = $container[0].getBoundingClientRect().top;
                const availableHeight = bounds
                    ? Math.max(0, bounds.bottom - Math.max(bounds.top, gridTop))
                    : Math.max(1, $heightScope.height());
                const maxRowsByHeight = Math.floor((availableHeight + rowGap) / (cardHeight + rowGap));
                const effectiveMaxRows = Math.min(isAudioLineLayout ? 4 : MAX_ROWS, maxRowsByHeight);
                return Math.ceil(($cards.length + 1) / perRow) <= effectiveMaxRows;
            });
        }

        // Expose functionality
        return {
            checkMinMax,
            initializeOptionsCount,
            calculateNumberOfOptions,
            canAddMoreCards,
            canFitRenderedCards,
            categoryOptionsCount,
        };
    })();

    // Expose FlashcardOptions globally
    window.FlashcardOptions = FlashcardOptions;
})(jQuery);
