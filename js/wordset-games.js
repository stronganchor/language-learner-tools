(function (root, $) {
    'use strict';

    const api = root.LLWordsetGames = root.LLWordsetGames || {};
    const DEFAULT_GAME_SLUG = 'space-shooter';
    const SPACE_SHOOTER_FALL_SECONDS = 6.9;
    const SPACE_SHOOTER_SHIP_CROSS_SECONDS = 1.24;
    const SPACE_SHOOTER_SHOT_SECONDS = 0.68;
    const BUBBLE_POP_GAME_SLUG = 'bubble-pop';
    const FROG_POND_GAME_SLUG = 'frog-pond';
    const DRAGON_GAME_SLUG = 'dragon-hatchery';
    const MONSTERS_GAME_SLUG = 'hungry-monsters';
    const WORD_RUSH_GAME_SLUG = 'word-rush';
    const CHILD_PICTURE_GAMES = [BUBBLE_POP_GAME_SLUG, FROG_POND_GAME_SLUG, DRAGON_GAME_SLUG, MONSTERS_GAME_SLUG];
    const BUBBLE_POP_CARD_COUNT = 4;
    const BUBBLE_POP_FIRST_BONUS_LIFE = 60;
    const BUBBLE_POP_BONUS_LIFE_INTERVAL = 20;
    const BUBBLE_LEGACY_RECENT_PROMPT_LIMIT = 120;
    const BUBBLE_CYCLE_FETCH_LIMIT = 3;
    const UNSCRAMBLE_GAME_SLUG = 'unscramble';
    const LINEUP_GAME_SLUG = 'line-up';
    const SPEAKING_PRACTICE_GAME_SLUG = 'speaking-practice';
    const SPEAKING_STACK_GAME_SLUG = 'speaking-stack';
    const SPEAKING_STACK_RIGHTS_PER_BLAST = 10;
    const SPEAKING_STACK_QUICK_RESPONSE_MS = 1250;
    const SPEAKING_STACK_ROLLING_PAUSE_MS = 650;
    const SPEAKING_STACK_RIGHTS_PER_PACE_STEP = 3;
    const SPEAKING_STACK_MAX_PACE_STEP = 2;
    const SPEAKING_STACK_MAX_REFILL_CARDS = 3;
    const SPEAKING_STACK_DEFAULT_ROWS = 4;
    const SPEAKING_STACK_REFERENCE_HEIGHT = 600;
    const GAME_LENGTH_ALL = 'all';
    const MODULE_NS = '.llWordsetGames';
    const UNSCRAMBLE_DRAG_NS = '.llWordsetGamesUnscrambleDrag';
    const UNSCRAMBLE_TILE_SELECTOR = '[data-ll-wordset-unscramble-tile]';
    const UNSCRAMBLE_MOVE_ANIMATION_ID = 'll-unscramble-tile-move';
    const GAME_PROMPT_RECORDING_TYPES = ['question', 'isolation', 'introduction'];
    const CARD_RATIO_MIN = 0.55;
    const CARD_RATIO_MAX = 2.5;
    const CARD_RATIO_DEFAULT = 1;
    const ASSET_PRELOAD_TIMEOUT_MS = 8000;
    const SHORT_PROMPT_AUTO_REPLAY_MIN_MS = 1400;
    const POST_SAFE_LINE_REPLAY_BUFFER_MS = 80;
    const INACTIVITY_ROUND_PAUSE_LIMIT = 3;
    const RESUME_ACTION_NEXT_PROMPT = 'next-prompt';
    const PAUSE_REASON_INACTIVITY = 'inactivity';
    const PAUSE_REASON_AUDIO = 'prompt-audio';
    const SILENT_CLIP = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';
    const BUBBLE_RELEASE_MAX_SPEED = 116;
    const BUBBLE_DECORATIVE_MAX_SPEED = 52;
    const PROMPT_TIMEOUT_TRANSITION_MS = 220;
    const MATCHER_COMPETITION_DISTRACTOR_LIMIT = 10;
    const MATCHER_VOWEL_CHAR_PATTERN = /[aeiouyıöüâêîôûáàäãåæéèëíìïóòôöõøœúùüəɛɜɞɐɑɒʌɨɯʉʊɪɔɤ]/i;
    const matcherWindowCache = {};
    const gameInteractionGuard = {
        active: false,
        historyActive: false,
        historyToken: 0,
        suppressNextPopstate: false,
        suppressResetTimer: null,
        pinchDistance: 0
    };

    function toInt(value) {
        const parsed = parseInt(value, 10);
        return parsed > 0 ? parsed : 0;
    }

    function clamp(value, min, max) {
        const num = Number(value) || 0;
        return Math.max(min, Math.min(max, num));
    }

    function randomBetween(min, max) {
        const start = Number(min) || 0;
        const end = Number(max);
        if (!isFinite(end) || end <= start) {
            return start;
        }
        return start + (Math.random() * (end - start));
    }

    function lerp(start, end, progress) {
        return Number(start || 0) + ((Number(end || 0) - Number(start || 0)) * clamp(progress, 0, 1));
    }

    function clampVectorMagnitude(x, y, maxMagnitude) {
        const velocityX = Number(x) || 0;
        const velocityY = Number(y) || 0;
        const limit = Math.max(0, Number(maxMagnitude) || 0);
        const magnitude = Math.sqrt((velocityX * velocityX) + (velocityY * velocityY));

        if (!limit || !isFinite(magnitude) || magnitude <= limit || magnitude < 0.001) {
            return {
                x: velocityX,
                y: velocityY
            };
        }

        const scale = limit / magnitude;
        return {
            x: velocityX * scale,
            y: velocityY * scale
        };
    }

    function uniqueIntList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : [])
            .map(toInt)
            .filter(function (value) {
                if (!value || seen[value]) {
                    return false;
                }
                seen[value] = true;
                return true;
            });
    }

    function normalizeRecordingType(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    function normalizeGameSlug(value) {
        const slug = normalizeRecordingType(value);
        return slug || DEFAULT_GAME_SLUG;
    }

    function matchesKey(event, keys, codes) {
        const key = String(event && event.key || '').toLowerCase();
        const code = String(event && event.code || '').toLowerCase();
        return keys.indexOf(key) !== -1 || codes.indexOf(code) !== -1;
    }

    function normalizeRoundOptionValue(value) {
        const rawValue = String(value || '').trim().toLowerCase();
        if (rawValue === GAME_LENGTH_ALL) {
            return GAME_LENGTH_ALL;
        }

        const count = toInt(value);
        return count > 0 ? String(count) : '';
    }

    function normalizeRoundOptionList(values, fallbackValue) {
        const seen = {};
        const options = (Array.isArray(values) ? values : [])
            .map(normalizeRoundOptionValue)
            .filter(function (value) {
                if (!value || seen[value]) {
                    return false;
                }
                seen[value] = true;
                return true;
            });
        const normalizedFallback = normalizeRoundOptionValue(fallbackValue);

        if (normalizedFallback && options.indexOf(normalizedFallback) === -1) {
            options.push(normalizedFallback);
        }

        if (!options.length) {
            return ['20', '50', '100', GAME_LENGTH_ALL];
        }

        return options;
    }

    function isEditableEventTarget(target) {
        if (!target || typeof target.closest !== 'function') {
            return false;
        }

        if (target.isContentEditable) {
            return true;
        }

        const contentEditable = target.closest('[contenteditable=""], [contenteditable="true"], [contenteditable="plaintext-only"], textarea');
        if (contentEditable) {
            return true;
        }

        const input = target.closest('input');
        if (!input) {
            return false;
        }

        if (input.disabled || input.readOnly) {
            return false;
        }

        const type = String(input.type || 'text').toLowerCase();
        return ['button', 'submit', 'reset', 'checkbox', 'radio', 'range', 'color', 'file', 'image', 'hidden'].indexOf(type) === -1;
    }

    function uniqueStringList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : [])
            .map(function (value) {
                return normalizeRecordingType(value);
            })
            .filter(function (value) {
                if (!value || seen[value]) {
                    return false;
                }
                seen[value] = true;
                return true;
            });
    }

    function normalizeUrlList(values) {
        const seen = {};
        return (Array.isArray(values) ? values : [values])
            .map(function (value) {
                return String(value || '').trim();
            })
            .filter(function (value) {
                if (!value || seen[value]) {
                    return false;
                }
                seen[value] = true;
                return true;
            });
    }

    function formatMessage(template, values) {
        const source = String(template || '');
        const args = Array.isArray(values) ? values.slice() : [];
        let sequential = 0;
        return source
            .replace(/%(\d+)\$[sd]/g, function (_match, rawIndex) {
                const index = Math.max(0, parseInt(rawIndex, 10) - 1);
                return (typeof args[index] !== 'undefined') ? String(args[index]) : '';
            })
            .replace(/%[sd]/g, function () {
                const value = (typeof args[sequential] !== 'undefined') ? args[sequential] : '';
                sequential += 1;
                return String(value);
            });
    }

    function gameText(ctx, key) {
        const i18n = (ctx && ctx.i18n && typeof ctx.i18n === 'object') ? ctx.i18n : {};
        const value = i18n[key];
        return (typeof value === 'string') ? value : '';
    }

    function gameTextFromConfig(cfg, key) {
        const i18n = (cfg && cfg.i18n && typeof cfg.i18n === 'object') ? cfg.i18n : {};
        const value = i18n[key];
        return (typeof value === 'string') ? value : '';
    }

    function clampAspectRatio(value) {
        const num = Number(value);
        if (!num || !isFinite(num) || num <= 0) {
            return null;
        }
        return Math.min(CARD_RATIO_MAX, Math.max(CARD_RATIO_MIN, num));
    }

    function easeOutCubic(progress) {
        const clamped = clamp(progress, 0, 1);
        return 1 - Math.pow(1 - clamped, 3);
    }

    function shuffle(list) {
        const copy = Array.isArray(list) ? list.slice() : [];
        for (let index = copy.length - 1; index > 0; index -= 1) {
            const swapIndex = Math.floor(Math.random() * (index + 1));
            const temp = copy[index];
            copy[index] = copy[swapIndex];
            copy[swapIndex] = temp;
        }
        return copy;
    }

    function getOrderedIdSignature(list) {
        return (Array.isArray(list) ? list : []).map(function (entry) {
            return toInt(entry && entry.id);
        }).join(',');
    }

    function shuffleAvoidingSignatures(list, forbiddenSignatures, maxAttempts) {
        const source = Array.isArray(list) ? list.slice() : [];
        if (source.length < 2) {
            return source;
        }

        const blocked = {};
        const signatures = Array.isArray(forbiddenSignatures) ? forbiddenSignatures : [forbiddenSignatures];
        signatures.forEach(function (signature) {
            const normalized = String(signature || '');
            if (normalized !== '') {
                blocked[normalized] = true;
            }
        });

        let candidate = source.slice();
        let attempts = Math.max(1, toInt(maxAttempts) || 12);

        while (attempts > 0) {
            candidate = shuffle(source);
            if (!blocked[getOrderedIdSignature(candidate)]) {
                return candidate;
            }
            attempts -= 1;
        }

        return candidate;
    }

    function escapeHtml(text) {
        return String(text || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getRecordIconSvgMarkup(className) {
        const svgClass = String(className || '').trim();
        const classAttr = svgClass ? ' class="' + escapeHtml(svgClass) + '"' : '';
        return '' +
            '<svg' + classAttr + ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="currentColor" aria-hidden="true" focusable="false">' +
                '<circle cx="12" cy="12" r="8"></circle>' +
            '</svg>';
    }

    function getSpeakingStackListeningStatusMarkup(label) {
        const accessibleLabel = String(label || '').trim();
        return '' +
            '<span class="ll-wordset-speaking-stack-stage__status-icon" aria-hidden="true">' +
                getRecordIconSvgMarkup('ll-wordset-speaking-stack-stage__status-icon-svg') +
            '</span>' +
            (accessibleLabel
                ? ('<span class="screen-reader-text">' + escapeHtml(accessibleLabel) + '</span>')
                : '');
    }


    function getCatalogCardIconMarkup(slug, icons) {
        if (!icons) return '';
        const icon = icons[normalizeGameSlug(slug)];
        return typeof icon === 'string' ? icon : (icons[DEFAULT_GAME_SLUG] || '');
    }

    function buildCatalogCardMarkup(slug, entry, cfg) {
        const normalizedSlug = normalizeGameSlug(slug);
        const data = (entry && typeof entry === 'object') ? entry : {};
        const options = (cfg && typeof cfg === 'object') ? cfg : {};
        const hiddenAttr = (normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG || normalizedSlug === SPEAKING_STACK_GAME_SLUG) ? ' hidden' : '';
        const title = escapeHtml(String(data.title || ''));
        const description = escapeHtml(String(data.description || ''));
        const statusText = escapeHtml(String(options.statusText || ''));
        const buttonText = escapeHtml(String(options.buttonText || ''));
        const countLabel = escapeHtml(String(options.countLabel || ''));
        const previewUrl = options.previewImages?.[normalizedSlug];
        let preview = typeof previewUrl === 'string' && previewUrl !== ''
            ? '<img src="' + escapeHtml(previewUrl) + '" width="640" height="400" alt="" loading="lazy" decoding="async">'
            : getCatalogCardIconMarkup(normalizedSlug, options.icons);
        const animationUrl = options.previewAnimations?.[normalizedSlug];
        if (animationUrl && previewUrl) {
            preview = '<picture><source type="image/webp" media="(prefers-reduced-motion: no-preference)"'
                + ' data-ll-game-preview-motion="' + escapeHtml(animationUrl) + '">' + preview + '</picture>';
        }

        return '' +
            '<article class="ll-wordset-game-card" data-ll-wordset-game-card data-game-slug="' + escapeHtml(normalizedSlug) + '"' + hiddenAttr + '>' +
                '<div class="ll-wordset-game-card__preview">' + preview + '</div>' +
                '<div class="ll-wordset-game-card__body">' +
                    '<h2 class="ll-wordset-game-card__title">' + title + '</h2>' +
                    '<p class="ll-wordset-game-card__description">' + description + '</p>' +
                    '<p class="ll-wordset-game-card__status" data-ll-wordset-game-status>' + statusText + '</p>' +
                '</div>' +
                '<div class="ll-wordset-game-card__actions">' +
                    '<span class="ll-wordset-game-card__count" data-ll-wordset-game-count aria-label="' + countLabel + '">&#8212;</span>' +
                    '<button type="button" class="ll-wordset-game-card__launch" data-ll-wordset-game-launch disabled>' + buttonText + '</button>' +
                '</div>' +
            '</article>';
    }

    function readCatalogCard($card, slug) {
        return {
            slug: slug,
            $card: $card,
            nativeShell: $card.is('[data-ll-wordset-game-pending]'),
            title: String($card.find('.ll-wordset-game-card__title').first().text() || ''),
            $status: $card.find('[data-ll-wordset-game-status]').first(),
            $count: $card.find('[data-ll-wordset-game-count]').first(),
            $launchButton: $card.find('[data-ll-wordset-game-launch]').first()
        };
    }

    function ensureCatalogCardsExist($gamesRoot, gamesCfg, options) {
        const $catalog = $gamesRoot.find('[data-ll-wordset-games-catalog]').first();
        if (!$catalog.length) {
            return;
        }

        const catalog = (gamesCfg && gamesCfg.catalog && typeof gamesCfg.catalog === 'object')
            ? gamesCfg.catalog
            : {};
        const existing = {};
        $catalog.find('[data-ll-wordset-game-card]').each(function () {
            const slug = normalizeGameSlug($(this).attr('data-game-slug') || '');
            if (slug) {
                existing[slug] = true;
            }
        });

        Object.keys(catalog).forEach(function (slug) {
            const normalizedSlug = normalizeGameSlug(slug);
            if (!normalizedSlug || existing[normalizedSlug]) {
                return;
            }

            $catalog.append(buildCatalogCardMarkup(normalizedSlug, catalog[slug], options));
            existing[normalizedSlug] = true;
        });
    }

    function observeCatalogMotion(ctx) {
        const sourceSelector = 'source[data-ll-game-preview-motion]:not([srcset])';
        const sources = ctx.$catalog.get(0)?.querySelectorAll(sourceSelector);
        if (!sources?.length) return;

        const activate = source => { source.srcset = source.dataset.llGamePreviewMotion; };
        // Start the clip when the learner reaches it, even if its still image loaded earlier.
        if (typeof root.IntersectionObserver !== 'function') {
            sources.forEach(activate);
            return;
        }
        const visibility = 0.35;
        ctx.previewObserver ||= new root.IntersectionObserver((entries, observer) => {
            for (const entry of entries) {
                if (entry.intersectionRatio < visibility) continue;
                const source = entry.target.querySelector(sourceSelector);
                if (source) activate(source);
                observer.unobserve(entry.target);
            }
        }, { threshold: visibility });
        sources.forEach(source => ctx.previewObserver.observe(source.parentElement));
    }

    function catalogEntryHasStaticData(entry) {
        if (!entry || typeof entry !== 'object') {
            return false;
        }

        return Array.isArray(entry.words)
            || Array.isArray(entry.sequences)
            || Array.isArray(entry.playableTargets)
            || Object.prototype.hasOwnProperty.call(entry, 'available_word_count')
            || Object.prototype.hasOwnProperty.call(entry, 'launchable')
            || Object.prototype.hasOwnProperty.call(entry, 'provider')
            || Object.prototype.hasOwnProperty.call(entry, 'offline_stt');
    }

    function isLaunchPayloadDeferred(entry) {
        return !!(entry && typeof entry === 'object' && entry.payload_deferred);
    }

    function entryHasLaunchPayload(entry) {
        if (!entry || typeof entry !== 'object' || isLaunchPayloadDeferred(entry)) {
            return false;
        }

        const slug = normalizeGameSlug(entry.slug || '');
        if (slug === LINEUP_GAME_SLUG) {
            return Array.isArray(entry.sequences) && entry.sequences.length > 0;
        }

        return Array.isArray(entry.words) && entry.words.length > 0;
    }

    function resolveStaticCatalog(gamesCfg, offlineMode) {
        const catalog = (gamesCfg && gamesCfg.catalog && typeof gamesCfg.catalog === 'object')
            ? gamesCfg.catalog
            : null;
        if (!catalog) {
            return null;
        }
        if (offlineMode) {
            return catalog;
        }

        const slugs = Object.keys(catalog);
        if (!slugs.length) {
            return null;
        }

        const hasStaticData = slugs.some(function (slug) {
            return catalogEntryHasStaticData(catalog[slug]);
        });

        return hasStaticData ? catalog : null;
    }

    function segmentGraphemes(text) {
        const source = String(text || '');
        if (source === '') {
            return [];
        }
        if (root.Intl && typeof root.Intl.Segmenter === 'function') {
            const segmenter = new root.Intl.Segmenter(undefined, { granularity: 'grapheme' });
            return Array.from(segmenter.segment(source), function (part) {
                return String(part && part.segment || '');
            });
        }
        return Array.from(source);
    }

    function buildSpeakingDiffMarkup(sourceText, targetText, variant) {
        const sourceSegments = segmentGraphemes(sourceText);
        const targetSegments = segmentGraphemes(targetText);
        if (!sourceSegments.length) {
            return '';
        }

        const rows = sourceSegments.length + 1;
        const cols = targetSegments.length + 1;
        const matrix = new Array(rows);
        for (let rowIndex = 0; rowIndex < rows; rowIndex += 1) {
            matrix[rowIndex] = new Array(cols).fill(0);
        }

        for (let sourceIndex = sourceSegments.length - 1; sourceIndex >= 0; sourceIndex -= 1) {
            for (let targetIndex = targetSegments.length - 1; targetIndex >= 0; targetIndex -= 1) {
                matrix[sourceIndex][targetIndex] = sourceSegments[sourceIndex] === targetSegments[targetIndex]
                    ? matrix[sourceIndex + 1][targetIndex + 1] + 1
                    : Math.max(matrix[sourceIndex + 1][targetIndex], matrix[sourceIndex][targetIndex + 1]);
            }
        }

        const changed = new Array(sourceSegments.length).fill(false);
        let sourceCursor = 0;
        let targetCursor = 0;
        while (sourceCursor < sourceSegments.length && targetCursor < targetSegments.length) {
            if (sourceSegments[sourceCursor] === targetSegments[targetCursor]) {
                sourceCursor += 1;
                targetCursor += 1;
                continue;
            }

            if (matrix[sourceCursor + 1][targetCursor] >= matrix[sourceCursor][targetCursor + 1]) {
                changed[sourceCursor] = true;
                sourceCursor += 1;
            } else {
                targetCursor += 1;
            }
        }
        while (sourceCursor < sourceSegments.length) {
            changed[sourceCursor] = true;
            sourceCursor += 1;
        }

        let html = '';
        let buffer = '';
        let isDifferent = false;
        function flush() {
            if (buffer === '') {
                return;
            }
            const escaped = escapeHtml(buffer);
            html += isDifferent
                ? '<span class="ll-wordset-speaking-stage__diff-fragment ll-wordset-speaking-stage__diff-fragment--' + escapeHtml(variant) + '">' + escaped + '</span>'
                : escaped;
            buffer = '';
        }

        sourceSegments.forEach(function (segment, index) {
            const nextDifferent = !!changed[index];
            if (buffer !== '' && nextDifferent !== isDifferent) {
                flush();
            }
            isDifferent = nextDifferent;
            buffer += segment;
        });
        flush();

        return html;
    }

    function renderSpeakingComparedText(sourceText, targetText, score, variant) {
        const displayText = String(sourceText || '');
        if (displayText === '') {
            return '';
        }
        if (Math.round(clamp(Number(score) || 0, 0, 100)) >= 100 || String(targetText || '') === '') {
            return escapeHtml(displayText);
        }
        return buildSpeakingDiffMarkup(displayText, targetText, variant);
    }

    // Shuffle ties, then bring the learner's outstanding goals to the front
    // even in an uncapped round. Never apply this to answer positions.
    function byGamePriority(a, b) {
        return b.game_priority - a.game_priority;
    }

    function buildSpeakingPromptDeck(words, recentWordIds) {
        const shuffled = shuffle(words).sort(byGamePriority);
        const recentIds = Array.isArray(recentWordIds) ? recentWordIds.map(toInt).filter(Boolean) : [];
        if (shuffled.length <= 1 || !recentIds.length) {
            return shuffled;
        }

        const recentLookup = {};
        recentIds.forEach(function (wordId) {
            if (wordId > 0) {
                recentLookup[wordId] = true;
            }
        });

        if (!recentLookup[toInt(shuffled[0] && shuffled[0].id)]) {
            return shuffled;
        }

        const replacementIndex = shuffled.findIndex(function (word) {
            return !recentLookup[toInt(word && word.id)];
        });
        if (replacementIndex <= 0) {
            return shuffled;
        }

        const replacement = shuffled.splice(replacementIndex, 1)[0];
        shuffled.unshift(replacement);
        return shuffled;
    }

    function rememberRecentSpeakingLaunch(state, wordId) {
        if (!state) {
            return;
        }

        const normalizedId = toInt(wordId);
        if (!normalizedId) {
            return;
        }

        const prior = Array.isArray(state.recentLaunchWordIds) ? state.recentLaunchWordIds : [];
        const nextRecent = prior.filter(function (entryId) {
            return toInt(entryId) !== normalizedId;
        });
        nextRecent.unshift(normalizedId);
        state.recentLaunchWordIds = nextRecent.slice(0, 4);
    }

    function getWordCategoryKey(word) {
        const categoryId = toInt(word && word.category_id)
            || toInt(Array.isArray(word && word.category_ids) ? word.category_ids[0] : 0);
        return categoryId > 0 ? String(categoryId) : 'default';
    }

    function getWordCategoryIds(word) {
        const categoryIds = uniqueIntList(word && word.category_ids);
        const primaryCategoryId = toInt(word && word.category_id);
        if (primaryCategoryId > 0 && categoryIds.indexOf(primaryCategoryId) === -1) {
            categoryIds.unshift(primaryCategoryId);
        }
        return categoryIds;
    }

    function limitLaunchWords(words, wordCap) {
        const list = Array.isArray(words) ? words.slice() : [];
        const cap = Math.max(1, toInt(wordCap) || list.length || 1);
        if (list.length <= cap) {
            return list;
        }

        const groups = {};
        const groupOrder = [];
        list.forEach(function (word) {
            const key = getWordCategoryKey(word);
            if (!groups[key]) {
                groups[key] = [];
                groupOrder.push(key);
            }
            groups[key].push(word);
        });

        const selected = [];
        const selectedIds = {};
        while (selected.length < cap) {
            let added = false;
            groupOrder.forEach(function (key) {
                if (selected.length >= cap || !groups[key] || !groups[key].length) {
                    return;
                }

                const word = groups[key].shift();
                const wordId = toInt(word && word.id);
                if (wordId && selectedIds[wordId]) {
                    return;
                }

                selected.push(word);
                if (wordId) {
                    selectedIds[wordId] = true;
                }
                added = true;
            });

            if (!added) {
                break;
            }
        }

        if (selected.length >= cap) {
            return selected.slice(0, cap);
        }

        list.forEach(function (word) {
            if (selected.length >= cap) {
                return;
            }
            const wordId = toInt(word && word.id);
            if (wordId && selectedIds[wordId]) {
                return;
            }
            selected.push(word);
            if (wordId) {
                selectedIds[wordId] = true;
            }
        });

        return selected.slice(0, cap);
    }

    function selectGameWords(slug, words, count) {
        if (count <= 0) return [];
        if (words.length <= count) return words.slice();
        const preferLearned = slug === SPEAKING_PRACTICE_GAME_SLUG || slug === SPEAKING_STACK_GAME_SLUG;
        const preferredStatus = preferLearned ? 'mastered' : 'studied';
        // Keep category rotation within each priority. With no personal
        // priorities, retain the original speaking and practice preferences.
        const groups = new Map();
        for (const word of words) {
            const rank = word.game_priority > 0 ? word.game_priority + 1 : Number(word.progress_status === preferredStatus);
            if (!groups.has(rank)) groups.set(rank, []);
            groups.get(rank).push(word);
        }
        const selected = [];
        for (const rank of Array.from(groups.keys()).sort((a, b) => b - a)) {
            selected.push(...limitLaunchWords(groups.get(rank), count - selected.length));
            if (selected.length >= count) break;
        }
        return selected;
    }

    function getOptionConflicts() {
        return (root.LLToolsOptionConflicts && typeof root.LLToolsOptionConflicts === 'object')
            ? root.LLToolsOptionConflicts
            : {};
    }

    function gameWordText(word, text) {
        return getOptionConflicts().displayWordText?.(word, text) ?? text;
    }

    function wordsShareSimilarLink(leftWord, rightWord) {
        const leftId = toInt(leftWord && leftWord.id);
        const rightId = toInt(rightWord && rightWord.id);
        if (!leftId || !rightId || leftId === rightId) {
            return false;
        }
        return String(leftWord && leftWord.similar_word_id) === String(rightId)
            || String(rightWord && rightWord.similar_word_id) === String(leftId);
    }

    function wordsCanShareRound(leftWord, rightWord, recordingType) {
        const helper = getOptionConflicts();
        const hasConflict = (typeof helper.wordsConflictForOptions === 'function')
            ? helper.wordsConflictForOptions(leftWord, rightWord, { imageOptions: true, promptRecordingType: recordingType })
            : false;
        if (hasConflict) {
            return false;
        }
        return !wordsShareSimilarLink(leftWord, rightWord);
    }

    function wordsShareCategory(leftWord, rightWord) {
        const leftCategories = getWordCategoryIds(leftWord);
        const rightCategories = getWordCategoryIds(rightWord);
        if (!leftCategories.length || !rightCategories.length) {
            return false;
        }

        return leftCategories.some(function (categoryId) {
            return rightCategories.indexOf(categoryId) !== -1;
        });
    }

    function normalizeAudioFiles(word) {
        return (Array.isArray(word && word.audio_files) ? word.audio_files : [])
            .filter(function (file) {
                return file && typeof file === 'object' && String(file.url || '').trim() !== '';
            })
            .map(function (file) {
                return {
                    url: String(file.url || ''),
                    recording_type: normalizeRecordingType(file.recording_type || ''),
                    speaker_user_id: toInt(file.speaker_user_id),
                    recording_text: String(file.recording_text || ''),
                    option_blocked_ids: uniqueIntList(file.option_blocked_ids || []),
                    option_blocked_image_keys: Array.isArray(file.option_blocked_image_keys) ? file.option_blocked_image_keys : []
                };
            });
    }

    function normalizeBlockedIdsByRecordingType(rawMap) {
        const map = (rawMap && typeof rawMap === 'object') ? rawMap : {};
        const out = {};

        Object.keys(map).forEach(function (recordingType) {
            const normalizedType = normalizeRecordingType(recordingType || '');
            if (!normalizedType) {
                return;
            }

            const blockedIds = uniqueIntList(map[recordingType] || []);
            if (blockedIds.length) {
                out[normalizedType] = blockedIds;
            }
        });

        return out;
    }

    function normalizeUnscrambleUnits(rawUnits) {
        return (Array.isArray(rawUnits) ? rawUnits : [])
            .map(function (unit, index) {
                const row = (unit && typeof unit === 'object') ? unit : {};
                return {
                    id: toInt(row.id) || (index + 1),
                    text: String(row.text || ''),
                    movable: !!row.movable,
                    target_position: Math.max(0, toInt(row.target_position) || index)
                };
            })
            .filter(function (unit) {
                return unit.text !== '';
            });
    }

    function normalizeWord(rawWord, ctx) {
        const word = (rawWord && typeof rawWord === 'object') ? rawWord : {};
        const categoryIds = uniqueIntList(word.category_ids || []);
        const categoryId = toInt(word.category_id) || (categoryIds.length ? categoryIds[0] : 0);
        return {
            id: toInt(word.id),
            wordset_id: toInt(ctx?.wordsetId || word.wordset_id),
            title: String(word.title || ''),
            label: String(word.label || word.title || ''),
            prompt_label: String(word.prompt_label || word.title || ''),
            translation: String(word.translation || ''),
            image: String(word.image || ''),
            audio: String(word.audio || ''),
            audio_files: normalizeAudioFiles(word),
            practice_recording_types: Array.isArray(word.practice_recording_types)
                ? uniqueStringList(word.practice_recording_types)
                : [],
            preferred_speaker_user_id: toInt(word.preferred_speaker_user_id),
            option_blocked_ids: uniqueIntList(word.option_blocked_ids || []),
            option_blocked_ids_by_recording_type: normalizeBlockedIdsByRecordingType(word.option_blocked_ids_by_recording_type),
            option_image_source_word_id: toInt(word.option_image_source_word_id || word.answer_word_id || word.id),
            option_image_keys: Array.isArray(word.option_image_keys) ? word.option_image_keys : [],
            option_blocked_image_keys: word.option_blocked_image_keys || {},
            option_image_hash: String(word.option_image_hash || ''),
            option_image_hash_threshold: Math.max(0, toInt(word.option_image_hash_threshold)),
            option_similar_image_allowed_ids: uniqueIntList(word.option_similar_image_allowed_ids || []),
            category_id: categoryId,
            category_ids: categoryIds,
            category_name: String(word.category_name || ''),
            category_names: Array.isArray(word.category_names)
                ? word.category_names.map(function (entry) { return String(entry || ''); }).filter(Boolean)
                : [],
            similar_word_id: String(word.similar_word_id || ''),
            part_of_speech: uniqueStringList(word.part_of_speech).filter(part => part !== 'other'),
            recording_text: String(word.recording_text || ''),
            recording_ipa: String(word.recording_ipa || ''),
            practice_correct_recording_types: Array.isArray(word.practice_correct_recording_types)
                ? uniqueStringList(word.practice_correct_recording_types)
                : [],
            progress_status: String(word.progress_status || 'new'),
            game_priority: ctx?.isLoggedIn ? toInt(word.game_priority) : 0,
            practice_exposure_count: toInt(word.practice_exposure_count),
            game_prompt_recording_types: Array.isArray(word.game_prompt_recording_types)
                ? uniqueStringList(word.game_prompt_recording_types)
                : [],
            lineup_position: Math.max(0, toInt(word.lineup_position)),
            speaking_target_field: String(word.speaking_target_field || ''),
            speaking_target_label: String(word.speaking_target_label || ''),
            speaking_target_text: String(word.speaking_target_text || ''),
            speaking_prompt_text: String(word.speaking_prompt_text || ''),
            speaking_prompt_type: String(word.speaking_prompt_type || ''),
            speaking_display_texts: (word.speaking_display_texts && typeof word.speaking_display_texts === 'object')
                ? {
                    title: String(word.speaking_display_texts.title || ''),
                    ipa: String(word.speaking_display_texts.ipa || ''),
                    target_text: String(word.speaking_display_texts.target_text || ''),
                    target_field: String(word.speaking_display_texts.target_field || ''),
                    target_label: String(word.speaking_display_texts.target_label || '')
                }
                : null,
            speaking_best_correct_audio_url: String(word.speaking_best_correct_audio_url || ''),
            unscramble_answer_text: String(word.unscramble_answer_text || ''),
            unscramble_prompt_type: String(word.unscramble_prompt_type || ''),
            unscramble_prompt_text: String(word.unscramble_prompt_text || ''),
            unscramble_prompt_image: String(word.unscramble_prompt_image || ''),
            unscramble_direction: normalizeLineupDirection(word.unscramble_direction || ''),
            unscramble_unit_count: Math.max(0, toInt(word.unscramble_unit_count)),
            unscramble_movable_unit_count: Math.max(0, toInt(word.unscramble_movable_unit_count)),
            unscramble_units: normalizeUnscrambleUnits(word.unscramble_units)
        };
    }

    function lowercaseUnscrambleText(text, locale) {
        const source = text.normalize('NFC');
        if (locale) {
            try {
                return source.toLocaleLowerCase(locale).normalize('NFC');
            } catch (_) {
                // A custom wordset language may not be a valid locale tag.
            }
        }
        return source.toLowerCase().normalize('NFC');
    }

    function prepareUnscrambleWord(rawWord, locale, ctx) {
        const word = normalizeWord(rawWord, ctx);
        // Case the whole answer first so context-sensitive letters such as final sigma stay correct.
        const zza = root.LLZazaki;
        const target = zza?.isBedirxan() && getOptionConflicts().isTargetTitle?.({
            ...word, title: word.unscramble_answer_text
        });
        const lower = value => target ? zza.lower(zza.display(value)) : lowercaseUnscrambleText(value, locale);
        const answer = lower(word.unscramble_answer_text);
        const letters = segmentGraphemes(answer);
        const units = word.unscramble_units;
        units.forEach(function (unit, index) {
            unit.text = letters.length === units.length ? letters[index] : lower(unit.text);
        });
        word.unscramble_answer_text = answer;
        return word;
    }

    function normalizeLineupDirection(value) {
        const direction = String(value || '').trim().toLowerCase();
        return (direction === 'rtl' || direction === 'ltr') ? direction : 'ltr';
    }

    function normalizeLineupSequence(rawSequence, ctx) {
        const sequence = (rawSequence && typeof rawSequence === 'object') ? rawSequence : {};
        const words = (Array.isArray(sequence.words) ? sequence.words : [])
            .map(raw => normalizeWord(raw, ctx))
            .filter(function (word) {
                return word.id > 0 && String(word.title || word.label || '').trim() !== '';
            });

        return {
            category_id: toInt(sequence.category_id),
            category_name: String(sequence.category_name || ''),
            category_slug: String(sequence.category_slug || ''),
            game_priority: ctx.isLoggedIn ? toInt(sequence.game_priority) : 0,
            direction: normalizeLineupDirection(sequence.direction),
            word_count: Math.max(words.length, toInt(sequence.word_count)),
            words: words
        };
    }

    function shuffleUntilDifferent(list, maxAttempts) {
        const source = Array.isArray(list) ? list.slice() : [];
        if (source.length < 2) {
            return source;
        }

        const candidate = shuffleAvoidingSignatures(source, getOrderedIdSignature(source), maxAttempts);
        if (getOrderedIdSignature(candidate) !== getOrderedIdSignature(source)) {
            return candidate;
        }

        const rotated = source.slice(1).concat(source.slice(0, 1));
        return rotated.length === source.length ? rotated : source;
    }

    function getDefaultCatalogSlug(ctx) {
        if (ctx && ctx.defaultCatalogSlug) {
            return normalizeGameSlug(ctx.defaultCatalogSlug);
        }
        return DEFAULT_GAME_SLUG;
    }

    function getRoundPreferenceStorageKey(ctx) {
        const wordsetId = toInt(ctx && ctx.wordsetId);
        return 'll-wordset-games-round-option:' + String(wordsetId || 'default');
    }

    function readStoredRoundOption(ctx) {
        try {
            const storage = root.localStorage;
            if (!storage) {
                return '';
            }
            return normalizeRoundOptionValue(storage.getItem(getRoundPreferenceStorageKey(ctx)));
        } catch (_) {
            return '';
        }
    }

    function writeStoredRoundOption(ctx, value) {
        try {
            const storage = root.localStorage;
            if (!storage) {
                return;
            }
            storage.setItem(getRoundPreferenceStorageKey(ctx), normalizeRoundOptionValue(value));
        } catch (_) {
            /* no-op */
        }
    }

    // Keep the previous Bubble Pop storage key and wire format. Each game has
    // an independent history, including when storage is disabled on a device.
    function getBubblePromptStorageKey(ctx, slug) {
        const scope = ctx.progressStorageScope || (ctx.offlineMode ? 'offline' : (!ctx.isLoggedIn ? 'guest' : ''));
        const lesson = ctx.lessonCategoryId ? ':lesson-' + ctx.lessonCategoryId : '';
        const prefix = slug === DEFAULT_GAME_SLUG ? 'll-wordset-shooter-recent:' : 'll-wordset-bubble-recent:';
        return ctx.wordsetId && scope ? prefix + ctx.wordsetId + ':' + scope + lesson : '';
    }

    function getBubbleCycle(ctx, slug = ctx.run?.slug) {
        if (!ctx.bubblePromptStorageUnavailable) {
            try {
                const key = getBubblePromptStorageKey(ctx, slug);
                const stored = key ? root.localStorage?.getItem(key) : '';
                if (stored) {
                    const saved = JSON.parse(stored);
                    // Preserve the old recent history when upgrading to a full cycle.
                    return Array.isArray(saved) ? { shown: uniqueIntList(saved), unavailable: [] } : {
                        shown: uniqueIntList(saved?.shown),
                        unavailable: uniqueIntList(saved?.unavailable)
                    };
                }
            } catch (_) { /* Use the in-memory cycle when browser storage is unavailable. */ }
        }
        return (slug === DEFAULT_GAME_SLUG ? ctx.shooterCycleHistory : ctx.bubbleCycleHistory) || { shown: [], unavailable: [] };
    }

    function saveBubbleCycle(ctx, cycle) {
        const slug = ctx.run?.slug;
        if (slug === DEFAULT_GAME_SLUG) ctx.shooterCycleHistory = cycle;
        else ctx.bubbleCycleHistory = cycle;
        try {
            const key = getBubblePromptStorageKey(ctx, slug);
            if (key) root.localStorage?.setItem(key, JSON.stringify(cycle));
        } catch (_) {
            ctx.bubblePromptStorageUnavailable = true;
        }
    }

    function getBubbleCycleExclusions(cycle) {
        return new Set(cycle.shown.concat(cycle.unavailable));
    }

    function rememberBubblePrompt(ctx, wordId) {
        const id = toInt(wordId);
        if (!id) return;
        const cycle = getBubbleCycle(ctx);
        cycle.shown = [id, ...cycle.shown.filter(previous => previous !== id)];
        saveBubbleCycle(ctx, cycle);
    }

    function skipUnavailableBubbleWords(ctx, ids) {
        if (!ids.length) return;
        const cycle = getBubbleCycle(ctx);
        cycle.unavailable = uniqueIntList(cycle.unavailable.concat(ids));
        saveBubbleCycle(ctx, cycle);
    }

    function hasBubbleCycle(entry) {
        return (entry?.slug === BUBBLE_POP_GAME_SLUG || entry?.slug === DEFAULT_GAME_SLUG)
            && Number.isSafeInteger(entry.bubble_cycle_remaining) && entry.bubble_cycle_remaining >= 0;
    }

    function getSelectedRoundOption(ctx) {
        const selected = normalizeRoundOptionValue(ctx && ctx.selectedRoundOption);
        if (selected) {
            return selected;
        }

        const defaultOption = normalizeRoundOptionValue(ctx && ctx.defaultRoundOption);
        if (defaultOption) {
            return defaultOption;
        }

        return '50';
    }

    function updateRoundOptionUi(ctx) {
        if (!(ctx && ctx.$roundOptions && ctx.$roundOptions.length)) {
            return;
        }

        const selected = getSelectedRoundOption(ctx);
        ctx.$roundOptions.each(function () {
            const $option = $(this);
            const value = normalizeRoundOptionValue($option.attr('data-word-count') || '');
            const isActive = value === selected;
            $option
                .toggleClass('is-active', isActive)
                .attr('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function setSelectedRoundOption(ctx, value, persist) {
        if (!ctx) {
            return '';
        }

        const normalizedValue = normalizeRoundOptionValue(value);
        const fallback = normalizeRoundOptionValue(ctx.defaultRoundOption) || '50';
        const allowedOptions = Array.isArray(ctx.roundOptions) ? ctx.roundOptions : [];
        ctx.selectedRoundOption = (normalizedValue && allowedOptions.indexOf(normalizedValue) !== -1)
            ? normalizedValue
            : fallback;

        updateRoundOptionUi(ctx);

        if (persist !== false) {
            writeStoredRoundOption(ctx, ctx.selectedRoundOption);
        }

        return ctx.selectedRoundOption;
    }

    function resolveRoundGoalCount(roundOption, maxCount) {
        const normalizedOption = normalizeRoundOptionValue(roundOption);
        const availableCount = Math.max(0, toInt(maxCount));
        if (availableCount <= 0) {
            return 0;
        }
        if (normalizedOption === GAME_LENGTH_ALL) {
            return availableCount;
        }

        const desiredCount = toInt(normalizedOption);
        return desiredCount > 0 ? Math.min(availableCount, desiredCount) : Math.min(availableCount, 50);
    }

    function getEntryRoundGoalCount(ctx, entry) {
        const preparedEntry = (entry && typeof entry === 'object') ? entry : {};
        const gameSlug = normalizeGameSlug(preparedEntry.slug || getCurrentGameSlug(ctx));
        const maxCount = (
            gameSlug === SPEAKING_PRACTICE_GAME_SLUG
            || gameSlug === SPEAKING_STACK_GAME_SLUG
        )
            ? (Array.isArray(preparedEntry.words) ? preparedEntry.words.length : toInt(preparedEntry.available_word_count))
            : (gameSlug === LINEUP_GAME_SLUG)
                ? (Array.isArray(preparedEntry.sequences) ? preparedEntry.sequences.length : toInt(preparedEntry.available_sequence_count || preparedEntry.available_word_count))
            : (Array.isArray(preparedEntry.playableTargets) ? preparedEntry.playableTargets.length : toInt(preparedEntry.available_word_count));

        const roundCap = toInt(preparedEntry.round_word_cap);
        return resolveRoundGoalCount(
            isBrowserSpeakingGame(ctx, gameSlug) ? GAME_LENGTH_ALL : getSelectedRoundOption(ctx),
            roundCap > 0 ? Math.min(roundCap, maxCount) : maxCount
        );
    }

    function getRunTotalRounds(run) {
        return Math.max(0, toInt(run && run.totalRounds));
    }

    function runReachedGoal(run) {
        const totalRounds = getRunTotalRounds(run);
        return totalRounds > 0 && toInt(run.promptsResolved) >= totalRounds;
    }

    function getGameConfig(ctx, slugOrRun) {
        const requestedSlug = normalizeGameSlug(
            slugOrRun && typeof slugOrRun === 'object'
                ? slugOrRun.slug
                : slugOrRun
        );
        const gameConfigs = (ctx && ctx.gameConfigs && typeof ctx.gameConfigs === 'object')
            ? ctx.gameConfigs
            : {};
        if (gameConfigs[requestedSlug]) {
            return gameConfigs[requestedSlug];
        }

        const fallbackSlug = getDefaultCatalogSlug(ctx);
        if (gameConfigs[fallbackSlug]) {
            return gameConfigs[fallbackSlug];
        }

        return null;
    }

    function isBubblePopRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === BUBBLE_POP_GAME_SLUG;
    }

    function isSpeakingPracticeRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === SPEAKING_PRACTICE_GAME_SLUG;
    }

    function isLineupRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === LINEUP_GAME_SLUG;
    }

    function isUnscrambleRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === UNSCRAMBLE_GAME_SLUG;
    }

    function isSpeakingStackRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === SPEAKING_STACK_GAME_SLUG;
    }

    function isSpaceShooterRun(ctx, run) {
        return normalizeGameSlug(run && run.slug) === DEFAULT_GAME_SLUG;
    }

    function getAssetPreloadTimeoutMs(ctx) {
        const gameConfig = getGameConfig(ctx, ctx.run);
        return Math.max(1000, toInt(gameConfig && gameConfig.assetPreloadTimeoutMs) || ASSET_PRELOAD_TIMEOUT_MS);
    }

    function getCurrentGameSlug(ctx) {
        if (ctx && ctx.run) {
            return normalizeGameSlug(ctx.run.slug);
        }
        if (ctx && ctx.activeGameSlug) {
            return normalizeGameSlug(ctx.activeGameSlug);
        }
        return getDefaultCatalogSlug(ctx);
    }

    function getBoardLabel(ctx, slugOrRun) {
        const requestedSlug = normalizeGameSlug(
            slugOrRun && typeof slugOrRun === 'object'
                ? slugOrRun.slug
                : slugOrRun
        );
        if (requestedSlug === BUBBLE_POP_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelBubblePop'));
        }
        if (requestedSlug === LINEUP_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelLineup'));
        }
        if (requestedSlug === UNSCRAMBLE_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelUnscramble'));
        }
        if (requestedSlug === SPEAKING_PRACTICE_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelSpeakingPractice'));
        }
        if (requestedSlug === SPEAKING_STACK_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelSpeakingStack'));
        }
        if (requestedSlug === DEFAULT_GAME_SLUG) {
            return String(gameText(ctx, 'gamesBoardLabelSpaceShooter'));
        }
        return String(gameText(ctx, 'gamesBoardLabelDefault'));
    }

    function getGamePromptRecordingTypes(word) {
        const explicit = uniqueStringList(word && word.game_prompt_recording_types);
        const availableAudioTypes = uniqueStringList((Array.isArray(word && word.audio_files) ? word.audio_files : []).map(function (file) {
            return file && file.recording_type;
        }));
        const practiceTypes = uniqueStringList(word && word.practice_recording_types);
        const source = explicit.length ? explicit : practiceTypes.concat(availableAudioTypes);

        return GAME_PROMPT_RECORDING_TYPES.filter(function (type) {
            return source.indexOf(type) !== -1 && availableAudioTypes.indexOf(type) !== -1;
        });
    }

    function selectPromptAudio(word, preferredTypes) {
        const preferred = uniqueStringList(preferredTypes);
        const availableTypes = getGamePromptRecordingTypes(word);
        const orderedTypes = preferred.concat(availableTypes, GAME_PROMPT_RECORDING_TYPES).filter(function (type, index, list) {
            return type && list.indexOf(type) === index;
        });

        if (!availableTypes.length) {
            return {
                url: '',
                recordingType: ''
            };
        }

        if (root.FlashcardAudio && typeof root.FlashcardAudio.selectBestAudio === 'function') {
            for (let index = 0; index < orderedTypes.length; index += 1) {
                const type = orderedTypes[index];
                const selected = root.FlashcardAudio.selectBestAudio(word, [type]);
                if (selected) {
                    return {
                        url: String(selected),
                        recordingType: type
                    };
                }
            }
        }

        const files = Array.isArray(word && word.audio_files) ? word.audio_files : [];
        for (let index = 0; index < orderedTypes.length; index += 1) {
            const type = orderedTypes[index];
            for (let fileIndex = 0; fileIndex < files.length; fileIndex += 1) {
                const entry = files[fileIndex] || {};
                if (normalizeRecordingType(entry.recording_type || '') === type && entry.url) {
                    return {
                        url: String(entry.url),
                        recordingType: type
                    };
                }
            }
        }

            return {
                url: String(word && word.audio || ''),
                recordingType: orderedTypes[0] || ''
            };
    }

    function selectLineupCardAudioSource(word, preferredTypes) {
        const bestCorrectAudio = String(word && word.speaking_best_correct_audio_url || '').trim();
        if (bestCorrectAudio) {
            return {
                url: bestCorrectAudio,
                recordingType: ''
            };
        }

        const promptAudio = selectPromptAudio(word, preferredTypes);
        if (promptAudio && promptAudio.url) {
            return promptAudio;
        }

        const fallbackAudio = String(word && word.audio || '').trim();
        if (fallbackAudio) {
            return {
                url: fallbackAudio,
                recordingType: 'audio'
            };
        }

        return {
            url: '',
            recordingType: ''
        };
    }

    function buildSpeakingStackGrid(ctx, run, width) {
        const baseColumns = Math.max(3, toInt(run.cardCount));
        const capacity = baseColumns * SPEAKING_STACK_DEFAULT_ROWS;
        const playHeight = Math.max(1, getSpeakingStackGroundTop(ctx, run) - getSpeakingStackTopDangerY(ctx, run));
        const usableWidth = width - 2 * Math.min(24, width * 0.045);
        const preferredGap = (getGameConfig(ctx, run) || {}).stackGapPx || 12;
        let bestSize = 0;
        let chosen;

        // Compare the largest square picture each equal-capacity grid can display.
        // Keeping at least two rows leaves a visible stack on very wide screens.
        for (let rows = SPEAKING_STACK_DEFAULT_ROWS; rows >= 2; rows--) {
            if (capacity % rows !== 0) continue;
            const columns = capacity / rows;
            const rowHeight = playHeight / rows;
            const gap = Math.min(preferredGap, rowHeight * 0.18, usableWidth / columns * 0.18);
            const cellWidth = (usableWidth - (columns - 1) * gap) / columns;
            const cellHeight = rowHeight - gap;
            const size = Math.max(1, Math.min(cellWidth, cellHeight));
            if (size <= bestSize) continue;
            bestSize = size;
            chosen = { columns, rows, rowHeight, cellHeight, gap };
        }

        const { columns, rows, rowHeight, cellHeight, gap } = chosen;
        const spacing = bestSize + gap;
        const firstX = (width - (columns - 1) * spacing) / 2;
        const centers = Array.from({ length: columns }, (_, index) => firstX + index * spacing);
        return {
            cardWidth: bestSize,
            cardHeight: Math.max(1, Math.min(cellHeight, bestSize * 1.28)),
            stackColumnCount: columns,
            stackSafeRows: rows,
            stackRowHeight: rowHeight,
            stackPlayHeight: playHeight,
            stackLayout: {
                bounds: { minX: firstX, maxX: centers[columns - 1] },
                slotCount: columns,
                slotCenters: centers,
                slotSpacing: spacing,
                centerIndex: (columns - 1) / 2
            }
        };
    }

    function buildBubbleLayout(width, height, optionCount, practiceChoices) {
        if (practiceChoices === 1) {
            const diameter = Math.min(width, height) * 0.86;
            return { columns: 1, diameter, pitch: diameter, firstY: height / 2, travelDistance: 0 };
        }
        const edge = Math.min(18, Math.min(width, height) * 0.04);
        const gapRatio = 0.24;
        const entryRatio = 0.18;
        const travelRatio = 0.82;
        let layout = { diameter: 0 };

        // Use the largest circular options that fit, including room for entry and rise.
        for (let columns = 1; columns <= optionCount; columns += 1) {
            const rows = Math.ceil(optionCount / columns);
            const widthUnits = columns + (columns - 1) * gapRatio;
            const heightUnits = rows + (rows - 1) * gapRatio + entryRatio + travelRatio;
            // Three and four options often share the same two-column grid.
            // Leave progressively more air between the bubbles on later checks.
            const size = practiceChoices === 4 ? 0.86 : (practiceChoices === 3 ? 0.94 : 1);
            const diameter = size * Math.min((width - 2 * edge) / widthUnits, (height - 2 * edge) / heightUnits);
            if (diameter <= layout.diameter) {
                continue;
            }
            const firstY = (height - heightUnits * diameter) / 2 + diameter * (0.5 + travelRatio);
            layout = {
                columns,
                diameter,
                pitch: diameter * (1 + gapRatio),
                firstY,
                travelDistance: firstY + diameter / 2 + 1
            };
        }
        return layout;
    }

    function setBubbleCardPath(run, card) {
        const { columns, diameter, pitch, firstY, travelDistance } = run.metrics.bubbleLayout;
        const row = Math.floor(card.laneIndex / columns);
        const column = card.laneIndex % columns;
        const rowSize = Math.min(columns, run.metrics.laneCount - row * columns);
        const side = column - (rowSize - 1) / 2;
        const centerX = run.width / 2 + side * pitch;
        const centerY = firstY + row * pitch;
        card.entryVisibleX = card.entryStartX = centerX;
        card.entryVisibleY = centerY;
        // Move the whole formation up together. Its top rim starts below the
        // waterline and the lower rows follow at their full spacing.
        card.entryStartY = practiceMotion?.matches ? centerY : run.height + diameter * 0.54 + row * pitch;
        card.bubbleSidePath = null;
        if (row === 0) return;

        // A rounded path lets lower bubbles rise first and then turn toward a side.
        const exitsLeft = side < 0 || (side === 0 && row % 2 === 1);
        const sideDistance = (exitsLeft ? centerX : run.width - centerX) + diameter / 2 + 1;
        const radius = Math.min(sideDistance, diameter * 0.55);
        const turnLength = radius * Math.PI / 2;
        const afterTurn = sideDistance - radius;
        const rise = Math.max(0, travelDistance - turnLength - afterTurn);
        card.bubbleSidePath = {
            direction: exitsLeft ? -1 : 1,
            radius,
            rise,
            turnLength,
            length: rise + turnLength + afterTurn
        };
    }

    function getBubbleTravelDistance(run, card) {
        return card.bubbleSidePath?.length ?? run.metrics.bubbleLayout.travelDistance;
    }

    function getBubbleTravelProgress(run) {
        const travelTime = run.prompt?.bubbleTravelTimeMs;
        return travelTime > 0 ? clamp(1 - run.prompt.bubbleTimeRemainingMs / travelTime, 0, 1) : 0;
    }

    function updateBubbleTravelPosition(run, card, progress) {
        const distance = getBubbleTravelDistance(run, card) * progress;
        const path = card.bubbleSidePath;
        if (!path) {
            card.bubbleBaseX = card.entryVisibleX;
            card.bubbleBaseY = card.entryVisibleY - distance;
            return;
        }

        // Advance by distance on the vertical segment, quarter-circle, and horizontal segment.
        const beforeTurn = Math.min(distance, path.rise);
        const turning = Math.min(distance - beforeTurn, path.turnLength);
        const angle = turning / path.radius;
        const afterTurn = distance - beforeTurn - turning;
        const outward = path.radius * (1 - Math.cos(angle)) + afterTurn;
        card.bubbleBaseX = card.entryVisibleX + path.direction * outward;
        card.bubbleBaseY = card.entryVisibleY - beforeTurn - path.radius * Math.sin(angle);
    }

    function updateBubbleEntryPosition(run, card) {
        const elapsed = run.prompt.bubbleRoundTimeMs - run.prompt.bubbleTimeRemainingMs;
        const t = clamp(elapsed / card.entryRevealMs, 0, 1);
        const progress = 1 - (1 - t) * (1 - t);
        card.x = card.entryVisibleX;
        card.y = lerp(card.entryStartY, card.entryVisibleY, progress);
    }

    function buildStageMetrics(run, ctx, shooterSpriteScale) {
        const gameSlug = normalizeGameSlug(run && run.slug);
        const isShooter = gameSlug === DEFAULT_GAME_SLUG;
        const isBubble = gameSlug === BUBBLE_POP_GAME_SLUG;
        const useMeasuredSize = isShooter || isBubble || gameSlug === SPEAKING_STACK_GAME_SLUG;
        const width = Math.max(useMeasuredSize ? 1 : 280, run.width || 720);
        const height = Math.max(useMeasuredSize ? 1 : 360, run.height || 720);
        const laneCount = run.practiceChoices || run.cardCount || 4;
        const laneWidth = width / laneCount;
        const defaultCardWidth = clamp(width * 0.185, 84, 132);
        const useExpandedImageCards = isShooter && laneCount <= 3;
        let cardWidth = useExpandedImageCards
            ? clamp(laneWidth * 0.88, defaultCardWidth, 188)
            : defaultCardWidth;
        let cardHeight = useExpandedImageCards
            ? clamp(cardWidth * 1.28, 140, 236)
            : clamp(cardWidth * 1.28, 112, 180);
        if (isShooter) {
            cardWidth = Math.min(cardWidth * shooterSpriteScale, laneWidth * 0.92);
            cardHeight = Math.min(cardHeight * shooterSpriteScale, height * 0.46);
        }
        const preferredShipWidth = clamp(width * 0.14, 54, 90);
        const shipWidth = isShooter ? Math.min(preferredShipWidth * shooterSpriteScale, height * 0.42) : preferredShipWidth;
        const shipHeight = shipWidth * 0.58;
        const shipY = height - Math.max(44, shipHeight * 0.8);
        const shotOriginY = shipY - shipHeight * 0.8;
        if (isShooter && run.practiceChoices) {
            const podSize = Math.max(1, Math.min(width * 0.86, shotOriginY * 0.8));
            if (laneCount === 1) {
                // Leave a clear gap between the pod, the laser and the ship.
                cardWidth = cardHeight = podSize;
            } else {
                cardWidth = laneWidth * 0.86;
                // Even on a very short landscape screen, each check should
                // be smaller than the previous one and smaller than the pod.
                cardHeight = Math.min(cardWidth * 1.28, podSize * (1.1 - 0.1 * laneCount));
            }
        }
        return {
            width: width,
            height: height,
            laneCount: laneCount,
            laneWidth: laneWidth,
            cardWidth: cardWidth,
            cardHeight: cardHeight,
            ...(gameSlug === SPEAKING_STACK_GAME_SLUG ? buildSpeakingStackGrid(ctx, run, width) : {}),
            ...(isBubble ? { bubbleLayout: buildBubbleLayout(width, height, laneCount, run.practiceChoices) } : {}),
            ...(isShooter ? { shooterSpriteScale } : {}),
            shipWidth: shipWidth,
            shipHeight: shipHeight,
            shipY: shipY,
            shotOriginY: shotOriginY,
            bulletSpeed: isShooter ? shotOriginY / SPACE_SHOOTER_SHOT_SECONDS : clamp(height * 1.2, 640, 1020),
            shipSpeed: isShooter ? (width - shipWidth) / SPACE_SHOOTER_SHIP_CROSS_SECONDS : clamp(width * 0.78, 320, 580)
        };
    }

    function configurePracticeLayout(ctx, run, choices) {
        // Change only the board for this turn. The word picker still needs
        // the normal set size while preparing another turn in the background.
        if ((run.practiceChoices || 0) === choices) return;
        run.practiceChoices = choices;
        run.metrics = buildStageMetrics(run, ctx, run.metrics?.shooterSpriteScale || 1);
        if (choices === 1 && isSpaceShooterRun(ctx, run)) run.shipX = run.width / 2;
    }

    function centerPracticeIntro(run, card) {
        const bubble = !!run.metrics.bubbleLayout;
        const x = run.width / 2;
        const y = (bubble ? run.height : run.metrics.shotOriginY) / 2;
        card.x = card.entryVisibleX = card.entryStartX = x;
        card.y = card.entryVisibleY = card.entryStartY = y;
        card.entryRevealMs = card.speed = 0;
        if (bubble) {
            card.bubbleBaseX = x;
            card.bubbleBaseY = y;
            card.bubbleSidePath = null;
        }
    }

    function laneCenterX(run, laneIndex) {
        const metrics = run.metrics;
        return (metrics.laneWidth * laneIndex) + (metrics.laneWidth / 2);
    }

    function createStageStars(run) {
        const stars = [];
        for (let index = 0; index < 46; index += 1) {
            stars.push({
                x: Math.random() * run.width,
                y: Math.random() * run.height,
                radius: (Math.random() * 1.7) + 0.4,
                alpha: (Math.random() * 0.45) + 0.18
            });
        }
        return stars;
    }

    function resizeBubbleRunLayout(run, previousMetrics) {
        const widthRatio = run.width / previousMetrics.width;
        const heightRatio = run.height / previousMetrics.height;
        const diameterRatio = run.metrics.bubbleLayout.diameter / previousMetrics.bubbleLayout.diameter;
        const progress = getBubbleTravelProgress(run);

        run.cards.forEach(function (card) {
            if (card.resolvedFalling || card.exploding) {
                card.x *= widthRatio;
                card.y *= heightRatio;
                card.bubbleBaseX *= widthRatio;
                card.bubbleBaseY *= heightRatio;
                return;
            }

            // Rebuild the paths at the same fraction of the round after rotation.
            setBubbleCardPath(run, card);
            if (card.entryRevealMs > 0) {
                updateBubbleEntryPosition(run, card);
            } else {
                updateBubbleTravelPosition(run, card, progress);
            }
            card.speed = getBubbleTravelDistance(run, card) * 1000 / run.prompt.bubbleTravelTimeMs;
            [
                'bubbleFloatAmplitudeXPrimary',
                'bubbleFloatAmplitudeXSecondary',
                'bubbleFloatAmplitudeYPrimary',
                'bubbleFloatAmplitudeYSecondary',
                'bubbleFloatReferenceX',
                'bubbleFloatReferenceY',
                'bubbleImpulseVelocityX',
                'bubbleImpulseVelocityY'
            ].forEach(function (key) {
                if (Number.isFinite(card[key])) {
                    card[key] *= diameterRatio;
                }
            });
        });

        run.decorativeBubbles.forEach(function (bubble) {
            bubble.baseX *= widthRatio;
            bubble.baseY *= heightRatio;
            bubble.x *= widthRatio;
            bubble.y *= heightRatio;
        });
    }

    function scaleSpeakingStackRunLayout(run, widthRatio, heightRatio) {
        if (!run || !isFinite(widthRatio) || !isFinite(heightRatio)) {
            return;
        }

        run.cards.forEach(function (card) {
            [
                'x',
                'stackTargetX',
                'entryStartX',
                'lastSettledX'
            ].forEach(function (key) {
                if (isFinite(Number(card && card[key]))) {
                    card[key] = Number(card[key]) * widthRatio;
                }
            });
            [
                'y',
                'stackTargetY',
                'entryStartY',
                'lastSettledY'
            ].forEach(function (key) {
                if (isFinite(Number(card && card[key]))) {
                    card[key] = Number(card[key]) * heightRatio;
                }
            });
        });

        if (isFinite(Number(run.lastPlacementX)) && Number(run.lastPlacementX) > 0) {
            run.lastPlacementX = Number(run.lastPlacementX) * widthRatio;
        }
    }

    function scaleSpaceShooterRunLayout(ctx, run, previousMetrics) {
        const widthRatio = run.width / previousMetrics.width;
        const shotRatio = run.metrics.shotOriginY / previousMetrics.shotOriginY;
        run.shipX *= widthRatio;
        run.cardSpeed *= shotRatio;
        if (run.prompt) {
            run.prompt.cardSpeed *= shotRatio;
        }

        run.cards.forEach(function (card) {
            // The top edge passes the ship's firing line at the end of the aiming window.
            const oldHalfHeight = card.height / 2;
            applyCardDimensions(ctx, run, card);
            if (run.practiceChoices === 1) {
                centerPracticeIntro(run, card);
                return;
            }
            const newHalfHeight = card.height / 2;
            card.y = newHalfHeight + (card.y - oldHalfHeight) * shotRatio;
            card.entryStartY = newHalfHeight + (card.entryStartY - oldHalfHeight) * shotRatio;
            card.entryVisibleY = newHalfHeight + (card.entryVisibleY - oldHalfHeight) * shotRatio;
            card.speed *= shotRatio;
        });
        run.bullets.forEach(function (bullet) {
            bullet.x *= widthRatio;
            bullet.y *= shotRatio;
            bullet.speed = run.metrics.bulletSpeed;
        });
    }

    function syncCanvasSize(ctx) {
        if (!ctx || !ctx.canvas || !ctx.canvas.getContext) {
            return;
        }

        const run = ctx.run;
        const previousMetrics = run && run.metrics;
        const isShooter = isSpaceShooterRun(ctx, run);
        const isBubble = isBubblePopRun(ctx, run);
        const previousWidth = run ? Math.max(1, Number(run.width) || 1) : 1;
        const previousHeight = run ? Math.max(1, Number(run.height) || 1) : 1;
        const board = isBubble || isShooter || (isSpeakingStackRun(ctx, run) && ctx.$speakingStackRecorder?.length)
            ? ctx.$canvasWrap.get(0) : null;
        const wrapWidth = Math.max(board || isShooter ? 1 : 280, Math.round(board?.clientWidth
            || ctx.$canvasWrap.innerWidth() || ctx.$stage.innerWidth() || 720));
        const runModalDialogHeight = isRunModalVisible(ctx) && ctx.$runModalDialog && ctx.$runModalDialog.length
            ? Math.round(ctx.$runModalDialog.innerHeight() || 0)
            : 0;
        const stage = ctx.$stage && ctx.$stage.length ? ctx.$stage.get(0) : null;
        const stageStyles = stage && root.getComputedStyle ? root.getComputedStyle(stage) : null;
        const stageVerticalPadding = stageStyles
            ? (parseFloat(stageStyles.paddingTop || '0') + parseFloat(stageStyles.paddingBottom || '0'))
            : 32;
        const hudHeight = ctx.$hud && ctx.$hud.length && !ctx.$hud.prop('hidden')
            ? Math.ceil(ctx.$hud.outerHeight(true) || 0)
            : 0;
        const controlsHeight = ctx.$controlsWrap && ctx.$controlsWrap.length && !ctx.$controlsWrap.prop('hidden')
            ? Math.ceil(ctx.$controlsWrap.outerHeight(true) || 0)
            : 0;
        const speakingHeight = ctx.$speakingStage && ctx.$speakingStage.length && !ctx.$speakingStage.prop('hidden')
            ? Math.ceil(ctx.$speakingStage.outerHeight(true) || 0)
            : 0;
        const reservedHeight = Math.ceil(stageVerticalPadding + hudHeight + controlsHeight + speakingHeight + 22);
        const heightFloor = isShooter ? 120 : 220;
        const viewportCap = runModalDialogHeight > 0
            ? Math.max(heightFloor, runModalDialogHeight - reservedHeight)
            : (root.innerHeight ? Math.max(heightFloor, Math.round(root.innerHeight * 0.68)) : 820);
        const minCanvasHeight = Math.min(430, viewportCap);
        const cssHeight = board?.clientHeight
            || clamp(Math.round(wrapWidth * 1.18), minCanvasHeight, Math.max(minCanvasHeight, viewportCap));
        const dpr = clamp(root.devicePixelRatio || 1, 1, 2);

        ctx.canvas.width = Math.round(wrapWidth * dpr);
        ctx.canvas.height = Math.round(cssHeight * dpr);
        ctx.canvas.style.width = isBubble || isShooter ? '' : wrapWidth + 'px';
        ctx.canvas.style.height = isBubble || isShooter ? '' : cssHeight + 'px';

        ctx.canvasContext = ctx.canvas.getContext('2d');
        if (!ctx.canvasContext) {
            return;
        }
        ctx.canvasContext.setTransform(dpr, 0, 0, dpr, 0, 0);

        if (!run) {
            return;
        }

        run.width = wrapWidth;
        run.height = cssHeight;
        run.dpr = dpr;
        const shooterSpriteScale = parseFloat(stageStyles?.getPropertyValue('--ll-space-shooter-sprite-scale')) || 1;
        run.metrics = buildStageMetrics(run, ctx, shooterSpriteScale);
        run.shipY = run.metrics.shipY;
        const rescaledShooter = previousMetrics && isShooter
            && (run.width !== previousWidth || run.height !== previousHeight);
        if (rescaledShooter) {
            scaleSpaceShooterRunLayout(ctx, run, previousMetrics);
        }
        run.shipX = clamp(run.shipX || (run.width / 2), run.metrics.shipWidth / 2, run.width - (run.metrics.shipWidth / 2));
        run.stars = createStageStars(run);

        const cards = Array.isArray(run.cards) ? run.cards : [];
        const bullets = Array.isArray(run.bullets) ? run.bullets : [];
        const explosions = Array.isArray(run.explosions) ? run.explosions : [];

        if (!rescaledShooter) {
            cards.forEach(function (card) {
                applyCardDimensions(ctx, run, card);
            });
        }
        if (isBubble) {
            if (previousMetrics && (run.width !== previousWidth || run.height !== previousHeight)) {
                resizeBubbleRunLayout(run, previousMetrics);
            }
            seedDecorativeBubbles(run);
            refreshBubblePromptCardPositions(run, currentTimestamp());
        } else if (isSpeakingStackRun(ctx, run) && (run.width !== previousWidth || run.height !== previousHeight)) {
            scaleSpeakingStackRunLayout(run, run.width / previousWidth, run.height / previousHeight);
            relayoutSpeakingStackCards(ctx, run, {
                preserveFallProgress: true,
                repackColumns: previousMetrics && previousMetrics.stackColumnCount !== run.metrics.stackColumnCount
            });
            syncSpeakingStackCardSpeeds(ctx, run);
            if (!getVisibleSpeakingStackCards(run).length) {
                run.visibleTargetSince = null;
            }
        }
        bullets.forEach(function (bullet) {
            bullet.x = clamp(bullet.x, 0, run.width);
            bullet.y = clamp(bullet.y, -20, run.height + 20);
        });
        explosions.forEach(function (explosion) {
            explosion.x = clamp(explosion.x, 0, run.width);
            explosion.y = clamp(explosion.y, 0, run.height);
        });
        if (run.paused) renderRun(ctx, currentTimestamp());
    }

    function getTracker() {
        return (root.LLFlashcards && root.LLFlashcards.ProgressTracker && typeof root.LLFlashcards.ProgressTracker.setContext === 'function')
            ? root.LLFlashcards.ProgressTracker
            : null;
    }

    function setTrackerContext(ctx) {
        const tracker = getTracker();
        if (!tracker) {
            return null;
        }

        tracker.setContext({
            mode: 'practice',
            wordsetId: ctx.wordsetId,
            categoryIds: ctx.visibleCategoryIds
        });
        return tracker;
    }

    function buildProgressPayload(ctx, prompt, extra) {
        const word = prompt && prompt.target ? prompt.target : null;
        return $.extend({}, extra || {}, {
            recording_type: normalizeRecordingType(prompt && prompt.recordingType || ''),
            available_recording_types: Array.isArray(word && word.practice_recording_types)
                ? word.practice_recording_types.slice()
                : [],
            game_slug: normalizeGameSlug(prompt && prompt.gameSlug || getCurrentGameSlug(ctx))
        });
    }

    function markGameProgressChanged(ctx) {
        if (!ctx.isLoggedIn || ctx.offlineMode) return;
        ctx.gameProgressVersion = (ctx.gameProgressVersion || 0) + 1;
        ctx.launchEntryCache = {};
    }

    function gameLearningOptions(ctx, slug, words = []) {
        if (ctx.levelGame || ctx.directPictureGame || ctx.preReader || !root.LLGameLearning) return null;
        const bridge = ctx.offlineMode ? ctx.offlineBridge?.gameLearning : null;
        if (ctx.offlineMode ? !bridge : !ctx.inGameLearning) return null;
        return {
            slug, wordsetId: ctx.wordsetId, lesson: ctx.lessonCategoryId,
            scope: ctx.progressStorageScope || (!ctx.isLoggedIn ? 'guest' : ''),
            nonce: ctx.nonce || ctx.publicGamesNonce, ajaxUrl: ctx.ajaxUrl,
            exclude: words.map(word => word.id),
            load: bridge?.load,
            learned(raw) {
                if (ctx !== api.__ctx) return;
                if (bridge) { bridge.learned?.(raw); return; }
                if (!ctx.isLoggedIn) return;
                const tracker = setTrackerContext(ctx);
                if (!tracker?.trackWordOutcome || !tracker.trackWordExposure) return;
                const word = normalizeWord(raw, ctx);
                const study = {mode: 'learning', word, wordsetId: ctx.wordsetId, categoryId: word.category_id,
                    categoryName: word.category_name};
                // Incomplete sequences stay out of the studied deck. Release just the actual three
                // first-try answers when complete. Daily Learn can recognise this like other
                // learning activity, without submitting any Practice or level rotation event.
                const payload = {game_slug: slug, event_source: 'game_learning', recording_type: 'isolation'};
                tracker.trackWordExposure({...study, payload: {...payload, event_source: 'learning_introduction'}});
                for (const choices of [2, 3, 4]) {
                    tracker.trackWordOutcome({...study, isCorrect: true, hadWrongBefore: false,
                        payload: {...payload, option_count: choices}});
                }
                markGameProgressChanged(ctx);
                flushProgress(ctx);
            }
        };
    }

    function queueExposureOnce(ctx, prompt, extraPayload) {
        const tracker = setTrackerContext(ctx);
        if (!tracker || !prompt || prompt.exposureTracked || !prompt.target) {
            return null;
        }

        prompt.exposureTracked = true;
        markGameProgressChanged(ctx);
        return tracker.trackWordExposure({
            mode: 'practice',
            word: prompt.target,
            wordsetId: ctx.wordsetId,
            categoryId: prompt.target.category_id,
            categoryName: prompt.target.category_name,
            payload: buildProgressPayload(ctx, prompt, extraPayload || {})
        });
    }

    function queueOutcome(ctx, prompt, isCorrect, hadWrongBefore, extraPayload) {
        const tracker = setTrackerContext(ctx);
        if (!tracker || !prompt || !prompt.target) {
            return null;
        }

        const payload = buildProgressPayload(ctx, prompt, extraPayload || {});
        const scope = ctx.levelGame;
        if (isCorrect && scope?.entry?.rotation_turn && scope.slug === payload.game_slug) {
            payload.level_rotation_turn = scope.entry.rotation_turn;
        }
        markGameProgressChanged(ctx);
        return tracker.trackWordOutcome({
            mode: 'practice',
            word: prompt.target,
            wordsetId: ctx.wordsetId,
            categoryId: prompt.target.category_id,
            categoryName: prompt.target.category_name,
            isCorrect: !!isCorrect,
            hadWrongBefore: !!hadWrongBefore,
            payload: payload
        });
    }

    function flushProgress(ctx) {
        const tracker = getTracker();
        if (!tracker || typeof tracker.flush !== 'function') {
            return null;
        }
        return tracker.flush({ immediate: true });
    }

    function flushGameStudy(ctx, launch = null) {
        const tracker = getTracker();
        if (!ctx.isLoggedIn || ctx.offlineMode || !tracker?.flush) return null;
        if (ctx.gameProgressVersion === ctx.syncedGameProgressVersion && tracker.hasPendingWordsetSync?.(ctx.wordsetId)) {
            markGameProgressChanged(ctx);
        }
        const version = ctx.gameProgressVersion;
        if (!version || ctx.syncedGameProgressVersion === version) return null;

        // Finishing a run may already have sent its answers. Join that request before
        // opening another activity or returning to the wordset, with a bounded wait.
        let expired = false;
        let timer;
        const timeout = new Promise(resolve => {
            timer = root.setTimeout(() => { expired = true; resolve(); }, 2000);
        });
        const sync = async function () {
            while (!expired && ctx.pendingLaunch === launch) {
                const result = await tracker.flush({ immediate: true, waitForInFlight: true });
                if (result?.failed || result?.partial_failure || result?.deferred || result?.stale_context || result?.in_flight) return;
                if (!result?.queued) {
                    ctx.syncedGameProgressVersion = version;
                    return;
                }
            }
        };
        return Promise.race([timeout, sync().catch(() => {})]).finally(() => root.clearTimeout(timer));
    }

    function updateProgressGlobals(ctx) {
        const runtimeMode = ctx.offlineMode ? 'offline' : (String(ctx.runtimeMode || '').trim().toLowerCase() || 'wp');
        root.llToolsFlashcardsData = $.extend({}, root.llToolsFlashcardsData || {}, {
            runtimeMode: runtimeMode,
            ajaxurl: ctx.ajaxUrl,
            userStudyNonce: ctx.nonce,
            isUserLoggedIn: ctx.isLoggedIn,
            progressStorageScope: ctx.progressStorageScope,
            wordsetIds: ctx.wordsetId ? [ctx.wordsetId] : []
        });
        root.llToolsStudyData = $.extend({}, root.llToolsStudyData || {}, {
            ajaxUrl: ctx.ajaxUrl,
            nonce: ctx.nonce,
            isLoggedIn: ctx.isLoggedIn
        });
        const tracker = getTracker();
        if (tracker && typeof tracker.setAuthContext === 'function') {
            tracker.setAuthContext({
                ajaxUrl: ctx.ajaxUrl,
                nonce: ctx.nonce,
                isUserLoggedIn: ctx.isLoggedIn,
                progressStorageScope: ctx.progressStorageScope
            });
        }
    }

    function drawRoundedRect(context, x, y, width, height, radius) {
        const r = Math.max(4, Math.min(radius, width / 2, height / 2));
        context.beginPath();
        context.moveTo(x + r, y);
        context.lineTo(x + width - r, y);
        context.quadraticCurveTo(x + width, y, x + width, y + r);
        context.lineTo(x + width, y + height - r);
        context.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
        context.lineTo(x + r, y + height);
        context.quadraticCurveTo(x, y + height, x, y + height - r);
        context.lineTo(x, y + r);
        context.quadraticCurveTo(x, y, x + r, y);
        context.closePath();
    }

    function getCardRadius(card) {
        return Math.max(10, Math.min(18, Math.min(card.width, card.height) * 0.18));
    }

    function getCardAmbientMotion(card, now) {
        const motionTime = Math.max(0, Number(now) || 0) / 1000;
        const revealMs = Math.max(0, toInt(card && card.entryRevealMs));
        const revealProgress = revealMs > 0
            ? clamp((Math.max(0, Number(now) - Number(card.entryStartedAt || 0))) / revealMs, 0, 1)
            : 1;
        const motionStrength = 0.3 + (0.7 * revealProgress);
        const bobPrimary = Math.sin((motionTime * Number(card && card.motionBobHzPrimary || 0.18) * Math.PI * 2) + Number(card && card.motionBobPhasePrimary || 0))
            * Number(card && card.motionBobAmplitudePrimary || 0);
        const bobSecondary = Math.sin((motionTime * Number(card && card.motionBobHzSecondary || 0.27) * Math.PI * 2) + Number(card && card.motionBobPhaseSecondary || 0))
            * Number(card && card.motionBobAmplitudeSecondary || 0);
        const tiltPrimary = Math.sin((motionTime * Number(card && card.motionTiltHzPrimary || 0.12) * Math.PI * 2) + Number(card && card.motionTiltPhasePrimary || 0))
            * Number(card && card.motionTiltAmplitudePrimary || 0);
        const tiltSecondary = Math.sin((motionTime * Number(card && card.motionTiltHzSecondary || 0.19) * Math.PI * 2) + Number(card && card.motionTiltPhaseSecondary || 0))
            * Number(card && card.motionTiltAmplitudeSecondary || 0);

        return {
            bobY: (bobPrimary + bobSecondary) * motionStrength,
            tilt: (tiltPrimary + tiltSecondary) * motionStrength
        };
    }

    function getCardDimensions(run, aspectRatio) {
        const bubbleLayout = run.metrics?.bubbleLayout;
        if (bubbleLayout) {
            return { width: bubbleLayout.diameter, height: bubbleLayout.diameter, aspectRatio: 1 };
        }

        const ratio = clampAspectRatio(aspectRatio) || CARD_RATIO_DEFAULT;
        const maxWidth = Math.max(1, Number(run && run.metrics && run.metrics.cardWidth) || 1);
        const maxHeight = Math.max(1, Number(run && run.metrics && run.metrics.cardHeight) || 1);

        let width = maxWidth;
        let height = width / ratio;
        if (height > maxHeight) {
            height = maxHeight;
            width = height * ratio;
        }

        return {
            width: Math.round(width * 100) / 100,
            height: Math.round(height * 100) / 100,
            aspectRatio: ratio
        };
    }

    function getWordImageAspectRatio(ctx, word) {
        const image = loadWordImage(ctx, word);
        if (!image || !image.complete || image.naturalWidth <= 0 || image.naturalHeight <= 0) {
            return null;
        }
        return clampAspectRatio(image.naturalWidth / image.naturalHeight);
    }

    function applyCardDimensions(ctx, run, card) {
        if (!run || !card) {
            return;
        }

        const isBubble = isBubblePopRun(ctx, run);
        const aspect = run.practiceChoices === 1 || isBubble ? 1 : getWordImageAspectRatio(ctx, card.word);
        const dimensions = getCardDimensions(run, aspect);
        card.width = dimensions.width;
        card.height = dimensions.height;
        card.aspectRatio = dimensions.aspectRatio;
        if (isBubble || isSpeakingStackRun(ctx, run)) {
            return;
        }
        card.x = laneCenterX(run, card.laneIndex);
    }

    function getImageResource(ctx, word) {
        const url = String(word && word.image || '');
        if (!url) {
            return null;
        }
        if (ctx.imageCache[url]) {
            return ctx.imageCache[url];
        }

        const image = new Image();
        const resource = {
            image: image,
            status: 'loading',
            promise: null
        };

        image.decoding = 'async';
        resource.promise = new Promise(function (resolve) {
            let settled = false;
            let timeoutId = 0;

            const cleanup = function () {
                resource.cancel = null;
                image.removeEventListener('load', onLoad);
                image.removeEventListener('error', onError);
                if (timeoutId) {
                    root.clearTimeout(timeoutId);
                    timeoutId = 0;
                }
            };

            const finish = function (isLoaded) {
                if (settled) {
                    return;
                }
                settled = true;
                resource.status = isLoaded ? 'loaded' : 'error';
                cleanup();
                resolve(!!isLoaded);
            };

            const onLoad = function () {
                const run = ctx && ctx.run;
                let speakingStackLayoutChanged = false;
                if (run && Array.isArray(run.cards)) {
                    run.cards.forEach(function (card) {
                        if (toInt(card && card.word && card.word.id) === toInt(word && word.id)) {
                            applyCardDimensions(ctx, run, card);
                            speakingStackLayoutChanged = speakingStackLayoutChanged || isSpeakingStackRun(ctx, run);
                        }
                    });
                    if (speakingStackLayoutChanged) {
                        relayoutSpeakingStackCards(ctx, run);
                    }
                }
                finish(image.naturalWidth > 0 && image.naturalHeight > 0);
            };

            const onError = function () {
                finish(false);
            };

            resource.cancel = function () {
                finish(false);
                image.removeAttribute('src');
            };
            image.addEventListener('load', onLoad);
            image.addEventListener('error', onError);
            timeoutId = root.setTimeout(resource.cancel, getAssetPreloadTimeoutMs(ctx));

            try {
                image.src = url;
                if (image.complete) {
                    onLoad();
                }
            } catch (_) {
                onError();
            }
        });

        ctx.imageCache[url] = resource;
        return resource;
    }

    function loadWordImage(ctx, word) {
        const resource = getImageResource(ctx, word);
        return resource ? resource.image : null;
    }

    function ensureWordImageLoaded(ctx, word) {
        const resource = getImageResource(ctx, word);
        return resource ? resource.promise : Promise.resolve(false);
    }

    function getAudioPreloadResource(ctx, url) {
        const source = String(url || '');
        if (!source) {
            return null;
        }
        if (ctx.audioPreloadCache[source]) {
            return ctx.audioPreloadCache[source];
        }

        const audio = new Audio();
        const resource = {
            audio: audio,
            status: 'loading',
            promise: null
        };

        audio.preload = 'auto';
        resource.promise = new Promise(function (resolve) {
            let settled = false;
            let timeoutId = 0;

            const cleanup = function () {
                resource.cancel = null;
                audio.removeEventListener('canplaythrough', onReady);
                audio.removeEventListener('canplay', onReady);
                audio.removeEventListener('loadeddata', onReady);
                audio.removeEventListener('error', onError);
                if (timeoutId) {
                    root.clearTimeout(timeoutId);
                    timeoutId = 0;
                }
            };

            const finish = function (isLoaded) {
                if (settled) {
                    return;
                }
                settled = true;
                resource.status = isLoaded ? 'loaded' : 'error';
                cleanup();
                resolve(!!isLoaded);
            };

            const onReady = function () {
                finish(true);
            };

            const onError = function () {
                finish(false);
            };

            resource.cancel = function () {
                finish(false);
                audio.removeAttribute('src');
                audio.load();
            };
            audio.addEventListener('canplaythrough', onReady);
            audio.addEventListener('canplay', onReady);
            audio.addEventListener('loadeddata', onReady);
            audio.addEventListener('error', onError);
            timeoutId = root.setTimeout(resource.cancel, getAssetPreloadTimeoutMs(ctx));

            try {
                audio.src = source;
                if (audio.readyState >= 2) {
                    onReady();
                    return;
                }
                if (typeof audio.load === 'function') {
                    audio.load();
                }
            } catch (_) {
                onError();
            }
        });

        ctx.audioPreloadCache[source] = resource;
        return resource;
    }

    // A Bubble Pop refill can arrive while the previous prompt is still on
    // screen. Retain that prompt and the new batch, never the whole course.
    // Passing no run retires even failed resources so a retry can load them.
    function pruneGamePreloads(ctx, run) {
        const images = new Set();
        const audio = new Set();
        if (run) {
            for (const card of run.cards) images.add(card.word.image);
            for (const word of run.words) {
                images.add(word.image);
                audio.add(word.audio);
                for (const file of word.audio_files) audio.add(file.url);
            }
            audio.add(run.prompt?.audioUrl);
            for (const type of ['correct', 'wrong']) {
                for (const source of getFeedbackAudioSources(ctx, type, run)) audio.add(source);
            }
        }
        for (const [cache, keep] of [[ctx.imageCache, images], [ctx.audioPreloadCache, audio]]) {
            for (const url of Object.keys(cache)) {
                if (keep.has(url)) continue;
                cache[url].cancel?.();
                delete cache[url];
            }
        }
    }

    function ensureAudioLoaded(ctx, url) {
        const resource = getAudioPreloadResource(ctx, url);
        return resource ? resource.promise : Promise.resolve(false);
    }

    function getLoadedAudioDurationMs(ctx, url) {
        const resource = getAudioPreloadResource(ctx, url);
        const durationSeconds = Number(resource && resource.audio && resource.audio.duration);
        if (!durationSeconds || !isFinite(durationSeconds) || durationSeconds <= 0) {
            return 0;
        }
        return durationSeconds * 1000;
    }

    function renderBackground(ctx, run) {
        const context = ctx.canvasContext;
        context.clearRect(0, 0, run.width, run.height);

        if (isSpeakingStackRun(ctx, run)) {
            const sky = context.createLinearGradient(0, 0, 0, run.height);
            sky.addColorStop(0, '#7BC9FF');
            sky.addColorStop(0.58, '#AEE2FF');
            sky.addColorStop(1, '#DFF4FF');
            context.fillStyle = sky;
            context.fillRect(0, 0, run.width, run.height);

            const sunGlow = context.createRadialGradient(run.width * 0.82, run.height * 0.14, 0, run.width * 0.82, run.height * 0.14, run.width * 0.24);
            sunGlow.addColorStop(0, 'rgba(255, 243, 176, 0.92)');
            sunGlow.addColorStop(0.34, 'rgba(255, 230, 128, 0.34)');
            sunGlow.addColorStop(1, 'rgba(255, 230, 128, 0)');
            context.fillStyle = sunGlow;
            context.fillRect(0, 0, run.width, run.height);

            context.save();
            context.translate(run.width * 0.82, run.height * 0.14);
            context.fillStyle = '#FFF6B4';
            context.beginPath();
            context.arc(0, 0, Math.max(26, run.width * 0.035), 0, Math.PI * 2);
            context.fill();
            context.restore();

            run.stars.slice(0, 10).forEach(function (star, index) {
                const cloudX = Number(star.x || 0);
                const cloudY = clamp((Number(star.y || 0) * 0.38) + (index % 2 === 0 ? 6 : 0), 30, run.height * 0.48);
                const cloudWidth = 46 + (index % 4) * 14;
                const cloudHeight = 18 + (index % 3) * 6;

                context.save();
                context.globalAlpha = 0.12 + ((Number(star.alpha) || 0.2) * 0.46);
                context.fillStyle = '#FFFFFF';
                [
                    { x: -cloudWidth * 0.18, y: cloudHeight * 0.08, r: cloudHeight * 0.7 },
                    { x: cloudWidth * 0.08, y: -cloudHeight * 0.12, r: cloudHeight * 0.88 },
                    { x: cloudWidth * 0.34, y: cloudHeight * 0.1, r: cloudHeight * 0.66 }
                ].forEach(function (puff) {
                    context.beginPath();
                    context.arc(cloudX + puff.x, cloudY + puff.y, puff.r, 0, Math.PI * 2);
                    context.fill();
                });
                context.restore();
            });

            const groundTop = getSpeakingStackGroundTop(ctx, run);
            const ground = context.createLinearGradient(0, groundTop, 0, run.height);
            ground.addColorStop(0, '#76BE3A');
            ground.addColorStop(0.52, '#5EA52E');
            ground.addColorStop(1, '#417B1F');
            context.fillStyle = ground;
            context.fillRect(0, groundTop, run.width, run.height - groundTop);

            context.fillStyle = 'rgba(247, 255, 214, 0.44)';
            context.fillRect(0, groundTop, run.width, 5);

            context.fillStyle = 'rgba(102, 166, 44, 0.26)';
            context.beginPath();
            context.moveTo(0, groundTop + 6);
            context.quadraticCurveTo(run.width * 0.18, groundTop - 18, run.width * 0.38, groundTop + 8);
            context.quadraticCurveTo(run.width * 0.58, groundTop + 24, run.width * 0.82, groundTop - 10);
            context.quadraticCurveTo(run.width * 0.92, groundTop - 18, run.width, groundTop + 2);
            context.lineTo(run.width, run.height);
            context.lineTo(0, run.height);
            context.closePath();
            context.fill();
            return;
        }

        if (isBubblePopRun(ctx, run)) {
            renderBubbleReef(context, run);
            return;
        }

        const gradient = context.createLinearGradient(0, 0, 0, run.height);
        gradient.addColorStop(0, '#0F172A');
        gradient.addColorStop(0.48, '#132848');
        gradient.addColorStop(1, '#181B2B');
        context.fillStyle = gradient;
        context.fillRect(0, 0, run.width, run.height);

        const glow = context.createRadialGradient(run.width * 0.5, 36, 0, run.width * 0.5, 36, run.width * 0.45);
        glow.addColorStop(0, 'rgba(56, 189, 248, 0.18)');
        glow.addColorStop(1, 'rgba(56, 189, 248, 0)');
        context.fillStyle = glow;
        context.fillRect(0, 0, run.width, run.height);

        run.stars.forEach(function (star) {
            context.globalAlpha = star.alpha;
            context.fillStyle = '#F8FAFC';
            context.beginPath();
            context.arc(star.x, star.y, star.radius, 0, Math.PI * 2);
            context.fill();
        });
        context.globalAlpha = 1;

        context.strokeStyle = 'rgba(255,255,255,0.06)';
        context.lineWidth = 1;
        for (let laneIndex = 1; laneIndex < run.metrics.laneCount; laneIndex += 1) {
            const x = laneCenterX(run, laneIndex) - (run.metrics.laneWidth / 2);
            context.beginPath();
            context.moveTo(x, 0);
            context.lineTo(x, run.height);
            context.stroke();
        }
    }

    function createSpaceShipSprite(size) {
        const sprite = document.createElement('canvas');
        sprite.width = sprite.height = size;
        const pen = sprite.getContext('2d');
        pen.setTransform(size / 100, 0, 0, size / 100, size / 2, size / 2);
        pen.lineJoin = 'round';
        function plate(shape, color, outline) {
            const path = new Path2D(shape);
            pen.fillStyle = color;
            pen.fill(path);
            if (outline) {
                pen.lineWidth = 1.8;
                pen.strokeStyle = outline;
                pen.stroke(path);
            }
        }

        const exhaust = pen.createLinearGradient(0, 23, 0, 41);
        exhaust.addColorStop(0, '#E5FAFF');
        exhaust.addColorStop(0.4, '#73DBF1');
        exhaust.addColorStop(1, 'rgba(63, 155, 214, 0.35)');
        const canopy = pen.createLinearGradient(-6, -24, 6, -3);
        canopy.addColorStop(0, '#B3ECFA');
        canopy.addColorStop(0.4, '#56BBD9');
        canopy.addColorStop(1, '#23567F');

        // Swept wings and two engine nacelles. Mirror their geometry, with light falling from the left.
        for (const side of [-1, 1]) {
            pen.save();
            pen.scale(side, 1);
            plate('M10 23 H21 Q21 30 15 41 Q11 36 10 23Z', exhaust);
            plate('M13 24 H18 L15 34Z', '#E2FAFF');
            plate('M6 -24 L13 -12 L45 11 Q48 13 48 16 V24 L25 19 L19 25 L7 16Z',
                side < 0 ? '#CFDADF' : '#ABBDC7', '#263C50');
            plate('M9 -13 L46 15 V21 L25 15 L18 19Z', side < 0 ? '#879FAC' : '#627E90');
            plate('M31 3 L40 9 L40 13 L31 7Z', '#E5B34F');
            plate('M11 -10 Q15 -15 18 -9 L22 14 L21 25 H10 L8 11Z', '#516C7D', '#2B4255');
            plate('M12 -8 Q15 -12 17 -6 L19 10 L12 8Z', side < 0 ? '#E6EEF0' : '#B9CAD0');
            plate('M11 18 L21 19 V23 H11Z', '#263C50');
            pen.restore();
        }

        // The nose meets the shot origin. The inset canopy keeps the direction readable at phone size.
        plate('M0 -46 Q4 -44 7 -32 L11 -9 L9 12 L5 22 H-5 L-9 12 L-11 -9 L-7 -32 Q-4 -44 0 -46Z',
            '#E5EBEC', '#293F52');
        plate('M0 -45 Q5 -40 7 -30 L10 -9 L8 11 L4 20 H0Z', '#A7BBC6');
        plate('M0 -29 C5 -25 7 -16 6 -10 L3 -3 H-3 L-6 -10 C-7 -17 -5 -25 0 -29Z', canopy, '#29465E');
        plate('M-4 -18 Q-3 -23 0 -26 L-1 -16 L-4 -11Z', '#C8F3FA');
        plate('M-3 4 L0 2 L3 4 L2 13 H-2Z', '#657E8B');
        return sprite;
    }

    function renderShip(ctx, run) {
        if (!isSpaceShooterRun(ctx, run)) return;
        const width = run.metrics.shipWidth;
        // Paint the artwork once at the current backing resolution; moving the ship only blits it.
        const size = Math.max(1, Math.round(width * ctx.canvas.width / run.width));
        if (run.shipSprite?.width !== size) run.shipSprite = createSpaceShipSprite(size);
        ctx.canvasContext.drawImage(run.shipSprite, run.shipX - width / 2, run.metrics.shipY - width / 2, width, width);
    }

    function renderBullets(ctx, run) {
        if (!isSpaceShooterRun(ctx, run)) {
            return;
        }
        const context = ctx.canvasContext;
        run.bullets.forEach(function (bullet) {
            const radius = bullet.radius;
            context.fillStyle = '#53AEC8';
            context.beginPath();
            context.moveTo(bullet.x - radius, bullet.y);
            context.arc(bullet.x, bullet.y, radius, Math.PI, 2 * Math.PI);
            context.quadraticCurveTo(bullet.x + radius, bullet.y + radius * 0.7, bullet.x, bullet.y + radius * 2.6);
            context.quadraticCurveTo(bullet.x - radius, bullet.y + radius * 0.7, bullet.x - radius, bullet.y);
            context.fill();
            context.fillStyle = '#E1FBFF';
            context.beginPath();
            context.arc(bullet.x, bullet.y, radius * 0.56, 0, Math.PI * 2);
            context.fill();
        });
    }

    function drawImageContain(context, image, x, y, width, height) {
        if (!image || !image.complete || image.naturalWidth <= 0 || image.naturalHeight <= 0) {
            return false;
        }

        const containScale = Math.min(
            width / Math.max(1, image.naturalWidth),
            height / Math.max(1, image.naturalHeight)
        );
        const drawWidth = image.naturalWidth * containScale;
        const drawHeight = image.naturalHeight * containScale;
        const drawX = x + ((width - drawWidth) / 2);
        const drawY = y + ((height - drawHeight) / 2);

        context.drawImage(image, drawX, drawY, drawWidth, drawHeight);
        return true;
    }

    function getBubbleRadius(card) {
        return Math.max(1, Math.min(card.width, card.height) * 0.5);
    }

    function getBubbleAnswerWindowMs(run) {
        const rampTurns = Math.max(1, toInt(run.speedRampTurns) || 10);
        const rampProgress = Math.min(run.promptsResolved / rampTurns, 1);
        const laterSteps = Math.floor(Math.max(0, run.promptsResolved - rampTurns) / 3);
        return Math.max(3000, 5200 - (1100 * rampProgress) - (180 * laterSteps));
    }

    function getFloatingBodyRadius(body) {
        const explicitRadius = Number(body && body.radius);
        if (isFinite(explicitRadius) && explicitRadius > 0) {
            return explicitRadius;
        }
        return getBubbleRadius(body);
    }

    function getBubbleMovementPadding(width, height) {
        return Math.min(12, Math.min(width, height) * 0.025);
    }

    function getBubbleMovementBounds(run, radius) {
        const bubbleRadius = Math.max(1, Number(radius) || 1);
        const padding = getBubbleMovementPadding(run.width, run.height);
        return {
            minX: bubbleRadius + padding,
            maxX: run.width - bubbleRadius - padding,
            minY: bubbleRadius + padding,
            maxY: run.height - bubbleRadius - padding
        };
    }

    function setFloatingBodyPosition(run, body, x, y, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const bounds = getBubbleMovementBounds(run, getFloatingBodyRadius(body));
        body.x = opts.clampX === false
            ? (Number(x) || 0)
            : clamp(Number(x) || 0, bounds.minX, bounds.maxX);
        body.y = opts.clampY === false
            ? (Number(y) || 0)
            : clamp(Number(y) || 0, bounds.minY, bounds.maxY);
    }

    function getBubbleFloatOffsets(card, now, strength) {
        const time = Math.max(0, Number(now) || 0) / 1000;
        const offsetX = (
            Math.sin((time * Number(card && card.bubbleFloatHzXPrimary || 0.14) * Math.PI * 2) + Number(card && card.bubbleFloatPhaseXPrimary || 0))
                * Number(card && card.bubbleFloatAmplitudeXPrimary || 0)
        ) + (
            Math.sin((time * Number(card && card.bubbleFloatHzXSecondary || 0.26) * Math.PI * 2) + Number(card && card.bubbleFloatPhaseXSecondary || 0))
                * Number(card && card.bubbleFloatAmplitudeXSecondary || 0)
        );
        const offsetY = (
            Math.sin((time * Number(card && card.bubbleFloatHzYPrimary || 0.18) * Math.PI * 2) + Number(card && card.bubbleFloatPhaseYPrimary || 0))
                * Number(card && card.bubbleFloatAmplitudeYPrimary || 0)
        ) + (
            Math.sin((time * Number(card && card.bubbleFloatHzYSecondary || 0.31) * Math.PI * 2) + Number(card && card.bubbleFloatPhaseYSecondary || 0))
                * Number(card && card.bubbleFloatAmplitudeYSecondary || 0)
        );
        return {
            x: offsetX,
            y: offsetY
        };
    }

    function ensureBubbleFloatReference(card, now) {
        if (!card) {
            return { x: 0, y: 0 };
        }

        const rawOffsets = getBubbleFloatOffsets(card, now);
        if (!isFinite(Number(card.bubbleFloatReferenceX)) || !isFinite(Number(card.bubbleFloatReferenceY))) {
            card.bubbleFloatReferenceX = rawOffsets.x;
            card.bubbleFloatReferenceY = rawOffsets.y;
        }
        return rawOffsets;
    }

    function getRelativeBubbleFloatOffsets(card, now, strength) {
        const scale = isFinite(Number(strength)) ? Number(strength) : 1;
        const rawOffsets = ensureBubbleFloatReference(card, now);
        return {
            x: (rawOffsets.x - Number(card.bubbleFloatReferenceX || 0)) * scale,
            y: (rawOffsets.y - Number(card.bubbleFloatReferenceY || 0)) * scale
        };
    }

    function persistFloatingBodyBasePosition(body, offsets, xKey, yKey) {
        if (!body) {
            return;
        }

        const nextXKey = String(xKey || '');
        const nextYKey = String(yKey || '');
        if (!nextXKey || !nextYKey) {
            return;
        }

        const offsetX = Number(offsets && offsets.x) || 0;
        const offsetY = Number(offsets && offsets.y) || 0;
        body[nextXKey] = Number(body.x || 0) - offsetX;
        body[nextYKey] = Number(body.y || 0) - offsetY;
    }

    function addFloatingBodyImpulse(body, impulseX, impulseY) {
        if (!body) {
            return;
        }

        body.bubbleImpulseVelocityX = clamp((Number(body.bubbleImpulseVelocityX) || 0) + (Number(impulseX) || 0), -160, 160);
        body.bubbleImpulseVelocityY = clamp((Number(body.bubbleImpulseVelocityY) || 0) + (Number(impulseY) || 0), -160, 160);
    }

    function applyBubbleBlastImpulse(run, sourceX, sourceY, sourceRadius, excludedBody) {
        if (!run) {
            return;
        }

        const originX = Number(sourceX) || 0;
        const originY = Number(sourceY) || 0;
        const radius = Math.max(24, Number(sourceRadius) || 24);
        const effectRadius = Math.max(170, radius * 4.2);
        const maxImpulse = Math.max(150, radius * 4);
        const bodies = []
            .concat(Array.isArray(run.cards) ? run.cards : [])
            .concat(Array.isArray(run.decorativeBubbles) ? run.decorativeBubbles : []);

        bodies.forEach(function (body) {
            if (!body || body === excludedBody || body.exploding) {
                return;
            }
            if (body.word && body.entryRevealMs > 0) {
                return;
            }

            const dx = Number(body.x) - originX;
            const dy = Number(body.y) - originY;
            const distance = Math.sqrt((dx * dx) + (dy * dy));
            if (distance > effectRadius) {
                return;
            }

            const normalizedDistance = clamp(distance / effectRadius, 0, 1);
            const strength = Math.pow(1 - normalizedDistance, 1.45);
            if (strength <= 0) {
                return;
            }

            const directionX = distance > 0.001 ? (dx / distance) : (Math.random() < 0.5 ? -1 : 1);
            const directionY = distance > 0.001 ? (dy / distance) : -0.25;
            const impulse = maxImpulse * strength;
            addFloatingBodyImpulse(body, directionX * impulse, directionY * impulse);
        });
    }

    function resolveFloatingBubbleOverlaps(run, bodies, gap) {
        const list = Array.isArray(bodies) ? bodies.filter(Boolean) : [];
        const padding = Math.max(0, Number(gap) || 0);
        for (let pass = 0; pass < 3; pass += 1) {
            let moved = false;
            for (let leftIndex = 0; leftIndex < list.length; leftIndex += 1) {
                for (let rightIndex = leftIndex + 1; rightIndex < list.length; rightIndex += 1) {
                    const left = list[leftIndex];
                    const right = list[rightIndex];
                    const dx = Number(right.x) - Number(left.x);
                    const dy = Number(right.y) - Number(left.y);
                    const distance = Math.sqrt((dx * dx) + (dy * dy)) || 0.001;
                    const minimumDistance = getFloatingBodyRadius(left) + getFloatingBodyRadius(right) + padding;
                    if (distance >= minimumDistance) {
                        continue;
                    }

                    const overlap = minimumDistance - distance;
                    const normalX = dx / distance;
                    const normalY = dy / distance;
                    setFloatingBodyPosition(run, left, Number(left.x) - (normalX * overlap * 0.5), Number(left.y) - (normalY * overlap * 0.5), {
                        clampY: false
                    });
                    setFloatingBodyPosition(run, right, Number(right.x) + (normalX * overlap * 0.5), Number(right.y) + (normalY * overlap * 0.5), {
                        clampY: false
                    });
                    moved = true;
                }
            }
            if (!moved) {
                break;
            }
        }
    }

    function placeBubblePromptCards(run, cards) {
        const { diameter } = run.metrics.bubbleLayout;
        cards.forEach(function (card) {
            setBubbleCardPath(run, card);
            card.bubbleFloatAmplitudeXPrimary = diameter * randomBetween(0.015, 0.035);
            card.bubbleFloatAmplitudeXSecondary = diameter * randomBetween(0.005, 0.012);
            card.bubbleFloatAmplitudeYPrimary = diameter * randomBetween(0.012, 0.024);
            card.bubbleFloatAmplitudeYSecondary = diameter * randomBetween(0.004, 0.01);
            card.bubbleFloatHzXPrimary = randomBetween(0.08, 0.17);
            card.bubbleFloatHzXSecondary = randomBetween(0.16, 0.28);
            card.bubbleFloatHzYPrimary = randomBetween(0.1, 0.2);
            card.bubbleFloatHzYSecondary = randomBetween(0.18, 0.32);
            card.bubbleFloatPhaseXPrimary = randomBetween(0, Math.PI * 2);
            card.bubbleFloatPhaseXSecondary = randomBetween(0, Math.PI * 2);
            card.bubbleFloatPhaseYPrimary = randomBetween(0, Math.PI * 2);
            card.bubbleFloatPhaseYSecondary = randomBetween(0, Math.PI * 2);
        });
    }

    function refreshBubblePromptCardPositions(run, now) {
        // Fade the small wobble near the edge so it cannot push a bubble past its deadline.
        const travelWobble = Math.min(1, (1 - getBubbleTravelProgress(run)) * 6);
        run.cards.forEach(function (card) {
            if (!card || card.exploding || card.entryRevealMs > 0) {
                return;
            }

            if (run.practiceChoices === 1 && !card.resolvedFalling) {
                centerPracticeIntro(run, card);
                return;
            }
            const strength = card.resolvedFalling ? 0.32 : travelWobble;
            const offsets = getRelativeBubbleFloatOffsets(card, now, strength);
            const nudge = card.resolvedFalling ? 0 : strength * 0.04;
            card.x = card.bubbleBaseX + offsets.x + card.bubbleImpulseVelocityX * nudge;
            card.y = card.bubbleBaseY + offsets.y + card.bubbleImpulseVelocityY * nudge;
        });
    }

    function getDecorativeBubbleTargetCount(run) {
        return run.width < 480 ? 9 : 13;
    }

    function createDecorativeBubble(run, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const radius = randomBetween(10, 23);
        const bounds = getBubbleMovementBounds(run, radius);
        const bubble = {
            id: toInt(run.decorativeBubbleIdCounter) + 1,
            radius: radius,
            baseX: clamp(Number(opts.baseX) || randomBetween(bounds.minX, bounds.maxX), bounds.minX, bounds.maxX),
            baseY: isFinite(Number(opts.baseY)) ? Number(opts.baseY) : randomBetween(bounds.minY, run.height + radius),
            x: 0,
            y: 0,
            speed: randomBetween(6, 15),
            wanderVelocityX: (Math.random() < 0.5 ? -1 : 1) * randomBetween(1.5, 4.5),
            driftXAmplitudePrimary: randomBetween(2.5, 7),
            driftXAmplitudeSecondary: randomBetween(1, 4),
            driftYAmplitudePrimary: randomBetween(1.5, 5.5),
            driftYAmplitudeSecondary: randomBetween(0.8, 3),
            driftHzXPrimary: randomBetween(0.06, 0.14),
            driftHzXSecondary: randomBetween(0.14, 0.24),
            driftHzYPrimary: randomBetween(0.08, 0.18),
            driftHzYSecondary: randomBetween(0.16, 0.28),
            driftPhaseXPrimary: randomBetween(0, Math.PI * 2),
            driftPhaseXSecondary: randomBetween(0, Math.PI * 2),
            driftPhaseYPrimary: randomBetween(0, Math.PI * 2),
            driftPhaseYSecondary: randomBetween(0, Math.PI * 2),
            bubbleImpulseVelocityX: 0,
            bubbleImpulseVelocityY: 0,
            alpha: randomBetween(0.14, 0.28),
            exploding: false,
            removeAt: 0
        };
        run.decorativeBubbleIdCounter = bubble.id;
        setFloatingBodyPosition(run, bubble, bubble.baseX, bubble.baseY, {
            clampY: false
        });
        return bubble;
    }

    function seedDecorativeBubbles(run) {
        if (!run) {
            return;
        }
        // Prepare the small reusable sprites before the learner's first tap.
        if (!practiceMotion?.matches) {
            run.bubbleFlash ??= bubbleFlashSprite();
            run.bubbleDrop ??= bubbleDropSprite();
        }
        if (!Array.isArray(run.decorativeBubbles)) {
            run.decorativeBubbles = [];
        }
        const targetCount = getDecorativeBubbleTargetCount(run);
        while (run.decorativeBubbles.length < targetCount) {
            run.decorativeBubbles.push(createDecorativeBubble(run));
        }
    }

    function updateDecorativeBubblePositions(run, now, dt) {
        if (!run) {
            return;
        }

        run.decorativeBubbles.forEach(function (bubble) {
            if (!bubble || bubble.exploding) {
                return;
            }

            const bounds = getBubbleMovementBounds(run, bubble.radius);
            const impulseDamping = Math.max(0, 1 - (5.2 * dt));
            bubble.bubbleImpulseVelocityX = (Number(bubble.bubbleImpulseVelocityX) || 0) * impulseDamping;
            bubble.bubbleImpulseVelocityY = (Number(bubble.bubbleImpulseVelocityY) || 0) * impulseDamping;
            const velocity = clampVectorMagnitude(
                Number(bubble.wanderVelocityX) + (Number(bubble.bubbleImpulseVelocityX) || 0),
                -bubble.speed + (Number(bubble.bubbleImpulseVelocityY) || 0),
                BUBBLE_DECORATIVE_MAX_SPEED
            );
            bubble.baseY += (velocity.y * dt);
            bubble.baseX += (velocity.x * dt);
            if (bubble.baseX <= bounds.minX || bubble.baseX >= bounds.maxX) {
                bubble.wanderVelocityX *= -1;
                bubble.baseX = clamp(bubble.baseX, bounds.minX, bounds.maxX);
            }

            const offsets = {
                x: (
                    Math.sin((now / 1000 * bubble.driftHzXPrimary * Math.PI * 2) + bubble.driftPhaseXPrimary) * bubble.driftXAmplitudePrimary
                ) + (
                    Math.sin((now / 1000 * bubble.driftHzXSecondary * Math.PI * 2) + bubble.driftPhaseXSecondary) * bubble.driftXAmplitudeSecondary
                ),
                y: (
                    Math.sin((now / 1000 * bubble.driftHzYPrimary * Math.PI * 2) + bubble.driftPhaseYPrimary) * bubble.driftYAmplitudePrimary
                ) + (
                    Math.sin((now / 1000 * bubble.driftHzYSecondary * Math.PI * 2) + bubble.driftPhaseYSecondary) * bubble.driftYAmplitudeSecondary
                )
            };

            bubble._driftFrameOffsets = offsets;
            setFloatingBodyPosition(run, bubble, bubble.baseX + offsets.x, bubble.baseY + offsets.y, {
                clampY: false
            });
        });

        const floatingBubbles = run.decorativeBubbles.filter(function (bubble) {
            return bubble && !bubble.exploding;
        });
        resolveFloatingBubbleOverlaps(run, floatingBubbles, 6);
        floatingBubbles.forEach(function (bubble) {
            persistFloatingBodyBasePosition(bubble, bubble._driftFrameOffsets, 'baseX', 'baseY');
            delete bubble._driftFrameOffsets;
        });

        run.decorativeBubbles = run.decorativeBubbles.filter(function (bubble) {
            if (!bubble) {
                return false;
            }
            if (bubble.exploding) {
                return now < bubble.removeAt;
            }
            return (bubble.y + bubble.radius) > (-bubble.radius * 1.8);
        });
        seedDecorativeBubbles(run);
    }

    function renderBubbleReef(context, run) {
        const { width, height, dpr } = run;
        // Keep a single static backdrop. On large screens cap its longest side
        // independently of the full-resolution pictures and their hit areas.
        const scale = Math.min(dpr, 1.8, 1800 / Math.max(width, height));
        const pixelWidth = Math.max(1, Math.round(width * scale));
        const pixelHeight = Math.max(1, Math.round(height * scale));
        let reef = run.bubbleReef;
        if (!reef || reef.width !== pixelWidth || reef.height !== pixelHeight) {
            reef = document.createElement('canvas');
            reef.width = pixelWidth;
            reef.height = pixelHeight;
            const pen = reef.getContext('2d', { alpha: false });
            pen.setTransform(pixelWidth / width, 0, 0, pixelHeight / height, 0, 0);
            paintBubbleReef(pen, width, height);
            run.bubbleReef = reef;
        }
        context.drawImage(reef, 0, 0, width, height);
    }

    function paintBubbleReef(pen, width, height) {
        // A fixed seed keeps the same reef in place across screen rotations.
        let seed = 133;
        function random() {
            seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
            return seed / 4294967296;
        }
        function gradient(endY, top, bottom) {
            const fill = pen.createLinearGradient(0, 0, 0, endY);
            fill.addColorStop(0, top);
            fill.addColorStop(1, bottom);
            return fill;
        }
        function oval(x, y, rx, ry, fill, rotation = 0) {
            pen.fillStyle = fill;
            pen.beginPath();
            pen.ellipse(x, y, rx, ry, rotation, 0, Math.PI * 2);
            pen.fill();
        }
        function vein(x, y, cx, cy, endX, endY, lineWidth, color) {
            pen.strokeStyle = color;
            pen.lineWidth = lineWidth;
            pen.beginPath();
            pen.moveTo(x, y);
            pen.quadraticCurveTo(cx, cy, endX, endY);
            pen.stroke();
        }
        function coral(x, y, angle, length, depth, color) {
            const endX = x + Math.sin(angle) * length;
            const endY = y - Math.cos(angle) * length;
            vein(x, y, endX, y - length * 0.44, endX, endY, 2 + depth * 2, color);
            if (!depth) {
                oval(endX, endY, 2.2, 2.2, '#FFE6A7');
                return;
            }
            coral(endX, endY, angle - 0.22 - random() * 0.43, length * 0.72, depth - 1, color);
            coral(endX, endY, angle + 0.2 + random() * 0.47, length * 0.72, depth - 1, color);
        }

        const ocean = gradient(height, '#4CE7D2', '#022A4C');
        ocean.addColorStop(0.4, '#1687AE');
        ocean.addColorStop(0.76, '#074367');
        pen.fillStyle = ocean;
        pen.fillRect(0, 0, width, height);
        pen.fillStyle = gradient(height * 0.9, '#F0FFEF1C', '#DBFFFF00');
        for (let i = 0; i < 28; i += 1) {
            const top = random() * width * 1.4;
            const bottom = top - height * 0.56;
            const span = 2 + random() * width * 0.055;
            pen.beginPath();
            pen.moveTo(top, 0);
            pen.lineTo(top + span, 0);
            pen.lineTo(bottom + span * 2, height * 0.95);
            pen.lineTo(bottom, height * 0.95);
            pen.fill();
        }
        for (let i = 0; i < 150; i += 1) {
            oval(random() * width, random() * height * 0.075, random() * width * 0.08, random() * height * 0.006, '#D4FFFF14', -0.08);
        }
        ['#22769555', '#075770AA', '#022A4C'].forEach(function (color, layer) {
            pen.fillStyle = color;
            pen.beginPath();
            pen.moveTo(0, height);
            for (let n = 0; n <= 80; n += 1) {
                const t = n / 80;
                const ridge = 0.57 + 0.135 * layer - 0.27 * Math.pow(Math.abs(2 * t - 1), 4)
                    + 0.034 * Math.sin(18 * t + layer * 2) + 0.014 * random();
                pen.lineTo(t * width, height * ridge);
            }
            pen.lineTo(width, height);
            pen.fill();
        });
        for (let i = 0; i < 420; i += 1) {
            oval(random() * width, random() * height, 1, 1, random() > 0.7 ? '#B7FCFF63' : '#87F3FF29');
        }

        // Keep the high-contrast corals and fronds at the outer edges.
        pen.lineCap = 'round';
        const tints = ['#1BD1A7', '#FE8173', '#075770', '#1BD1A7'];
        [0, 1].forEach(function (edge) {
            for (let i = 0; i < 28; i += 1) {
                const inset = random() * Math.min(width * 0.22, height * 0.36);
                const scale = Math.min(1, width / 650) * (1 - inset / width * 2.4);
                pen.save();
                pen.translate(edge ? width - inset : inset, height * (0.9 + random() * 0.12));
                pen.scale(edge ? -scale : scale, scale);
                pen.globalAlpha = 0.45 + 0.55 * i / 28;
                const length = (random() * 0.36 + 0.09) * height;
                const color = tints[i % tints.length];
                if (i % 3 === 0) {
                    coral(0, 0, random() * 0.45 - 0.17, length * 0.32, 3, color);
                } else {
                    pen.rotate((random() - 0.38) * 0.85);
                    pen.beginPath();
                    pen.moveTo(0, 10);
                    pen.bezierCurveTo(-45, -length * 0.4, 24, -length * 0.58, 7, -length);
                    pen.bezierCurveTo(56, -length * 0.56, -10, -length * 0.35, 0, 8);
                    pen.fillStyle = gradient(-length, '#022A4C', color);
                    pen.fill();
                    vein(0, 0, -14, -length * 0.59, 14, -length * 0.77, 1, '#D9FFFF50');
                }
                pen.restore();
            }
        });
        for (let i = 0; i < 70; i += 1) {
            const x = random() * width;
            const y = height * (0.93 + random() * 0.09);
            const size = 4 + random() * Math.min(width, height) * 0.06;
            oval(x, y, size, size * 0.45, '#075770', random() * 0.36);
            oval(x, y - 2, size * 0.92, size * 0.4, '#022A4C');
        }
    }

    function renderDecorativeBubbles(ctx, run, now) {
        const context = ctx.canvasContext;
        run.decorativeBubbles.forEach(function (bubble) {
            if (!bubble) {
                return;
            }

            const exploding = !!bubble.exploding && now < bubble.removeAt;
            const duration = Math.max(140, toInt(bubble.explosionDuration) || 180);
            const progress = exploding ? clamp(1 - ((bubble.removeAt - now) / duration), 0, 1) : 0;

            context.save();
            context.translate(Number(bubble.x) || 0, Number(bubble.y) || 0);
            context.globalAlpha = Math.max(0, Number(bubble.alpha) || 0.18) * (exploding ? (1 - progress) : 1);
            context.scale(1 + (progress * 0.28), 1 + (progress * 0.28));

            const gradient = context.createRadialGradient(-bubble.radius * 0.32, -bubble.radius * 0.36, bubble.radius * 0.08, 0, 0, bubble.radius);
            gradient.addColorStop(0, 'rgba(255,255,255,0.72)');
            gradient.addColorStop(0.34, 'rgba(255,255,255,0.26)');
            gradient.addColorStop(1, 'rgba(255,255,255,0.04)');
            context.fillStyle = gradient;
            context.beginPath();
            context.arc(0, 0, bubble.radius, 0, Math.PI * 2);
            context.fill();

            context.strokeStyle = 'rgba(255,255,255,0.42)';
            context.lineWidth = 1.2;
            context.beginPath();
            context.arc(0, 0, bubble.radius, 0, Math.PI * 2);
            context.stroke();

            context.strokeStyle = 'rgba(255,255,255,0.34)';
            context.lineWidth = 0.9;
            context.beginPath();
            context.arc(-bubble.radius * 0.2, -bubble.radius * 0.24, bubble.radius * 0.24, Math.PI * 1.08, Math.PI * 1.86);
            context.stroke();
            context.restore();
        });
    }

    function popDecorativeBubble(run, bubble) {
        if (!run || !bubble || bubble.exploding) {
            return false;
        }

        const now = currentTimestamp();
        bubble.exploding = true;
        bubble.explosionDuration = 180;
        bubble.removeAt = now + 180;
        spawnExplosion(run, {
            x: bubble.x,
            y: bubble.y,
            radius: bubble.radius * 2.1,
            primaryColor: 'rgba(233, 248, 255, 0.88)',
            secondaryColor: 'rgba(154, 221, 255, 0.78)',
            duration: 220,
            style: 'bubble-pop',
            rayCount: 8
        });
        applyBubbleBlastImpulse(run, bubble.x, bubble.y, bubble.radius, bubble);
        return true;
    }

    function createBubbleGlass(radius, photoRadius, dpr) {
        // Share the translucent shell and its blurred shadows across all cards.
        const sprite = document.createElement('canvas');
        const extent = radius + 30;
        sprite.width = sprite.height = Math.ceil(2 * extent * dpr);
        const pen = sprite.getContext('2d');
        const scale = sprite.width / (2 * extent);
        pen.setTransform(scale, 0, 0, scale, sprite.width / 2, sprite.height / 2);
        pen.beginPath();
        pen.arc(0, 0, radius, 0, Math.PI * 2);
        pen.shadowBlur = 14 * scale;
        pen.shadowOffsetY = 9 * scale;
        pen.shadowColor = '#00244738';
        pen.fill();
        pen.shadowBlur = 0;
        pen.shadowOffsetY = 0;
        pen.globalCompositeOperation = 'destination-out';
        pen.fill();
        pen.globalCompositeOperation = 'source-over';

        const tint = pen.createLinearGradient(-radius * 0.56, -radius * 1.1, radius * 0.56, radius * 1.1);
        tint.addColorStop(0, '#BAFFFF50');
        tint.addColorStop(1, '#063A6830');
        pen.fillStyle = tint;
        pen.fill();
        const x = -radius * 0.16;
        const y = -radius * 0.36;
        const sheen = pen.createRadialGradient(x, y, 0, x, y, radius * 1.79);
        sheen.addColorStop(0, '#B7FEFF99');
        sheen.addColorStop(0.55, '#B7FEFF00');
        sheen.addColorStop(0.8, '#49C9E644');
        pen.fillStyle = sheen;
        pen.fill();
        const glow = pen.createRadialGradient(0, -5, Math.max(0, radius - 12), 0, -5, radius + 5);
        glow.addColorStop(0, '#89FFFF00');
        glow.addColorStop(0.7, '#89FFFF53');
        glow.addColorStop(1, '#89FFFFA6');
        pen.fillStyle = glow;
        pen.fill();
        pen.lineWidth = 2;
        pen.strokeStyle = '#BFFFFFC9';
        pen.beginPath();
        pen.arc(0, 0, radius - 1, 0, Math.PI * 2);
        pen.stroke();

        // White behind the photo also fills the letterbox on non-square images.
        pen.shadowColor = '#006584BF';
        pen.shadowBlur = 2 * scale;
        pen.shadowOffsetY = scale;
        pen.fillStyle = '#FFFFFF';
        pen.beginPath();
        pen.arc(0, 0, photoRadius, 0, Math.PI * 2);
        pen.fill();

        // Bake the soft halo into the rim. The bright reflection goes over the photo.
        const glint = new Path2D();
        glint.ellipse(-radius * 0.5, -radius * 0.63, radius * 0.24, radius * 0.09, -Math.PI / 5, 0, Math.PI * 2);
        pen.shadowColor = '#FFFFFF99';
        pen.shadowBlur = 5 * scale;
        pen.shadowOffsetY = 0;
        pen.fill(glint);
        return { sprite, glint, extent, radius, dpr };
    }

    const practiceMotion = root.matchMedia?.('(prefers-reduced-motion: reduce)');
    const practiceFeedback = new WeakMap();

    // A pointing fingertip and a ripple, inside the tappable area. The target
    // itself stays put so learners can listen again before they act.
    function drawPracticeTap(pen, x, y, radius, now, accepted) {
        const phase = practiceMotion?.matches ? 0.36 : (now % 1650) / 1650;
        pen.save();
        pen.translate(x, y);
        pen.scale(radius / 24, radius / 24);
        pen.lineWidth = 2;
        pen.strokeStyle = '#FFFBDB';
        pen.globalAlpha = accepted ? 0 : 1 - phase;
        pen.beginPath();
        pen.arc(0, 0, 24 + 11 * phase, 0, 2 * Math.PI);
        pen.stroke();
        pen.globalAlpha = 1;
        pen.fillStyle = accepted ? '#00876B' : '#FFCF60';
        pen.beginPath();
        pen.arc(0, 0, 23, 0, 2 * Math.PI);
        pen.fill();
        pen.stroke();
        pen.strokeStyle = '#243A51';
        pen.lineCap = pen.lineJoin = 'round';
        if (accepted) {
            // A tap received before both clips finish is already counted.
            pen.strokeStyle = '#FFFFFF';
            pen.lineWidth = 4;
            pen.beginPath();
            pen.moveTo(-10, 0);
            pen.lineTo(-3, 7);
            pen.lineTo(11, -8);
            pen.stroke();
            pen.restore();
            return;
        }
        pen.beginPath();
        pen.arc(-4, -8, 6.4, 0.9 * Math.PI, 2.1 * Math.PI);
        pen.stroke();
        pen.translate(0, 1.5 * Math.sin(phase * Math.PI * 2));
        pen.beginPath();
        pen.moveTo(-6, 3);
        pen.lineTo(-6, -8);
        pen.bezierCurveTo(-6, -11, -2, -11, -2, -8);
        pen.lineTo(-2, -2);
        pen.lineTo(7, 0);
        pen.quadraticCurveTo(11, 1, 10, 6);
        pen.lineTo(8, 13);
        pen.lineTo(-4, 13);
        pen.lineTo(-12, 4);
        pen.bezierCurveTo(-14, 1, -11, -1, -9, 1);
        pen.closePath();
        pen.fillStyle = '#FFFFFF';
        pen.fill();
        pen.stroke();
        pen.restore();
    }

    function renderPracticePod(ctx, card, now) {
        const pen = ctx.canvasContext;
        const side = card.width;
        const phase = practiceMotion?.matches ? 0.5 : (now % 2100) / 2100;
        const pulse = Math.sin(phase * Math.PI);
        pen.save();
        pen.translate(card.x, card.y);
        pen.scale(side / 200, side / 200);
        const hull = pen.createLinearGradient(0, -100, 0, 100);
        hull.addColorStop(0, '#DFF6FF');
        hull.addColorStop(0.16, '#7CACC9');
        hull.addColorStop(0.6, '#336184');
        hull.addColorStop(1, '#194163');
        drawRoundedRect(pen, -100, -100, 200, 200, 20);
        pen.fillStyle = hull;
        pen.fill();
        pen.lineWidth = 1.3;
        pen.strokeStyle = '#96F3FF';
        pen.stroke();
        drawRoundedRect(pen, -92, -92, 184, 184, 14);
        pen.fillStyle = '#142B47';
        pen.fill();
        pen.save();
        drawRoundedRect(pen, -89, -89, 178, 178, 12);
        pen.fillStyle = '#FFF';
        pen.fill();
        pen.clip();
        drawImageContain(pen, loadWordImage(ctx, card.word), -89, -89, 178, 178);
        pen.restore();

        // Four nested docking brackets close in on the pod. They never
        // cover the picture and have no effect on its collision rectangle.
        pen.lineCap = pen.lineJoin = 'round';
        for (let i = 0; i < 4; i++) {
            pen.rotate(Math.PI / 2);
            pen.strokeStyle = '#173955';
            pen.lineWidth = 5;
            pen.beginPath();
            pen.moveTo(-19, -96);
            pen.lineTo(19, -96);
            pen.stroke();
            pen.lineWidth = 2.5;
            pen.strokeStyle = '#55FFFF';
            pen.beginPath();
            pen.moveTo(-9 - pulse * 8, -96);
            pen.lineTo(9 + pulse * 8, -96);
            pen.stroke();
            pen.strokeStyle = '#FFD577';
            pen.beginPath();
            pen.moveTo(61, -96);
            pen.lineTo(74, -96);
            pen.stroke();
            const d = 101 + 8 * (1 - pulse);
            pen.lineWidth = 2;
            pen.strokeStyle = '#AAFCFF';
            pen.beginPath();
            pen.moveTo(d, d - 30);
            pen.lineTo(d, d - 13);
            pen.lineTo(d - 13, d);
            pen.lineTo(d - 30, d);
            pen.stroke();
        }
        pen.restore();
        drawPracticeTap(pen, card.x + side * 0.37, card.y + side * 0.37, Math.min(27, side * 0.122), now, ctx.run.prompt.introTapped);
    }

    function drawPracticeStar(pen, x, y, radius, lit) {
        pen.beginPath();
        for (let i = 0; i < 10; i++) {
            const angle = Math.PI * (i / 5 - 0.5);
            const r = i % 2 ? radius * 0.5 : radius;
            pen.lineTo(x + r * Math.cos(angle), y + r * Math.sin(angle));
        }
        pen.closePath();
        pen.fillStyle = lit ? '#FFD359' : '#244465';
        pen.fill();
        pen.lineWidth = Math.max(1, radius * 0.14);
        pen.strokeStyle = lit ? '#FFF6B0' : '#98B8CF';
        pen.stroke();
    }

    function renderPracticeProgress(ctx, run, now) {
        const prompt = run.prompt;
        if (prompt?.learningTurn?.kind !== 'check') return;
        const stars = clamp(toInt(prompt.practiceStars), 0, 3);
        let feedback = practiceFeedback.get(prompt);
        if (!feedback) {
            feedback = { stars, at: null };
            practiceFeedback.set(prompt, feedback);
        }
        if (stars > feedback.stars) {
            feedback.stars = stars;
            feedback.at = now;
        }
        const celebrating = stars === 3 && prompt.resolved;
        const age = feedback.at === null || practiceMotion?.matches ? 1 : clamp((now - feedback.at) / 520, 0, 1);
        const bounce = Math.sin(Math.PI * age);
        const pen = ctx.canvasContext;
        const small = clamp(Math.min(run.width, run.height) * 0.024, 6.5, 10);
        const r = celebrating ? Math.min(24, run.width * 0.061, run.height * 0.1) * (1 + 0.12 * bounce) : small;
        const y = celebrating ? run.height * 0.44 : (run.metrics.bubbleLayout ? run.height - r * 2 : r * 2);
        // In three lanes the center is a picture. Sit between lanes instead.
        const x = !celebrating && !run.metrics.bubbleLayout && run.practiceChoices === 3 ? run.width / 3 : run.width / 2;
        pen.save();
        pen.translate(x, y);
        pen.lineJoin = 'round';
        if (celebrating && age < 1) {
            pen.globalAlpha = 1 - age * age;
            for (let i = 0; i < 18; i++) {
                const angle = i * Math.PI / 9;
                const distance = r * (2 + 3.7 * (1 - (1 - age) ** 2));
                const x = Math.cos(angle) * distance * 1.27;
                const sy = Math.sin(angle) * distance * 0.82;
                pen.fillStyle = ['#FFF498', '#52F5E0', '#FFAF64'][i % 3];
                pen.beginPath();
                pen.ellipse(x, sy, r * 0.11, r * 0.22, angle + age * 5, 0, Math.PI * 2);
                pen.fill();
            }
            pen.globalAlpha = 1;
        }
        drawRoundedRect(pen, -4.25 * r, -1.47 * r, 8.5 * r, 2.94 * r, 1.47 * r);
        pen.fillStyle = '#0B2845E8';
        pen.fill();
        pen.strokeStyle = celebrating ? '#FFE793' : '#96DBF188';
        pen.lineWidth = celebrating ? 2 : 1;
        pen.stroke();
        for (let i = 0; i < 3; i++) {
            const scale = stars === i + 1 && !celebrating ? 1 + 0.38 * bounce : 1;
            drawPracticeStar(pen, (i - 1) * r * 2.53, 0, r * scale, i < stars);
        }
        pen.restore();
    }

    function renderBubbleCards(ctx, run, now) {
        const context = ctx.canvasContext;
        run.cards.forEach(function (card) {
            const solo = run.practiceChoices === 1 && !card.exploding && !card.resolvedFalling;
            const ambientMotion = (!solo && !card.exploding && !card.resolvedFalling && !practiceMotion?.matches)
                ? getCardAmbientMotion(card, now)
                : { bobY: 0, tilt: 0 };
            const exploding = !!card.exploding && now < card.removeAt;
            const explosionDuration = Math.max(180, toInt(card.explosionDuration) || 240);
            const progress = exploding ? clamp(1 - ((card.removeAt - now) / explosionDuration), 0, 1) : 0;
            const radius = getBubbleRadius(card);
            const renderX = card.x;
            const renderY = card.y;
            const image = loadWordImage(ctx, card.word);
            const isCorrectPop = card.explosionStyle === 'bubble-correct';

            context.save();
            context.translate(renderX, renderY);

            if (exploding && isCorrectPop && !practiceMotion?.matches) {
                const stretch = Math.sin(Math.min(1, progress * 2.1) * Math.PI);
                context.scale(1 + stretch * 0.14, 1 - stretch * 0.06);
                // Tear the film from the inside out while the rim splits.
                const hole = clamp((progress - 0.19) / 0.57, 0, 1);
                context.beginPath();
                context.rect(-radius * 2, -radius * 2, radius * 4, radius * 4);
                context.arc(0, 0, radius * 1.05 * hole, 0, Math.PI * 2);
                context.clip('evenodd');
                context.globalAlpha = 1 - hole * hole;
            } else if (exploding) {
                context.globalAlpha = 1 - progress;
            } else if (!card.resolvedFalling) {
                context.rotate(ambientMotion.tilt * 0.32);
            }

            const photoRadius = radius * 0.79;
            if (run.bubbleGlass?.radius !== radius || run.bubbleGlass.dpr !== run.dpr) {
                run.bubbleGlass = createBubbleGlass(radius, photoRadius, run.dpr);
            }
            const { sprite, glint, extent } = run.bubbleGlass;
            context.drawImage(sprite, -extent, -extent, extent * 2, extent * 2);

            context.save();
            context.beginPath();
            context.arc(0, 0, photoRadius, 0, Math.PI * 2);
            context.clip();
            if (!drawImageContain(context, image, -photoRadius, -photoRadius, photoRadius * 2, photoRadius * 2)) {
                const placeholder = context.createLinearGradient(-radius, -radius, radius, radius);
                placeholder.addColorStop(0, '#F5FCFF');
                placeholder.addColorStop(1, '#DDEFFD');
                context.fillStyle = placeholder;
                context.fillRect(-radius, -radius, radius * 2, radius * 2);
                context.fillStyle = 'rgba(15, 23, 42, 0.48)';
                context.font = '700 28px Georgia, serif';
                context.textAlign = 'center';
                context.textBaseline = 'middle';
                context.fillText('●', 0, 0);
            }
            context.restore();

            context.fillStyle = '#F5FFFF';
            context.fill(glint);
            if (solo) {
                const phase = practiceMotion?.matches ? 0.32 : (now % 1950) / 1950;
                context.strokeStyle = '#E5FFFF';
                context.lineWidth = 2;
                context.globalAlpha = 0.88 * (1 - phase);
                context.beginPath();
                context.arc(0, 0, radius * (1.015 + 0.105 * phase), 0, Math.PI * 2);
                context.stroke();
                context.globalAlpha = 1;
                drawPracticeTap(context, radius * 0.55, radius * 0.56, Math.min(radius * 0.21, 30), now, run.prompt.introTapped);
            }

            context.restore();
        });
    }

    function renderCards(ctx, run, now) {
        if (isBubblePopRun(ctx, run)) {
            renderBubbleCards(ctx, run, now);
            return;
        }
        const context = ctx.canvasContext;
        run.cards.forEach(function (card) {
            const isSpeakingStackCard = isSpeakingStackRun(ctx, run);
            if (run.practiceChoices === 1 && !card.exploding && !card.resolvedFalling) {
                renderPracticePod(ctx, card, now);
                return;
            }
            const ambientMotion = (!isSpeakingStackCard && !card.exploding && !card.resolvedFalling && !practiceMotion?.matches)
                ? getCardAmbientMotion(card, now)
                : { bobY: 0, tilt: 0 };
            const renderX = card.x;
            const renderY = card.y + ambientMotion.bobY;
            const left = renderX - (card.width / 2);
            const top = renderY - (card.height / 2);
            const exploding = !!card.exploding && now < card.removeAt;
            const explosionDuration = Math.max(180, toInt(card.explosionDuration) || (card.explosionStyle === 'dramatic' ? 320 : 220));
            const progress = exploding ? clamp(1 - ((card.removeAt - now) / explosionDuration), 0, 1) : 0;
            const dramatic = card.explosionStyle === 'dramatic';

            context.save();
            if (exploding) {
                context.globalAlpha = clamp(1 - progress, 0, 1);
            }
            if (dramatic) {
                const wobble = Math.sin(progress * 34) * (1 - progress) * 12;
                context.translate(renderX, renderY);
                context.rotate((Math.sin(progress * 28) * 0.08) + (progress * 0.28));
                context.scale(1 + (progress * 0.42), 1 + (progress * 0.36));
                context.translate(-renderX + wobble, -renderY);
            } else if (isSpeakingStackCard) {
                context.translate(renderX, renderY);
                context.rotate(Number(card.stackRotation) || 0);
                context.translate(-renderX, -renderY);
            } else if (!card.resolvedFalling) {
                context.translate(renderX, renderY);
                context.rotate(ambientMotion.tilt);
                context.translate(-renderX, -renderY);
            } else if (card.resolvedFalling) {
                context.translate(renderX, renderY);
                context.rotate((card.laneIndex % 2 === 0 ? -1 : 1) * 0.045);
                context.translate(-renderX, -renderY);
            }
            context.shadowColor = 'rgba(15, 23, 42, 0.22)';
            context.shadowBlur = 16;
            context.shadowOffsetY = 10;
            drawRoundedRect(context, left, top, card.width, card.height, getCardRadius(card));
            context.fillStyle = '#FFFFFF';
            context.fill();
            context.shadowBlur = 0;
            context.shadowOffsetY = 0;

            const image = loadWordImage(ctx, card.word);
            context.save();
            drawRoundedRect(context, left, top, card.width, card.height, getCardRadius(card));
            context.clip();
            if (!drawImageContain(context, image, left, top, card.width, card.height)) {
                const placeholder = context.createLinearGradient(left, top, left + card.width, top + card.height);
                placeholder.addColorStop(0, '#DFF7FF');
                placeholder.addColorStop(1, '#C7F0EB');
                context.fillStyle = placeholder;
                context.fillRect(left, top, card.width, card.height);
                context.fillStyle = 'rgba(15, 23, 42, 0.42)';
                context.font = '700 28px Georgia, serif';
                context.textAlign = 'center';
                context.textBaseline = 'middle';
                context.fillText('✦', renderX, renderY);
            }
            context.restore();

            context.strokeStyle = 'rgba(15, 23, 42, 0.08)';
            context.lineWidth = 1.5;
            drawRoundedRect(context, left, top, card.width, card.height, getCardRadius(card));
            context.stroke();

            if (dramatic) {
                const flash = context.createRadialGradient(renderX, renderY, card.width * 0.08, renderX, renderY, card.width * 0.7);
                flash.addColorStop(0, 'rgba(255,255,255,0.92)');
                flash.addColorStop(0.38, 'rgba(251, 191, 36, 0.78)');
                flash.addColorStop(1, 'rgba(248, 113, 113, 0)');
                context.globalCompositeOperation = 'screen';
                context.fillStyle = flash;
                context.fillRect(left, top, card.width, card.height);
                context.globalCompositeOperation = 'source-over';

                context.fillStyle = 'rgba(127, 29, 29, 0.18)';
                drawRoundedRect(context, left, top, card.width, card.height, getCardRadius(card));
                context.fill();

                context.strokeStyle = 'rgba(255, 241, 242, 0.82)';
                context.lineWidth = 2.4;
                context.beginPath();
                context.moveTo(left + (card.width * 0.18), top + (card.height * 0.16));
                context.lineTo(left + (card.width * 0.72), top + (card.height * 0.38));
                context.lineTo(left + (card.width * 0.46), top + (card.height * 0.8));
                context.stroke();
            }

            if (exploding) {
                context.strokeStyle = card.isTarget ? 'rgba(16, 185, 129, 0.9)' : 'rgba(248, 113, 113, 0.92)';
                context.lineWidth = dramatic ? 4 : 3;
                if (dramatic) {
                    context.beginPath();
                    context.arc(renderX, renderY, (Math.max(card.width, card.height) * 0.26) + (progress * Math.max(card.width, card.height) * 1.02), 0, Math.PI * 2);
                    context.stroke();

                    context.strokeStyle = 'rgba(255, 228, 230, 0.7)';
                    context.lineWidth = 2.2;
                    context.beginPath();
                    context.arc(renderX, renderY, (Math.max(card.width, card.height) * 0.12) + (progress * Math.max(card.width, card.height) * 0.68), 0, Math.PI * 2);
                    context.stroke();
                } else {
                    context.beginPath();
                    context.arc(renderX, renderY, (Math.max(card.width, card.height) * 0.2) + (progress * Math.max(card.width, card.height) * 0.55), 0, Math.PI * 2);
                    context.stroke();
                }
            }
            context.restore();
        });
    }

    // The film splits into bright edges and pearl-like drops. Each drop has
    // its own speed and drift, sampled once so a slow frame never changes its path.
    function popPictureBubble(run, card) {
        const radius = getBubbleRadius(card);
        const now = currentTimestamp();
        card.exploding = true;
        card.explosionStyle = 'bubble-correct';
        card.explosionDuration = 195;
        card.removeAt = now + card.explosionDuration;
        const still = !!practiceMotion?.matches;
        const count = still ? 0 : radius > 120 ? 36 : 28;
        const phase = Math.random() * Math.PI * 2;
        const spray = Array.from({length: count}, (_, i) => {
            const a = phase + (i + randomBetween(-0.32, 0.32)) * Math.PI * 2 / count;
            const type = i % 4;
            return {
                x: Math.cos(a), y: Math.sin(a), type,
                reach: randomBetween(0.63, 1.74),
                size: randomBetween(0.58, 1.24) * [0.16, 0.078, 0.115, 0.043][type],
                delay: randomBetween(0.02, 0.12),
                life: randomBetween(0.56, 0.88),
                bend: randomBetween(-0.4, 0.4)
            };
        });
        run.explosions.push({style: 'bubble-splash', radius, x: card.x, y: card.y, startedAt: now,
            duration: still ? 225 : 680, spray, phase});
    }

    function bubbleDropSprite() {
        const sprite = document.createElement('canvas');
        sprite.width = sprite.height = 64;
        const p = sprite.getContext('2d');
        const fill = p.createRadialGradient(26, 23, 2, 32, 32, 30);
        fill.addColorStop(0, '#CBFFFFA8');
        fill.addColorStop(0.53, '#79E6FF4D');
        fill.addColorStop(0.79, '#24C3F3AD');
        fill.addColorStop(1, '#DDFFF9');
        p.fillStyle = fill;
        p.beginPath();
        p.arc(32, 32, 30, 0, Math.PI * 2);
        p.fill();
        p.strokeStyle = '#F6FFFF';
        p.lineWidth = 2;
        p.stroke();
        p.fillStyle = '#FFF';
        p.beginPath();
        p.ellipse(19, 15, 10, 4.5, -0.65, 0, Math.PI * 2);
        p.fill();
        p.beginPath();
        p.arc(48, 47, 3.5, 0, Math.PI * 2);
        p.fill();
        return sprite;
    }

    function bubbleFlashSprite() {
        // Rasterise once. Drawing a changing five-stop radial gradient directly
        // on the game canvas can stall the first few frames on mobile GPUs.
        const sprite = document.createElement('canvas');
        sprite.width = sprite.height = 256;
        const p = sprite.getContext('2d', {willReadFrequently: true});
        const light = p.createRadialGradient(128, 128, 0, 128, 128, 128);
        light.addColorStop(0, '#FFFFE7D6');
        light.addColorStop(0.42, '#AEFFF957');
        light.addColorStop(0.64, '#7CEFFF28');
        light.addColorStop(0.81, '#84FCFF97');
        light.addColorStop(1, '#40D5FF00');
        p.fillStyle = light;
        p.fillRect(0, 0, 256, 256);
        return sprite;
    }

    function renderBubbleSplash(pen, run, fx, progress) {
        const r = fx.radius;
        const unit = clamp(r, 46, 108);
        const still = !fx.spray.length || practiceMotion?.matches;
        const t = clamp((progress - 0.065) * 1.07, 0, 1);
        pen.save();
        pen.translate(fx.x, fx.y);
        pen.lineCap = 'round';
        // A moving caustic traces the rim as the center opens up.
        if (t < 0.48 || still) {
            const u = still ? 0 : t / 0.48;
            const edge = r + unit * (easeOutCubic(u) * 0.91);
            pen.globalAlpha = still ? 1 - progress : (1 - u) ** 1.4;
            if (!still) {
                pen.drawImage(run.bubbleFlash, -edge * 1.19, -edge * 1.19, edge * 2.38, edge * 2.38);
            }
            const tint = ['#AEFFFF', '#FFF1A8', '#A6F8FF', '#FFC9F0'];
            for (let i = 0; i < 12; i++) {
                const a = fx.phase + i * Math.PI / 6;
                const ripple = Math.sin(5 * a + 1.2);
                const radius = edge + ripple * unit * u * 0.46;
                const arc = 0.53 * (1 - u) ** (1.6 + ripple);
                // The film contracts into tapering crescents as it breaks.
                const lip = unit * (0.04 + (0.14 + ripple * 0.08) * Math.sin(u * Math.PI));
                pen.fillStyle = tint[i % 4];
                pen.beginPath();
                pen.arc(0, 0, radius, a, a + arc);
                pen.quadraticCurveTo(Math.cos(a + arc * 0.67) * (radius - lip * 1.8),
                    Math.sin(a + arc * 0.67) * (radius - lip * 1.8),
                    Math.cos(a) * radius, Math.sin(a) * radius);
                pen.fill();
                pen.strokeStyle = '#FFFFFF';
                pen.lineWidth = Math.max(1.25, unit * 0.032);
                pen.beginPath();
                pen.arc(0, 0, radius, a, a + arc * 0.84);
                pen.stroke();
            }
            if (!still) {
                // Short reflections race from the opening out to the broken rim.
                pen.fillStyle = '#E1FFFF';
                for (const drop of fx.spray) {
                    if (drop.type % 2) continue;
                    const outer = (r + unit * u) * drop.reach * 0.76;
                    const inner = outer * easeOutCubic(u);
                    const width = drop.size * unit * 0.38;
                    pen.beginPath();
                    pen.moveTo(drop.x * outer, drop.y * outer);
                    pen.lineTo(drop.x * inner + drop.y * width, drop.y * inner - drop.x * width);
                    pen.lineTo(drop.x * inner - drop.y * width, drop.y * inner + drop.x * width);
                    pen.fill();
                }
            }
        }
        if (!still) {
            for (const drop of fx.spray) {
                const age = (t - drop.delay) / drop.life;
                if (age <= 0 || age >= 1) continue;
                const travel = 1 - (1 - age) ** 2.6;
                const radial = r * (drop.type === 2 ? 0.28 : 0.83) + unit * drop.reach * travel;
                const bend = unit * drop.bend * age * age;
                const x = drop.x * radial - drop.y * bend;
                const y = drop.y * radial + drop.x * bend - unit * age * age * 0.61;
                const size = unit * drop.size * (1 - age ** 3);
                pen.globalAlpha = Math.min(1, age * 14, (1 - age) * 3.2);
                if (drop.type === 2) {
                    // Gold four-point glints bloom among the translucent beads.
                    const s = size * (0.7 + 0.8 * Math.sin(age * Math.PI));
                    pen.beginPath();
                    pen.moveTo(x, y - s * 1.4);
                    pen.quadraticCurveTo(x + s * 0.11, y - s * 0.12, x + s, y);
                    pen.quadraticCurveTo(x + s * 0.11, y + s * 0.12, x, y + s * 1.4);
                    pen.quadraticCurveTo(x - s * 0.11, y + s * 0.12, x - s, y);
                    pen.quadraticCurveTo(x - s * 0.11, y - s * 0.12, x, y - s * 1.4);
                    pen.lineWidth = Math.max(1, size * 0.24);
                    pen.strokeStyle = '#FFCA54';
                    pen.stroke();
                    pen.fillStyle = '#FFFECE';
                    pen.fill();
                } else {
                    if (age < 0.38 && drop.type !== 3) {
                        const trail = Math.min(unit * 0.54, radial * 0.46) * (1 - age / 0.38);
                        pen.strokeStyle = '#B5FDFFCC';
                        pen.lineWidth = size * 0.68;
                        pen.beginPath();
                        pen.moveTo(x - trail * drop.x, y - trail * drop.y);
                        pen.lineTo(x, y);
                        pen.stroke();
                    }
                    pen.drawImage(run.bubbleDrop, x - size, y - size, 2 * size, 2 * size);
                }
            }
        }
        pen.restore();
    }

    function renderExplosions(ctx, run, now) {
        const context = ctx.canvasContext;
        run.explosions.forEach(function (explosion) {
            const progress = clamp((now - explosion.startedAt) / explosion.duration, 0, 1);
            if (explosion.style === 'bubble-splash') {
                renderBubbleSplash(context, run, explosion, progress);
                return;
            }
            const radius = explosion.radius * (0.28 + (progress * 0.9));
            context.save();
            context.translate(explosion.x, explosion.y);
            context.rotate(progress * (Number(explosion.spin) || 0) * Math.PI * 6);
            context.globalAlpha = 1 - progress;

            if (explosion.style === 'bubble-pop') {
                context.strokeStyle = String(explosion.primaryColor || 'rgba(154, 221, 255, 0.94)');
                context.lineWidth = 3.6 - (progress * 1.4);
                context.beginPath();
                context.arc(0, 0, radius * 0.92, 0, Math.PI * 2);
                context.stroke();

                context.strokeStyle = String(explosion.secondaryColor || 'rgba(255,255,255,0.88)');
                context.lineWidth = 1.8;
                context.beginPath();
                context.arc(0, 0, radius * 0.56, 0, Math.PI * 2);
                context.stroke();

                context.fillStyle = String(explosion.secondaryColor || 'rgba(255,255,255,0.82)');
                const dropletCount = Math.max(6, toInt(explosion.rayCount) || 8);
                for (let index = 0; index < dropletCount; index += 1) {
                    const angle = (Math.PI * 2 * index) / dropletCount;
                    const dotRadius = Math.max(1.6, radius * 0.08 * (1 - (progress * 0.3)));
                    const offset = radius * (0.46 + (progress * 0.62));
                    context.beginPath();
                    context.arc(Math.cos(angle) * offset, Math.sin(angle) * offset, dotRadius, 0, Math.PI * 2);
                    context.fill();
                }
            } else if (explosion.style === 'burst') {
                const rayCount = Math.max(6, toInt(explosion.rayCount) || 10);
                context.strokeStyle = String(explosion.primaryColor || 'rgba(248, 113, 113, 0.96)');
                context.lineWidth = 2.4 + ((1 - progress) * 3.8);
                for (let index = 0; index < rayCount; index += 1) {
                    const angle = (Math.PI * 2 * index) / rayCount;
                    const innerRadius = radius * 0.18;
                    const outerRadius = radius * (1.02 + ((index % 2) * 0.18));
                    context.beginPath();
                    context.moveTo(Math.cos(angle) * innerRadius, Math.sin(angle) * innerRadius);
                    context.lineTo(Math.cos(angle) * outerRadius, Math.sin(angle) * outerRadius);
                    context.stroke();
                }

                context.fillStyle = String(explosion.secondaryColor || 'rgba(251, 191, 36, 0.88)');
                context.beginPath();
                context.arc(0, 0, radius * 0.24, 0, Math.PI * 2);
                context.fill();

                context.strokeStyle = String(explosion.secondaryColor || 'rgba(255,255,255,0.85)');
                context.lineWidth = 2 + ((1 - progress) * 2.4);
                context.beginPath();
                context.arc(0, 0, radius * 0.62, 0, Math.PI * 2);
                context.stroke();
            }

            if (explosion.style !== 'bubble-pop') {
                context.strokeStyle = String(explosion.primaryColor || explosion.color || 'rgba(255,255,255,0.9)');
                context.lineWidth = 2 + ((1 - progress) * (explosion.style === 'burst' ? 3.4 : 4));
                context.beginPath();
                context.arc(0, 0, radius, 0, Math.PI * 2);
                context.stroke();
            }
            context.restore();
        });
    }

    function renderRun(ctx, now) {
        const run = ctx.run;
        if (!run || !ctx.canvasContext) {
            return;
        }
        if (isSpaceShooterRun(ctx, run) && (run.prompt?.flight || run.practiceChoices === 1)) {
            if (root.LLToolsSpaceFlight?.render?.(ctx, run, now, loadWordImage, drawImageContain)) {
                if (run.practiceChoices === 1) {
                    renderCards(ctx, run, now);
                    renderBullets(ctx, run);
                    renderExplosions(ctx, run, now);
                }
                renderPracticeProgress(ctx, run, now);
                return;
            }
            if (run.prompt) run.prompt.flight = null;
            for (const bullet of run.bullets) bullet.flightId = null;
        }
        renderBackground(ctx, run);
        if (isBubblePopRun(ctx, run)) {
            renderDecorativeBubbles(ctx, run, now);
        }
        renderCards(ctx, run, now);
        renderBullets(ctx, run);
        renderExplosions(ctx, run, now);
        renderShip(ctx, run);
        renderPracticeProgress(ctx, run, now);
    }

    function spawnExplosion(run, options, y, color, radius) {
        const config = (options && typeof options === 'object')
            ? options
            : {
                x: options,
                y: y,
                primaryColor: color,
                radius: radius
            };
        run.explosions.push({
            x: Number(config.x) || 0,
            y: Number(config.y) || 0,
            color: String(config.primaryColor || config.color || 'rgba(255,255,255,0.9)'),
            primaryColor: String(config.primaryColor || config.color || 'rgba(255,255,255,0.9)'),
            secondaryColor: String(config.secondaryColor || ''),
            radius: Math.max(8, Number(config.radius) || 24),
            startedAt: currentTimestamp(),
            duration: Math.max(160, toInt(config.duration) || 280),
            style: String(config.style || 'ring'),
            rayCount: Math.max(0, toInt(config.rayCount) || 0),
            spin: Number(config.spin) || 0
        });
    }

    function createCard(run, word, laneIndex, isTarget, offsetFactor, promptId) {
        const baseOffset = Math.max(0, Number(offsetFactor) || 0);
        const dimensions = getCardDimensions(run, null);
        return {
            word: word,
            promptId: toInt(promptId),
            laneIndex: laneIndex,
            x: laneCenterX(run, laneIndex),
            y: -dimensions.height,
            width: dimensions.width,
            height: dimensions.height,
            aspectRatio: dimensions.aspectRatio,
            entryOffsetFactor: baseOffset,
            entryDepthJitter: Math.random() * 0.08,
            entryRevealMs: 0,
            entryStartedAt: 0,
            entryStartX: laneCenterX(run, laneIndex),
            entryStartY: -dimensions.height,
            entryVisibleX: laneCenterX(run, laneIndex),
            entryVisibleY: dimensions.height / 2,
            bubbleBaseX: null,
            bubbleBaseY: null,
            bubbleFloatAmplitudeXPrimary: 0,
            bubbleFloatAmplitudeXSecondary: 0,
            bubbleFloatAmplitudeYPrimary: 0,
            bubbleFloatAmplitudeYSecondary: 0,
            bubbleFloatHzXPrimary: 0,
            bubbleFloatHzXSecondary: 0,
            bubbleFloatHzYPrimary: 0,
            bubbleFloatHzYSecondary: 0,
            bubbleFloatPhaseXPrimary: 0,
            bubbleFloatPhaseXSecondary: 0,
            bubbleFloatPhaseYPrimary: 0,
            bubbleFloatPhaseYSecondary: 0,
            bubbleFloatReferenceX: null,
            bubbleFloatReferenceY: null,
            bubbleImpulseVelocityX: 0,
            bubbleImpulseVelocityY: 0,
            releaseDriftX: 0,
            fallSpeedFactor: isTarget ? 1 : (0.9 + (Math.random() * 0.2)),
            speed: run.cardSpeed,
            motionBobAmplitudePrimary: 3.2 + (Math.random() * 2.4),
            motionBobAmplitudeSecondary: 1.4 + (Math.random() * 1.8),
            motionBobHzPrimary: 0.11 + (Math.random() * 0.08),
            motionBobHzSecondary: 0.17 + (Math.random() * 0.11),
            motionBobPhasePrimary: Math.random() * Math.PI * 2,
            motionBobPhaseSecondary: Math.random() * Math.PI * 2,
            motionTiltAmplitudePrimary: 0.01 + (Math.random() * 0.015),
            motionTiltAmplitudeSecondary: 0.004 + (Math.random() * 0.01),
            motionTiltHzPrimary: 0.08 + (Math.random() * 0.06),
            motionTiltHzSecondary: 0.13 + (Math.random() * 0.08),
            motionTiltPhasePrimary: Math.random() * Math.PI * 2,
            motionTiltPhaseSecondary: Math.random() * Math.PI * 2,
            isTarget: !!isTarget,
            resolvedFalling: false,
            exploding: false,
            explosionStyle: '',
            removeAt: 0
        };
    }

    function getSpeakingStackGroundTop(ctx, run) {
        const gameConfig = getGameConfig(ctx, run) || {};
        return Math.max(80, run.height - Math.max(12, toInt(gameConfig.groundPaddingPx) || 34));
    }

    function getSpeakingStackTopDangerY(ctx, run) {
        const gameConfig = getGameConfig(ctx, run) || {};
        return Math.max(0, toInt(gameConfig.topDangerPaddingPx) || 14);
    }

    function getSpeakingStackPlacedCards(run) {
        return (Array.isArray(run && run.cards) ? run.cards : [])
            .filter(function (card) {
                return !!card
                    && !card.removedFromStack
                    && !card.exploding
                    && isFinite(Number(card.stackTargetX))
                    && isFinite(Number(card.stackTargetY));
            });
    }

    function getSpeakingStackReferenceY(card) {
        if (isFinite(Number(card && card.stackTargetY))) {
            return Number(card.stackTargetY);
        }
        if (isFinite(Number(card && card.lastSettledY))) {
            return Number(card.lastSettledY);
        }
        return Number(card && card.y) || 0;
    }

    function getSpeakingStackCardSortValue(card) {
        return getSpeakingStackReferenceY(card);
    }

    function getSpeakingStackIndex(value) {
        const parsed = parseInt(value, 10);
        return parsed >= 0 ? parsed : -1;
    }

    function sortSpeakingStackCardsBottomFirst(left, right) {
        const rightY = getSpeakingStackCardSortValue(right);
        const leftY = getSpeakingStackCardSortValue(left);
        if (Math.abs(rightY - leftY) > 0.5) {
            return rightY - leftY;
        }
        return toInt(left && left.promptId) - toInt(right && right.promptId);
    }

    function getSpeakingStackSlotIndexForX(layout, x) {
        const centers = Array.isArray(layout && layout.slotCenters) ? layout.slotCenters : [];
        if (!centers.length) {
            return 0;
        }

        const targetX = Number(x);
        if (!isFinite(targetX)) {
            return Math.max(0, Math.min(centers.length - 1, Math.round(Number(layout && layout.centerIndex) || 0)));
        }

        let bestIndex = 0;
        let bestDistance = Math.abs(targetX - Number(centers[0] || 0));
        for (let index = 1; index < centers.length; index += 1) {
            const nextDistance = Math.abs(targetX - Number(centers[index] || 0));
            if (nextDistance < bestDistance) {
                bestDistance = nextDistance;
                bestIndex = index;
            }
        }
        return bestIndex;
    }

    function getSpeakingStackResolvedSlotIndex(run, card, layout) {
        const explicitIndex = getSpeakingStackIndex(card && card.stackSlotIndex);
        if (explicitIndex >= 0 && explicitIndex < Math.max(1, Number(layout && layout.slotCount) || 0)) {
            return explicitIndex;
        }

        const referenceX = isFinite(Number(card && card.stackTargetX))
            ? Number(card.stackTargetX)
            : (isFinite(Number(card && card.lastSettledX))
                ? Number(card.lastSettledX)
                : Number(card && card.x));

        return getSpeakingStackSlotIndexForX(layout, referenceX);
    }

    function createSpeakingStackSlotStates(layout) {
        const slotCenters = Array.isArray(layout && layout.slotCenters) ? layout.slotCenters : [];

        return slotCenters.map(function (centerX, index) {
            return {
                index: index,
                x: Number(centerX) || 0,
                cardCount: 0
            };
        });
    }

    function occupySpeakingStackSlot(ctx, run, slotState, card) {
        const row = slotState.cardCount;
        slotState.cardCount += 1;
        if (row >= run.metrics.stackSafeRows) {
            // The last card reaches the danger line while its picture is still visible.
            return getSpeakingStackTopDangerY(ctx, run) + (card.height / 2) - 1;
        }
        return getSpeakingStackGroundTop(ctx, run) - (row * run.metrics.stackRowHeight) - (card.height / 2);
    }

    function buildSpeakingStackSlotStates(ctx, run, cards, layout) {
        const slotLayout = layout || run.metrics.stackLayout;
        const slotStates = createSpeakingStackSlotStates(slotLayout);
        const orderedCards = (Array.isArray(cards) ? cards : []).slice().sort(sortSpeakingStackCardsBottomFirst);

        orderedCards.forEach(function (card) {
            if (!card) {
                return;
            }

            const slotIndex = getSpeakingStackResolvedSlotIndex(run, card, slotLayout);
            const slotState = slotStates[slotIndex] || slotStates[0];
            if (!slotState) {
                return;
            }

            card.stackSlotIndex = slotIndex;
            occupySpeakingStackSlot(ctx, run, slotState, card);
        });

        return slotStates;
    }

    // Fill the shallowest column, keeping it near the previous position when possible.
    function pickSpeakingStackSlot(slotStates, preferredX, centerX) {
        return slotStates.reduce(function (best, slot) {
            if (slot.cardCount !== best.cardCount) return slot.cardCount < best.cardCount ? slot : best;
            const distance = Math.abs(slot.x - preferredX) - Math.abs(best.x - preferredX);
            if (Math.abs(distance) > 0.01) return distance < 0 ? slot : best;
            return Math.abs(slot.x - centerX) < Math.abs(best.x - centerX) ? slot : best;
        });
    }

    function relayoutSpeakingStackCards(ctx, run, options) {
        if (!run) {
            return;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const layout = run.metrics.stackLayout;
        const slotStates = createSpeakingStackSlotStates(layout);
        const activeCards = getSpeakingStackActiveCards(run).slice().sort(sortSpeakingStackCardsBottomFirst);

        activeCards.forEach(function (card) {
            if (!card) {
                return;
            }

            const previousTargetX = Number(card.stackTargetX ?? card.x);
            const slotState = opts.repackColumns
                ? pickSpeakingStackSlot(slotStates, previousTargetX, run.width / 2)
                : slotStates[getSpeakingStackResolvedSlotIndex(run, card, layout)];
            const targetX = slotState.x;
            const previousTargetY = isFinite(Number(card.stackTargetY))
                ? Number(card.stackTargetY)
                : getSpeakingStackReferenceY(card);
            const nextTargetY = occupySpeakingStackSlot(ctx, run, slotState, card);

            card.stackSlotIndex = slotState.index;
            card.stackTargetX = targetX;
            card.stackTargetY = nextTargetY;
            if (!isFinite(Number(card.stackRotation))) {
                card.stackRotation = 0;
            }

            if (opts.preserveFallProgress) {
                const startY = Number(card.entryStartY);
                const progress = card.y >= previousTargetY - 0.5 ? 1
                    : clamp((card.y - startY) / Math.max(1, previousTargetY - startY), 0, 1);
                card.y = lerp(startY, nextTargetY, progress);
                card.x = lerp(card.entryStartX, targetX, easeOutCubic(progress));
            } else if (
                Math.abs(targetX - previousTargetX) > 0.5
                || Math.abs(nextTargetY - previousTargetY) > 0.5
            ) {
                card.entryStartX = Number(card.x) || previousTargetX;
                card.entryStartY = Number(card.y) || previousTargetY;
            }
        });
        if (run.blastTargeting) renderSpeakingStackBlastTargets(ctx, run);
    }

    function chooseSpeakingStackPlacement(ctx, run, card) {
        const layout = run.metrics.stackLayout;
        const slotStates = buildSpeakingStackSlotStates(ctx, run, getSpeakingStackPlacedCards(run), layout);
        const centerX = run.width / 2;
        const best = pickSpeakingStackSlot(slotStates, run.lastPlacementX ?? centerX, centerX);
        return {
            slotIndex: getSpeakingStackIndex(best.index),
            x: Number(best.x) || 0,
            y: occupySpeakingStackSlot(ctx, run, $.extend({}, best), card),
            rotation: randomBetween(-0.018, 0.018)
        };
    }

    function getSpeakingStackProgressRatio(run) {
        if (!run) {
            return 0;
        }

        return clamp(
            toInt(run.clearedCount) / Math.max(1, toInt(run.totalWordCount) || 1),
            0,
            1
        );
    }

    function getSpeakingStackPaceStep(run) {
        return Math.floor(toInt(run && run.quickRightCount) / SPEAKING_STACK_RIGHTS_PER_PACE_STEP);
    }

    function getSpeakingStackThinkPaddingMs(ctx, run) {
        const gameConfig = getGameConfig(ctx, run) || {};
        const padding = lerp(
            Math.max(900, toInt(gameConfig.thinkPaddingStartMs) || 1900),
            Math.max(700, toInt(gameConfig.thinkPaddingEndMs) || 1200),
            getSpeakingStackProgressRatio(run)
        );
        return Math.max(700, Math.round(padding - 250 * getSpeakingStackPaceStep(run)));
    }

    function getSpeakingStackBaseFallSpeed(ctx, run) {
        return Math.max(80, toInt((getGameConfig(ctx, run) || {}).fallSpeed) || 176);
    }

    function getSpeakingStackPreFirstAttemptFallSpeed(ctx, run) {
        const baseSpeed = getSpeakingStackBaseFallSpeed(ctx, run);
        const configuredSpeed = Math.max(
            28,
            toInt((getGameConfig(ctx, run) || {}).preFirstAttemptFallSpeed) || 64
        );

        return Math.min(baseSpeed, configuredSpeed);
    }

    function getSpeakingStackCurrentFallSpeed(ctx, run) {
        const speed = run.hasStartedFirstTranscriptionAttempt
            ? getSpeakingStackBaseFallSpeed(ctx, run) * (1 + 0.1 * getSpeakingStackPaceStep(run))
            : getSpeakingStackPreFirstAttemptFallSpeed(ctx, run);
        return speed * (run.metrics.stackPlayHeight / SPEAKING_STACK_REFERENCE_HEIGHT);
    }

    function syncSpeakingStackCardSpeeds(ctx, run) {
        if (!run || !Array.isArray(run.cards)) {
            return;
        }

        const fallSpeed = getSpeakingStackCurrentFallSpeed(ctx, run);
        run.cards.forEach(function (card) {
            if (!card || card.exploding) {
                return;
            }

            const speedFactor = isFinite(Number(card.stackFallSpeedFactor))
                ? Number(card.stackFallSpeedFactor)
                : 1;
            card.speed = fallSpeed * speedFactor;
        });
    }

    function getSpeakingStackSpawnGapMs(ctx, run, options) {
        const gameConfig = getGameConfig(ctx, run) || {};
        const opts = (options && typeof options === 'object') ? options : {};
        const baseGapMs = Math.round(Math.max(4000, toInt(gameConfig.spawnGapMs) || 4500)
            * (1 - 0.12 * getSpeakingStackPaceStep(run)));
        const cycleGapMs = Math.max(
            baseGapMs,
            Math.max(0, Number(run && run.lastRecordingDurationMs) || 0)
                + Math.max(0, Number(run && run.lastTranscribeDurationMs) || 0)
                + Math.max(0, Number(run && run.lastCorrectAudioDurationMs) || 0)
                + getSpeakingStackThinkPaddingMs(ctx, run)
        );
        if (opts.initial) {
            return Math.max(cycleGapMs, Math.max(0, toInt(gameConfig.initialSpawnDelayMs) || 5200));
        }
        return cycleGapMs;
    }

    function hasSpeakingStackAttemptInProgress(ctx) {
        const state = speakingState(ctx);
        return !!(ctx.run?.pendingReferenceAudio?.size || (state && (
            state.transcribing
            || ((state.mediaRecorder || state.windowCapture) && state.speechDetected)
        )));
    }

    function isSpeakingStackSpawnBlocked(ctx, run, now) {
        return Number(run && run.spawnHoldUntil) > Number(now || 0) || hasSpeakingStackAttemptInProgress(ctx);
    }

    function updateSpeakingStackPace(ctx, run, quickRight) {
        const previousStep = getSpeakingStackPaceStep(run);
        run.quickRightCount = clamp(
            run.quickRightCount + (quickRight ? 1 : -SPEAKING_STACK_RIGHTS_PER_PACE_STEP),
            0,
            SPEAKING_STACK_RIGHTS_PER_PACE_STEP * SPEAKING_STACK_MAX_PACE_STEP
        );
        const step = getSpeakingStackPaceStep(run);
        if (step === previousStep) {
            return;
        }
        syncSpeakingStackCardSpeeds(ctx, run);
        if (!run.allWordsQueued && run.lastSpawnedAt && run.nextSpawnAt) {
            const updatedAt = run.lastSpawnedAt + getSpeakingStackSpawnGapMs(ctx, run);
            run.nextSpawnAt = step > previousStep ? Math.min(run.nextSpawnAt, updatedAt) : Math.max(run.nextSpawnAt, updatedAt);
        }
    }

    function scheduleNextSpeakingStackSpawn(ctx, run, now, options) {
        if (!run || run.allWordsQueued) {
            return;
        }

        run.nextSpawnAt = Number(now || currentTimestamp()) + getSpeakingStackSpawnGapMs(ctx, run, options);
    }

    function spawnSpeakingStackCard(ctx, run, now) {
        if (!run || run.allWordsQueued || !Array.isArray(run.wordQueue) || !run.wordQueue.length) {
            if (run && (!Array.isArray(run.wordQueue) || !run.wordQueue.length)) {
                run.allWordsQueued = true;
                if (!run.finalSpawnedAt) {
                    run.finalSpawnedAt = Number(now) || currentTimestamp();
                }
            }
            return null;
        }

        // Let the overflow card land or be cleared before exposing another word.
        if (getSpeakingStackActiveCards(run).length > run.metrics.stackColumnCount * run.metrics.stackSafeRows) {
            return null;
        }

        const nextWord = run.wordQueue.shift();
        if (!nextWord) {
            run.allWordsQueued = true;
            run.finalSpawnedAt = Number(now) || currentTimestamp();
            return null;
        }

        const card = createCard(run, nextWord, 0, true, 0, 0);
        const placement = chooseSpeakingStackPlacement(ctx, run, card);
        const layout = run.metrics.stackLayout;
        const bounds = layout.bounds;
        const maxEntryDrift = Math.min(
            Math.max(10, (Number(layout && layout.slotSpacing) || Number(card && card.width) || 96) * 0.18),
            Math.max(14, (Number(card && card.width) || 96) * 0.26)
        );
        const startX = clamp(
            placement.x + randomBetween(-maxEntryDrift, maxEntryDrift),
            bounds.minX,
            bounds.maxX
        );
        const startY = -(card.height / 2) - run.metrics.stackPlayHeight * 0.03;
        card.promptId = toInt(run.spawnedWordCount) + 1;
        card.stackSlotIndex = getSpeakingStackIndex(placement.slotIndex);
        card.stackTargetX = placement.x;
        card.stackTargetY = placement.y;
        card.stackRotation = placement.rotation;
        card.removedFromStack = false;
        card.stackFallSpeedFactor = randomBetween(0.94, 1.07);
        card.speed = getSpeakingStackCurrentFallSpeed(ctx, run) * card.stackFallSpeedFactor;
        card.entryStartX = startX;
        card.entryStartY = startY;
        card.x = startX;
        card.y = startY;
        card.lastSettledX = placement.x;
        card.lastSettledY = placement.y;

        run.cards.push(card);
        run.spawnedWordCount += 1;
        run.lastSpawnedAt = Number(now) || currentTimestamp();
        run.lastPlacementX = placement.x;

        ensureAudioLoaded(ctx, String(nextWord && nextWord.speaking_best_correct_audio_url || '')).catch(function () {});

        queueExposureOnce(ctx, {
            target: nextWord,
            recordingType: 'isolation',
            gameSlug: SPEAKING_STACK_GAME_SLUG
        }, {
            event_source: 'speaking_stack',
            speaking_target_field: String(run.targetField || '')
        });

        if (!run.wordQueue.length) {
            run.allWordsQueued = true;
            run.finalSpawnedAt = run.lastSpawnedAt;
        }

        return card;
    }

    function getCardEntryRevealMs(ctx, card) {
        const gameConfig = getGameConfig(ctx, ctx && ctx.run);
        const maxRevealMs = Math.max(220, toInt(gameConfig && gameConfig.cardEntryRevealMs) || 560);
        const baseOffset = Math.max(0, Number(card && card.entryOffsetFactor) || 0);
        return Math.min(maxRevealMs, 380 + Math.round(baseOffset * 150));
    }

    function getCardEntryVisibleY(ctx, run, card) {
        if (isBubblePopRun(ctx, run)) {
            return card.entryVisibleY;
        }

        const cardHeight = Math.max(1, Number(card && card.height) || 1);
        const offsetFactor = Math.max(0, Number(card && card.entryOffsetFactor) || 0);
        const jitter = Number(card && card.entryDepthJitter || 0);
        const depthRatio = clamp(0.06 + (offsetFactor * 0.28) + jitter, 0.05, 0.38);

        const maxDepth = run.metrics.shotOriginY * 0.24;
        return (cardHeight / 2) + (maxDepth * depthRatio);
    }

    function getSpaceShooterSafeLineY(run, card, ratio) {
        return (card.height / 2) + run.metrics.shotOriginY * ratio;
    }

    function getCardSafeLineCrossDelayMs(ctx, run, card) {
        if (!run || !card) {
            return 0;
        }

        const speed = Number(card.speed) || 0;
        if (!isFinite(speed) || speed <= 0) {
            return 0;
        }

        const gameConfig = getGameConfig(ctx, run);
        const safeLineRatio = clamp(Number(gameConfig && gameConfig.audioSafeLineRatio) || 0.6, 0.35, 0.7);
        const entryRevealMs = Math.max(0, toInt(card.entryRevealMs));
        if (isBubblePopRun(ctx, run)) {
            const distanceToReplay = getBubbleTravelDistance(run, card) * (1 - safeLineRatio);
            return entryRevealMs + Math.round(distanceToReplay / speed * 1000);
        }

        const safeLineY = getSpaceShooterSafeLineY(run, card, safeLineRatio);
        const visibleY = Number(card.entryVisibleY);
        if (!isFinite(visibleY)) {
            return entryRevealMs;
        }

        if (safeLineY <= visibleY) {
            return entryRevealMs;
        }

        return entryRevealMs + Math.round(((safeLineY - visibleY) / speed) * 1000);
    }

    function getPromptAutoReplayTiming(ctx, run, promptDurationMs, targetCard) {
        const gameConfig = getGameConfig(ctx, run);
        const replayGapMs = Math.max(220, toInt(gameConfig && gameConfig.promptAutoReplayGapMs) || 420);
        const baseDelayMs = Math.max(0, toInt(promptDurationMs)) + replayGapMs;
        const shortPromptLimitMs = Math.max(SHORT_PROMPT_AUTO_REPLAY_MIN_MS, replayGapMs * 3);
        const safeLineCrossDelayMs = getCardSafeLineCrossDelayMs(ctx, run, targetCard);
        const safeLineReplayDelayMs = safeLineCrossDelayMs > 0
            ? safeLineCrossDelayMs + POST_SAFE_LINE_REPLAY_BUFFER_MS
            : 0;
        const gatedBySafeLine = promptDurationMs > 0
            && promptDurationMs <= shortPromptLimitMs
            && safeLineReplayDelayMs > baseDelayMs;

        return {
            baseDelayMs: baseDelayMs,
            delayMs: gatedBySafeLine ? safeLineReplayDelayMs : baseDelayMs,
            safeLineCrossDelayMs: safeLineCrossDelayMs,
            gatedBySafeLine: gatedBySafeLine
        };
    }

    function buildCompatiblePromptWordSet(targetWord, pool, requiredCount, recordingType) {
        const selected = [targetWord];

        for (let index = 0; index < pool.length; index += 1) {
            const candidate = pool[index];
            const compatible = selected.every(function (existingWord) {
                return wordsCanShareRound(existingWord, candidate, recordingType);
            });
            if (!compatible) {
                continue;
            }
            selected.push(candidate);
            if (selected.length >= requiredCount) {
                break;
            }
        }

        if (selected.length < requiredCount) {
            return null;
        }

        return selected;
    }

    function selectBubblePromptWords(targetWord, distractors, recordingType, preferMatchingParts = true) {
        const targetCategoryId = targetWord.category_id;
        if (!targetCategoryId) return null;

        const targetParts = preferMatchingParts ? targetWord.part_of_speech : [];
        const rank = function (word) {
            if (!targetParts.length) return 0;
            if (word.part_of_speech.some(part => targetParts.includes(part))) return 2;
            return word.part_of_speech.length ? 0 : 1;
        };
        const eligible = distractors.filter(word => word.category_id && word.id !== targetWord.id);
        if (targetParts.length) eligible.sort((left, right) => rank(right) - rank(left));
        const sameCategory = [];
        const byCategory = new Map();
        for (const word of eligible) {
            if (word.category_id === targetCategoryId) {
                sameCategory.push(word);
                continue;
            }
            if (!byCategory.has(word.category_id)) byCategory.set(word.category_id, []);
            byCategory.get(word.category_id).push(word);
        }

        // Prefer one category mate and a pair from one different category.
        // Every pair of options must pass the shared picture and recording restrictions.
        const highestRank = targetParts.length ? 6 : 0;
        let best = null;
        let bestRank = -1;
        for (const near of sameCategory) {
            if (!wordsCanShareRound(targetWord, near, recordingType)) continue;
            for (const group of byCategory.values()) {
                if (group.length < 2) continue;
                const compatible = group.filter(word => wordsCanShareRound(targetWord, word, recordingType)
                    && wordsCanShareRound(near, word, recordingType));
                for (let i = 0; i < compatible.length - 1; i += 1) {
                    const first = compatible[i];
                    for (let j = i + 1; j < compatible.length; j += 1) {
                        const second = compatible[j];
                        const combinedRank = rank(near) + rank(first) + rank(second);
                        if (combinedRank <= bestRank) break;
                        if (!wordsCanShareRound(first, second, recordingType)) continue;
                        best = [targetWord, near, first, second];
                        if (combinedRank === highestRank) return best;
                        bestRank = combinedRank;
                        break;
                    }
                }
            }
        }

        return best;
    }

    function selectCompatiblePromptWords(targetWord, words, requiredCount, strategy, recordingType) {
        const distractorStrategy = String(strategy || 'mixed');
        const allDistractors = shuffle((Array.isArray(words) ? words : []).filter(function (word) {
            return toInt(word && word.id) !== toInt(targetWord && targetWord.id);
        }));
        if (distractorStrategy === 'category-pair') {
            return selectBubblePromptWords(targetWord, allDistractors, recordingType);
        }

        let pool = allDistractors;
        if (distractorStrategy === 'same-category') {
            const sameCategory = [];
            const otherCategories = [];

            allDistractors.forEach(function (candidate) {
                if (wordsShareCategory(targetWord, candidate)) {
                    sameCategory.push(candidate);
                    return;
                }
                otherCategories.push(candidate);
            });
            pool = sameCategory.concat(otherCategories);
        }

        return buildCompatiblePromptWordSet(targetWord, pool, requiredCount, recordingType);
    }

    function hasCompatibleSameCategoryDistractor(targetWord, words, recordingType) {
        return (Array.isArray(words) ? words : []).some(function (candidate) {
            return toInt(candidate && candidate.id) !== toInt(targetWord && targetWord.id)
                && wordsShareCategory(targetWord, candidate)
                && wordsCanShareRound(targetWord, candidate, recordingType);
        });
    }

    function selectDistractorStrategy(run, targetWord, words, recordingType) {
        if (run.slug === BUBBLE_POP_GAME_SLUG) return run.requireCategoryPair ? 'category-pair' : 'same-category';
        return run.useSameCategoryDistractorsNext && hasCompatibleSameCategoryDistractor(targetWord, words, recordingType)
            ? 'same-category'
            : 'mixed';
    }

    function buildPromptCards(ctx, run, targetWord, words, promptId, distractorStrategy, recordingType) {
        const selected = selectCompatiblePromptWords(targetWord, words, run.cardCount, distractorStrategy, recordingType);
        if (!selected) {
            return null;
        }

        const shuffledWords = shuffle(selected);
        const cards = shuffledWords.map(function (word, index) {
            const card = createCard(
                run,
                word,
                index,
                toInt(word.id) === toInt(targetWord.id),
                0,
                promptId
            );
            applyCardDimensions(ctx, run, card);
            return card;
        });

        return cards;
    }

    function assignPromptCardDepths(cards) {
        const promptDepths = [0.1, 0.38, 0.72, 1.02];
        const depthJitterByIndex = [0.006, 0.02, 0.038, 0.056];
        const ordered = (Array.isArray(cards) ? cards.slice() : []).sort(function (left, right) {
            const leftHeight = Number(left && left.height) || 0;
            const rightHeight = Number(right && right.height) || 0;
            if (leftHeight !== rightHeight) {
                return leftHeight - rightHeight;
            }

            return toInt(left && left.word && left.word.id) - toInt(right && right.word && right.word.id);
        });

        ordered.forEach(function (card, index) {
            if (!card) {
                return;
            }

            const normalizedIndex = Math.min(index, promptDepths.length - 1);
            card.entryOffsetFactor = promptDepths[normalizedIndex];
            card.entryDepthJitter = depthJitterByIndex[normalizedIndex];
        });
    }

    function getPromptOptionPool(targetWord, words, promptAudio) {
        const conflicts = getOptionConflicts();
        if (typeof conflicts.findPromptAudioEntry !== 'function') return words;
        const entry = conflicts.findPromptAudioEntry(targetWord, promptAudio.url, promptAudio.recordingType);
        if (!entry || (!entry.option_blocked_ids.length && !entry.option_blocked_image_keys.length)) return words;
        return words.filter(function (word) {
            return !conflicts.promptAudioBlocksOption(entry, word, true);
        });
    }

    function findPlayableTargets(words, cardCount, requireCategoryPair = false) {
        return words.filter(function (word) {
            return getGamePromptRecordingTypes(word).some(function (recordingType) {
                const promptAudio = selectPromptAudio(word, [recordingType]);
                const optionPool = getPromptOptionPool(word, words, promptAudio);
                return requireCategoryPair
                    ? !!selectBubblePromptWords(word, optionPool, recordingType, false)
                    : !!selectCompatiblePromptWords(word, optionPool, cardCount, 'mixed', recordingType);
            });
        });
    }

    function getPictureTargetPlan(slug, words, cardCount, fullBubbleCycle = false) {
        const paired = slug === BUBBLE_POP_GAME_SLUG ? findPlayableTargets(words, cardCount, true) : [];
        if (paired.length && !fullBubbleCycle) return { playableTargets: paired, requireCategoryPair: true };
        const playable = findPlayableTargets(words, cardCount);
        if (!paired.length) return { playableTargets: playable, requireCategoryPair: false };
        const pairedIds = new Set(paired.map(word => word.id));
        return { playableTargets: paired.concat(playable.filter(word => !pairedIds.has(word.id))), requireCategoryPair: true };
    }

    // Bingöl supplies the reviewed clips as a set. Keep them together through
    // catalog preparation and repeat launches instead of selecting a new take.
    function reviewedPictureWord(raw, monsters, ctx) {
        const word = normalizeWord(raw, ctx);
        if (word.id <= 0 || !word.image || !word.audio || !raw?.intro || raw.intro === word.audio) return null;
        word.intro = String(raw.intro);
        word.question = String(raw.question || '');
        if (monsters) {
            if (raw.gender !== 'masculine' && raw.gender !== 'feminine') return null;
            word.gender = raw.gender;
        } else {
            if (!word.question || word.question === word.audio || word.question === word.intro
                || !word.audio_files.some(clip => clip.recording_type === 'isolation' && clip.url === word.audio)
                || !word.audio_files.some(clip => clip.recording_type === 'question' && clip.url === word.question)) return null;
            word.option_image_attachment_id = toInt(raw.image_attachment_id);
        }
        return word;
    }

    function buildPreparedEntry(ctx, slug, rawEntry) {
        const entry = $.extend({}, rawEntry || {});
        const normalizedSlug = normalizeGameSlug(entry.slug || slug);
        const gameConfig = getGameConfig(ctx, slug);
        const payloadDeferred = isLaunchPayloadDeferred(entry);
        if (normalizedSlug === UNSCRAMBLE_GAME_SLUG) {
            const minimumCount = Math.max(1, toInt(entry.minimum_word_count) || ctx.minimumWordCount);
            const minTileCount = Math.max(2, toInt(entry.minimum_tile_count) || toInt(gameConfig && gameConfig.minTileCount) || 3);
            const maxTileCount = Math.max(minTileCount, toInt(entry.maximum_tile_count) || toInt(gameConfig && gameConfig.maxTileCount) || 18);
            const maxUnitCount = Math.max(
                minTileCount,
                toInt(entry.maximum_unit_count) || toInt(gameConfig && gameConfig.maxUnitCount) || maxTileCount
            );
            const maxLoadedWords = Math.max(
                minimumCount,
                toInt(entry.launch_word_cap)
                    || toInt(gameConfig && gameConfig.maxLoadedWords)
                    || minimumCount
            );
            if (payloadDeferred) {
                const availableCount = toInt(entry.available_word_count);
                const launchCount = toInt(entry.launch_word_count) || Math.min(availableCount, maxLoadedWords);

                return $.extend({}, entry, {
                    slug: normalizedSlug,
                    payload_deferred: true,
                    words: [],
                    playableTargets: [],
                    available_word_count: availableCount,
                    launch_word_cap: maxLoadedWords,
                    launch_word_count: launchCount,
                    launchable: !!entry.launchable,
                    minimum_word_count: minimumCount,
                    minimum_tile_count: minTileCount,
                    maximum_tile_count: maxTileCount,
                    maximum_unit_count: maxUnitCount,
                    category_ids: uniqueIntList(entry.category_ids || [])
                });
            }
            const eligibleWords = (Array.isArray(entry.words) ? entry.words : [])
                .map(word => prepareUnscrambleWord(word, gameConfig?.casingLocale, ctx))
                .filter(function (word) {
                    const unitCount = Math.max(
                        0,
                        toInt(word.unscramble_unit_count)
                            || (Array.isArray(word.unscramble_units) ? word.unscramble_units.length : 0)
                    );
                    const movableCount = Math.max(
                        0,
                        toInt(word.unscramble_movable_unit_count)
                            || (Array.isArray(word.unscramble_units)
                                ? word.unscramble_units.filter(function (unit) { return !!unit.movable; }).length
                                : 0)
                    );
                    return word.id > 0
                        && String(word.unscramble_answer_text || '').trim() !== ''
                        && (String(word.unscramble_prompt_text || '').trim() !== '' || String(word.unscramble_prompt_image || '').trim() !== '')
                        && Array.isArray(word.unscramble_units)
                        && word.unscramble_units.length > 0
                        && unitCount <= maxUnitCount
                        && movableCount >= minTileCount
                        && movableCount <= maxTileCount;
                });
            const words = selectGameWords(normalizedSlug, eligibleWords, maxLoadedWords);

            return $.extend({}, entry, {
                slug: normalizedSlug,
                words: words,
                playableTargets: words.slice(),
                available_word_count: toInt(entry.available_word_count) || eligibleWords.length,
                launch_word_cap: maxLoadedWords,
                launch_word_count: words.length,
                launchable: !!entry.launchable && words.length >= minimumCount,
                minimum_word_count: minimumCount,
                minimum_tile_count: minTileCount,
                maximum_tile_count: maxTileCount,
                maximum_unit_count: maxUnitCount,
                category_ids: uniqueIntList(entry.category_ids || [])
            });
        }
        if (normalizedSlug === LINEUP_GAME_SLUG) {
            const minimumSequenceCount = Math.max(1, toInt(entry.minimum_sequence_count) || 1);
            const minimumSequenceLength = Math.max(
                2,
                toInt(entry.minimum_sequence_length)
                    || toInt(gameConfig && gameConfig.minimumSequenceLength)
                    || 3
            );
            const eligibleSequences = (Array.isArray(entry.sequences) ? entry.sequences : [])
                .map(raw => normalizeLineupSequence(raw, ctx))
                .filter(function (sequence) {
                    return Array.isArray(sequence.words) && sequence.words.length >= minimumSequenceLength;
                });
            const maxLoadedSequences = Math.max(
                minimumSequenceCount,
                toInt(entry.launch_sequence_cap)
                    || toInt(entry.launch_word_cap)
                    || toInt(gameConfig && gameConfig.maxLoadedSequences)
                    || eligibleSequences.length
                    || minimumSequenceCount
            );
            if (payloadDeferred) {
                const availableSequenceCount = toInt(entry.available_sequence_count || entry.available_word_count);
                const launchSequenceCount = toInt(entry.launch_sequence_count || entry.launch_word_count)
                    || Math.min(availableSequenceCount, maxLoadedSequences);

                return $.extend({}, entry, {
                    slug: normalizedSlug,
                    payload_deferred: true,
                    words: [],
                    playableTargets: [],
                    sequences: [],
                    available_sequence_count: availableSequenceCount,
                    available_word_count: toInt(entry.available_word_count) || availableSequenceCount,
                    launch_word_cap: maxLoadedSequences,
                    launch_sequence_cap: maxLoadedSequences,
                    launch_word_count: launchSequenceCount,
                    launchable: !!entry.launchable,
                    minimum_word_count: 1,
                    minimum_sequence_count: minimumSequenceCount,
                    minimum_sequence_length: minimumSequenceLength,
                    category_ids: uniqueIntList(entry.category_ids || [])
                });
            }
            // Rank whole sequences. Their authored answer order is immutable.
            const sequences = eligibleSequences.sort(byGamePriority).slice(0, maxLoadedSequences);

            return $.extend({}, entry, {
                slug: normalizedSlug,
                words: [],
                playableTargets: [],
                sequences: sequences,
                available_sequence_count: toInt(entry.available_sequence_count) || eligibleSequences.length,
                available_word_count: toInt(entry.available_word_count) || eligibleSequences.length,
                launch_word_cap: maxLoadedSequences,
                launch_sequence_cap: maxLoadedSequences,
                launch_word_count: sequences.length,
                launchable: !!entry.launchable && sequences.length >= minimumSequenceCount,
                minimum_word_count: 1,
                minimum_sequence_count: minimumSequenceCount,
                minimum_sequence_length: minimumSequenceLength,
                category_ids: uniqueIntList(entry.category_ids || [])
            });
        }
        const minimumCount = Math.max(1, toInt(entry.minimum_word_count) || ctx.minimumWordCount);
        const maxLoadedWords = Math.max(
            minimumCount,
            toInt(entry.launch_word_cap)
                || toInt(gameConfig && gameConfig.maxLoadedWords)
                || minimumCount
        );
        if (payloadDeferred) {
            const availableCount = toInt(entry.available_word_count);
            const launchCount = toInt(entry.launch_word_count) || Math.min(availableCount, maxLoadedWords);

            return $.extend({}, entry, {
                slug: normalizedSlug,
                payload_deferred: true,
                words: [],
                playableTargets: [],
                available_word_count: availableCount,
                launch_word_cap: maxLoadedWords,
                launch_word_count: launchCount,
                launchable: !!entry.launchable,
                minimum_word_count: minimumCount,
                category_ids: uniqueIntList(entry.category_ids || [])
            });
        }
        const rows = Array.isArray(entry.words) ? entry.words : [];
        const monsters = normalizedSlug === MONSTERS_GAME_SLUG;
        const reviewedDragon = normalizedSlug === DRAGON_GAME_SLUG && rows.some(row => row?.intro && row?.question);
        const eligibleWords = monsters || reviewedDragon
            ? rows.map(raw => reviewedPictureWord(raw, monsters, ctx)).filter(Boolean)
            : rows.map(raw => normalizeWord(raw, ctx)).filter(function (word) {
                if (normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG) {
                    return word.id > 0
                        && String(word.speaking_target_text || '').trim() !== ''
                        && String(word.speaking_best_correct_audio_url || '').trim() !== '';
                }
                if (normalizedSlug === SPEAKING_STACK_GAME_SLUG) {
                    return word.id > 0
                        && String(word.image || '').trim() !== ''
                        && String(word.speaking_target_text || '').trim() !== ''
                        && String(word.speaking_best_correct_audio_url || '').trim() !== '';
                }

                const audio = selectPromptAudio(word);
                return word.id > 0 && word.image !== '' && audio.url !== '';
            });
        const words = selectGameWords(normalizedSlug, eligibleWords, reviewedDragon ? Math.min(maxLoadedWords, 36) : maxLoadedWords);
        let targetPlan;
        if (reviewedDragon) {
            targetPlan = { reviewedDragon: true, playableTargets: words.filter(a => words.some(b => picturePair(a, b))) };
        } else if (monsters || normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG || normalizedSlug === SPEAKING_STACK_GAME_SLUG) {
            // Monsters displays one picture at a time, without picture distractors.
            targetPlan = { playableTargets: words.slice() };
        } else {
            targetPlan = getPictureTargetPlan(normalizedSlug, words, Math.max(2, toInt(gameConfig && gameConfig.cardCount) || 4), hasBubbleCycle(entry));
        }
        const prepared = $.extend({}, entry, targetPlan, {
            slug: normalizedSlug,
            words: words,
            available_word_count: toInt(entry.available_word_count) || eligibleWords.length,
            launch_word_cap: maxLoadedWords,
            launch_word_count: words.length,
            launchable: !!entry.launchable && words.length >= minimumCount && targetPlan.playableTargets.length > 0,
            minimum_word_count: minimumCount,
            category_ids: uniqueIntList(entry.category_ids || [])
        });

        if (prepared.words.length >= minimumCount && !prepared.playableTargets.length) {
            prepared.launchable = false;
            prepared.reason_code = 'not_enough_compatible_words';
        }

        return prepared;
    }

    function canPlayCatalogCard(ctx, slug) {
        if (slug === WORD_RUSH_GAME_SLUG) {
            return !!(ctx.wordRush?.nonce && !ctx.offlineMode && (ctx.isLoggedIn || ctx.publicGamesNonce)
                && typeof root.LLWordRush?.open === 'function');
        }
        return !!(ctx && (ctx.isLoggedIn || ctx.offlineMode || isBrowserSpeakingGame(ctx, slug)
            || (ctx.publicGamesNonce && [DEFAULT_GAME_SLUG, ...CHILD_PICTURE_GAMES, UNSCRAMBLE_GAME_SLUG, LINEUP_GAME_SLUG].includes(slug))));
    }

    function getCardStatusText(ctx, entry) {
        if (!canPlayCatalogCard(ctx, normalizeGameSlug(entry && entry.slug))) {
            return String(gameText(ctx, 'gamesLoginRequired'));
        }
        if (!entry) {
            return String(gameText(ctx, 'gamesLoadError'));
        }
        if (
            [SPEAKING_PRACTICE_GAME_SLUG, SPEAKING_STACK_GAME_SLUG].indexOf(normalizeGameSlug(entry.slug)) !== -1
            && String(entry.reason_code || '') === 'speaking_api_unavailable'
        ) {
            return String(gameText(ctx, 'gamesSpeakingApiUnavailable'));
        }
        if (normalizeGameSlug(entry.slug) === LINEUP_GAME_SLUG) {
            if (entry.launchable) {
                return formatMessage(gameText(ctx, 'gamesReadySequences'), [
                    toInt(entry.available_sequence_count) || toInt(entry.available_word_count)
                ]);
            }
            if (String(entry.reason_code || '') === 'lineup_not_configured') {
                return formatMessage(
                    gameText(ctx, 'gamesLineupNeedItems'),
                    [Math.max(2, toInt(entry.minimum_sequence_length) || 3)]
                );
            }
        }
        if (entry.launchable) {
            return formatMessage(gameText(ctx, 'gamesReadyCount'), [entry.available_word_count || 0]);
        }
        if (String(entry.reason_code || '') === 'not_enough_compatible_words') {
            return String(gameText(ctx, 'gamesNeedCompatibleWords'));
        }
        if (String(entry.reason_code || '') === 'not_enough_learned_words') {
            const missingLearned = Math.max(0, (entry.minimum_word_count || ctx.minimumWordCount) - (entry.available_word_count || 0));
            return formatMessage(gameText(ctx, 'gamesNeedLearnedWords'), [missingLearned]);
        }
        const missing = Math.max(0, (entry.minimum_word_count || ctx.minimumWordCount) - (entry.available_word_count || 0));
        return formatMessage(gameText(ctx, 'gamesNeedWords'), [missing]);
    }

    function renderCatalogCard(ctx, slug, entry, isLoading) {
        const normalizedSlug = normalizeGameSlug(slug);
        const card = ctx && ctx.catalogCards ? ctx.catalogCards[normalizedSlug] : null;
        if (!card) {
            return;
        }
        // This card owns a paged deck. It can launch from the original tap
        // without waiting for another game's counts or loading a second board.
        if (normalizedSlug === WORD_RUSH_GAME_SLUG) {
            const requireStarter = !!ctx.wordRush?.requireStarter;
            const ready = canPlayCatalogCard(ctx, normalizedSlug) && (!requireStarter || !!entry?.launchable);
            card.$card.prop('hidden', requireStarter && !ready);
            card.$card.removeAttr('data-ll-wordset-game-pending aria-busy').toggleClass('is-launchable', ready);
            card.$count.prop('hidden', true);
            card.$status.text(ready ? '' : gameText(ctx, 'gamesLoadError'));
            card.$launchButton.prop('disabled', !ready).attr('aria-haspopup', 'dialog');
            return;
        }
        if (card.nativeShell) {
            if (isLoading) {
                card.$card.attr('data-ll-wordset-game-pending', '').attr('aria-busy', 'true');
            } else {
                card.$card.removeAttr('data-ll-wordset-game-pending aria-busy');
            }
        }
        const speaking = normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG || normalizedSlug === SPEAKING_STACK_GAME_SLUG;
        const optional = speaking || (card.nativeShell && [UNSCRAMBLE_GAME_SLUG, LINEUP_GAME_SLUG].includes(normalizedSlug));
        // Preserve the last confirmed visibility while refreshing the catalog.
        const noLesson = ctx.dragonHatchery && [DEFAULT_GAME_SLUG, BUBBLE_POP_GAME_SLUG].includes(normalizedSlug)
            && !isLoading && entry && !entry.launchable && !entry.category_ids?.length;
        const noDeck = normalizedSlug === MONSTERS_GAME_SLUG && (isLoading ? card.$card.prop('hidden') : !entry?.launchable);
        const shouldHide = noDeck || !!noLesson || (optional && (isLoading ? card.$card.prop('hidden') : (!entry || !!entry.hidden)));
        card.$card.prop('hidden', shouldHide);
        card.$card.toggleClass('is-loading', !!isLoading);
        if (shouldHide) {
            card.$launchButton.prop('disabled', true);
            card.$card.removeClass('is-launchable');
            return;
        }
        const buttonLabel = (isLoading || (entry && entry.launchable))
            ? String(gameText(ctx, 'gamesPlay'))
            : String(gameText(ctx, 'gamesLocked'));

        const loadingText = normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG
            ? String(gameText(ctx, 'gamesSpeakingCheckingApi') || gameText(ctx, 'gamesLoading'))
            : String(gameText(ctx, 'gamesLoading'));
        card.$status.text(isLoading ? loadingText : getCardStatusText(ctx, entry));
        card.$count.text(entry ? String(
            normalizedSlug === LINEUP_GAME_SLUG
                ? (toInt(entry.available_sequence_count) || toInt(entry.available_word_count))
                : toInt(entry.available_word_count)
        ) : '\u2014');
        const canPlay = canPlayCatalogCard(ctx, normalizedSlug);
        card.$launchButton.text(canPlay ? buttonLabel : String(gameText(ctx, 'gamesLocked')));
        const launchable = !isLoading && canPlay && !!(entry && entry.launchable)
            && !card.$card.is('[data-ll-wordset-zipa-pending]');
        card.$launchButton.prop('disabled', !launchable);
        card.$card.toggleClass('is-launchable', launchable);
    }

    function normalizeSpeakingNotice(data) {
        const source = (data && typeof data === 'object') ? data : {};
        const message = String(source.message || '').trim();

        return {
            show: !!source.show && message !== '',
            reasonCode: String(source.reason_code || source.reasonCode || '').trim(),
            message: message,
            settingsUrl: String(source.settings_url || source.settingsUrl || '').trim(),
            settingsLabel: String(source.settings_label || source.settingsLabel || '').trim()
        };
    }

    function getHiddenSpeakingNotice(ctx, entries, isLoading) {
        if (!ctx || !ctx.canManageSettings || ctx.browserSpeakingOnly) {
            return null;
        }

        if (!!isLoading) {
            return (ctx.speakingHiddenNotice && ctx.speakingHiddenNotice.show)
                ? ctx.speakingHiddenNotice
                : null;
        }

        const catalogEntries = (entries && typeof entries === 'object') ? entries : {};
        const practiceEntry = catalogEntries[SPEAKING_PRACTICE_GAME_SLUG] || null;
        const stackEntry = catalogEntries[SPEAKING_STACK_GAME_SLUG] || null;
        const practiceVisible = !!(practiceEntry && !practiceEntry.hidden);
        const stackVisible = !!(stackEntry && !stackEntry.hidden);

        if (practiceVisible || stackVisible) {
            return null;
        }

        const hiddenEntries = [practiceEntry, stackEntry].filter(function (entry) {
            return !!(entry && entry.hidden);
        });
        const unavailableEntry = hiddenEntries.find(function (entry) {
            return String(entry.reason_code || '') === 'speaking_api_unavailable';
        });
        if (unavailableEntry) {
            return {
                show: true,
                reasonCode: 'speaking_api_unavailable',
                message: String(
                    gameText(ctx, 'gamesSpeakingHiddenConnection')
                ),
                settingsUrl: String(ctx.speakingSettingsUrl || '').trim(),
                settingsLabel: String(
                    gameText(ctx, 'gamesSpeakingOpenSettings')
                )
            };
        }

        if (ctx.speakingHiddenNotice && ctx.speakingHiddenNotice.show) {
            return ctx.speakingHiddenNotice;
        }

        if (!practiceEntry && !stackEntry) {
            return {
                show: true,
                reasonCode: 'speaking_hidden',
                message: String(
                    gameText(ctx, 'gamesSpeakingHiddenGeneric')
                ),
                settingsUrl: String(ctx.speakingSettingsUrl || '').trim(),
                settingsLabel: String(
                    gameText(ctx, 'gamesSpeakingOpenSettings')
                )
            };
        }

        return null;
    }

    function renderSpeakingNotice(ctx, entries, isLoading) {
        if (!(ctx && ctx.$speakingNotice && ctx.$speakingNotice.length)) {
            return;
        }

        const notice = getHiddenSpeakingNotice(ctx, entries, isLoading);
        if (!notice || !notice.show || !String(notice.message || '').trim()) {
            ctx.$speakingNotice.attr('hidden', 'hidden');
            if (ctx.$speakingNoticeText && ctx.$speakingNoticeText.length) {
                ctx.$speakingNoticeText.text('');
            }
            if (ctx.$speakingNoticeLink && ctx.$speakingNoticeLink.length) {
                ctx.$speakingNoticeLink.attr('hidden', 'hidden');
                ctx.$speakingNoticeLink.attr('href', '#');
                ctx.$speakingNoticeLink.text('');
            }
            return;
        }

        if (ctx.$speakingNoticeText && ctx.$speakingNoticeText.length) {
            ctx.$speakingNoticeText.text(notice.message);
        }

        if (ctx.$speakingNoticeLink && ctx.$speakingNoticeLink.length) {
            const settingsUrl = String(notice.settingsUrl || ctx.speakingSettingsUrl || '').trim();
            const settingsLabel = String(
                notice.settingsLabel
                || gameText(ctx, 'gamesSpeakingOpenSettings')
            ).trim();

            if (settingsUrl) {
                ctx.$speakingNoticeLink.attr('href', settingsUrl);
                ctx.$speakingNoticeLink.text(settingsLabel);
                ctx.$speakingNoticeLink.removeAttr('hidden');
            } else {
                ctx.$speakingNoticeLink.attr('hidden', 'hidden');
                ctx.$speakingNoticeLink.attr('href', '#');
                ctx.$speakingNoticeLink.text('');
            }
        }

        ctx.$speakingNotice.removeAttr('hidden');
    }

    function renderAllCatalogCards(ctx, entries, isLoading) {
        const catalogEntries = (entries && typeof entries === 'object') ? entries : {};
        (Array.isArray(ctx.catalogOrder) ? ctx.catalogOrder : []).forEach(function (slug) {
            if (isBrowserSpeakingGame(ctx, slug)) {
                const entry = ctx.browserSpeakingEntries[slug];
                if (entry || !ctx.catalogCards[slug]?.$card.is('[data-ll-wordset-zipa-catalog-card]')) {
                    renderCatalogCard(ctx, slug, entry || null, false);
                }
            } else {
                renderCatalogCard(ctx, slug, catalogEntries[slug] || null, !!isLoading);
            }
        });
        renderSpeakingNotice(ctx, catalogEntries, isLoading);
    }

    function getSpeakingGameProbeUrl(endpoint) {
        const url = String(endpoint || '').trim();
        if (!url) {
            return '';
        }

        try {
            const parsed = new root.URL(url, root.location && root.location.href ? root.location.href : undefined);
            if (/\/transcribe\/?$/i.test(parsed.pathname)) {
                parsed.pathname = parsed.pathname.replace(/\/transcribe\/?$/i, '/health');
            }
            return parsed.toString();
        } catch (_) {
            return url.replace(/\/transcribe\/?$/i, '/health');
        }
    }

    function checkSpeakingGameEndpoint(ctx, endpoint, slug) {
        const url = getSpeakingGameProbeUrl(endpoint);
        if (!url || typeof root.fetch !== 'function') {
            return Promise.resolve(false);
        }
        if (Object.prototype.hasOwnProperty.call(ctx.speaking.availabilityChecks, url)) {
            return ctx.speaking.availabilityChecks[url];
        }

        const gameConfig = getGameConfig(ctx, slug);
        const timeoutMs = Math.max(500, toInt(gameConfig && gameConfig.apiCheckTimeoutMs) || 1500);
        const controller = (typeof root.AbortController === 'function') ? new root.AbortController() : null;
        let timeoutId = 0;
        const requestOptions = {
            mode: 'cors',
            cache: 'no-store',
        };
        const performGetProbe = function () {
            return root.fetch(url, $.extend({}, requestOptions, {
                method: 'GET',
                signal: controller ? controller.signal : undefined
            })).then(function (response) {
                return !!(response && response.ok);
            }).catch(function () {
                return false;
            });
        };
        const request = root.fetch(url, $.extend({}, requestOptions, {
            method: 'HEAD',
            signal: controller ? controller.signal : undefined
        })).then(function (response) {
            if (response && response.ok) {
                return true;
            }
            return performGetProbe();
        }).catch(function () {
            return performGetProbe();
        }).finally(function () {
            if (timeoutId) {
                root.clearTimeout(timeoutId);
            }
        });

        if (controller) {
            timeoutId = root.setTimeout(function () {
                try {
                    controller.abort();
                } catch (_) { /* no-op */ }
            }, timeoutMs);
        }

        ctx.speaking.availabilityChecks[url] = request;
        return request;
    }

    function getOfflineSpeakingBridge(ctx) {
        return (ctx && ctx.offlineBridge && typeof ctx.offlineBridge === 'object')
            ? ctx.offlineBridge
            : null;
    }

    function isBrowserSpeakingGame(ctx, slug) {
        return !!(ctx && ctx.browserSpeakingOnly
            && (slug === SPEAKING_PRACTICE_GAME_SLUG || slug === SPEAKING_STACK_GAME_SLUG));
    }

    function usesSpeakingBridge(ctx, run) {
        return !!(ctx && (ctx.offlineMode || (isBrowserSpeakingGame(ctx, run && run.slug) && run.provider === 'embedded_model')));
    }

    function getSpeakingAttemptBridge(ctx, run) {
        if (isBrowserSpeakingGame(ctx, run && run.slug)) {
            return run.provider === 'embedded_model' ? ctx.browserSpeakingBridge : null;
        }
        return getOfflineSpeakingBridge(ctx);
    }

    function resolveCatalogEntryAvailability(ctx, slug, entry) {
        const normalizedSlug = normalizeGameSlug(slug);
        if (!entry || [SPEAKING_PRACTICE_GAME_SLUG, SPEAKING_STACK_GAME_SLUG].indexOf(normalizedSlug) === -1) {
            return Promise.resolve(entry);
        }

        if (ctx && ctx.offlineMode) {
            if (['embedded_model', 'offline_packaged'].indexOf(String(entry.provider || '')) === -1) {
                return Promise.resolve($.extend({}, entry, {
                    hidden: true,
                    launchable: false,
                    reason_code: 'speaking_api_unavailable'
                }));
            }

            const bridge = getOfflineSpeakingBridge(ctx);
            if (!bridge || typeof bridge.checkSpeakingAvailability !== 'function') {
                return Promise.resolve($.extend({}, entry, {
                    hidden: true,
                    launchable: false,
                    reason_code: 'speaking_api_unavailable'
                }));
            }

            return Promise.resolve(bridge.checkSpeakingAvailability(entry, ctx)).then(function (isAvailable) {
                if (isAvailable) {
                    return entry;
                }

                return $.extend({}, entry, {
                    hidden: true,
                    launchable: false,
                    reason_code: 'speaking_api_unavailable'
                });
            }).catch(function () {
                return $.extend({}, entry, {
                    hidden: true,
                    launchable: false,
                    reason_code: 'speaking_api_unavailable'
                });
            });
        }

        if (String(entry.provider || '') !== 'local_browser') {
            return Promise.resolve(entry);
        }

        return checkSpeakingGameEndpoint(ctx, entry.local_endpoint, normalizedSlug).then(function (isAvailable) {
            if (isAvailable) {
                return entry;
            }

            return $.extend({}, entry, {
                hidden: true,
                launchable: false,
                reason_code: 'speaking_api_unavailable'
            });
        });
    }

    function getPreparedCatalogEntry(ctx, slug) {
        const normalizedSlug = normalizeGameSlug(slug || getDefaultCatalogSlug(ctx));
        if (normalizedSlug === WORD_RUSH_GAME_SLUG && !ctx.wordRush?.requireStarter && ctx.catalogCards[normalizedSlug]) {
            return { slug: normalizedSlug, launchable: canPlayCatalogCard(ctx, normalizedSlug) };
        }
        if (isBrowserSpeakingGame(ctx, normalizedSlug)) {
            return ctx.browserSpeakingEntries[normalizedSlug] || null;
        }
        return ctx.catalogEntries[normalizedSlug]
            || (normalizedSlug === getDefaultCatalogSlug(ctx) ? ctx.catalogEntry : null);
    }

    function clampRequestTimeoutMs(value, fallbackMs) {
        return Math.max(
            250,
            Math.min(120000, toInt(value) || toInt(fallbackMs) || 30000)
        );
    }

    function postWithDeadline(url, data, timeoutMs) {
        const deferred = $.Deferred();
        let sourceRequest = null;
        let timeoutId = 0;
        let settled = false;

        const clearDeadline = function () {
            if (timeoutId) {
                root.clearTimeout(timeoutId);
                timeoutId = 0;
            }
        };
        const resolveRequest = function (context, args) {
            if (settled) {
                return;
            }
            settled = true;
            clearDeadline();
            deferred.resolveWith(context, args);
        };
        const rejectRequest = function (context, args) {
            if (settled) {
                return;
            }
            settled = true;
            clearDeadline();
            deferred.rejectWith(context, args);
        };
        const wrappedRequest = deferred.promise({
            abort: function (statusText) {
                if (settled) {
                    return wrappedRequest;
                }
                const reason = String(statusText || 'abort');
                if (sourceRequest && typeof sourceRequest.abort === 'function') {
                    try {
                        sourceRequest.abort(reason);
                    } catch (_) { /* no-op */ }
                }
                rejectRequest(sourceRequest || wrappedRequest, [sourceRequest, reason, reason]);
                return wrappedRequest;
            }
        });

        try {
            sourceRequest = $.post(url, data);
        } catch (error) {
            rejectRequest(wrappedRequest, [null, 'error', error]);
            return wrappedRequest;
        }

        if (!sourceRequest || typeof sourceRequest.done !== 'function' || typeof sourceRequest.fail !== 'function') {
            rejectRequest(wrappedRequest, [sourceRequest, 'error', new Error('invalid_post_request')]);
            return wrappedRequest;
        }

        sourceRequest.done(function () {
            resolveRequest(this, Array.prototype.slice.call(arguments));
        }).fail(function () {
            rejectRequest(this, Array.prototype.slice.call(arguments));
        });

        if (!settled) {
            timeoutId = root.setTimeout(function () {
                wrappedRequest.abort('timeout');
            }, clampRequestTimeoutMs(timeoutMs, 30000));
        }

        return wrappedRequest;
    }

    function fetchLaunchEntry(ctx, slug, launch, forceFresh = false) {
        const normalizedSlug = normalizeGameSlug(slug || getDefaultCatalogSlug(ctx));
        const scope = ctx.levelGame;
        if (scope && (!ctx.isLoggedIn || ctx.offlineMode || !ctx.ajaxUrl || !scope.level || !scope.nonce || !scope.token || scope.slug !== normalizedSlug)) {
            return Promise.resolve(null);
        }
        if (ctx?.offlineMode && typeof ctx.offlineBridge?.getCatalog === 'function') {
            const entry = ctx.offlineBridge.getCatalog()[normalizedSlug];
            return Promise.resolve(entry ? buildPreparedEntry(ctx, normalizedSlug, entry) : null);
        }
        const localEntry = scope ? scope.entry : getPreparedCatalogEntry(ctx, normalizedSlug);
        if (scope && localEntry) return Promise.resolve(localEntry);
        if (!scope && isBrowserSpeakingGame(ctx, normalizedSlug) && ctx.refreshBrowserSpeakingCatalog
            && ctx.gameProgressVersion && ctx.browserSpeakingVersion !== ctx.gameProgressVersion) {
            launch.refreshSpeaking = true;
            const syncedVersion = ctx.syncedGameProgressVersion;
            return ctx.refreshBrowserSpeakingCatalog(launch).then(() => {
                ctx.browserSpeakingVersion = syncedVersion;
                return ctx.browserSpeakingEntries[normalizedSlug] || null;
            });
        }
        if (!ctx || (!scope && isBrowserSpeakingGame(ctx, normalizedSlug))
            || ctx.offlineMode || !canPlayCatalogCard(ctx, normalizedSlug) || !ctx.ajaxUrl || !ctx.launchAction || !ctx.wordsetId) {
            return Promise.resolve(localEntry);
        }

        const pictureGame = normalizedSlug === BUBBLE_POP_GAME_SLUG || normalizedSlug === DEFAULT_GAME_SLUG;
        const cycle = !scope && ctx.isLoggedIn && pictureGame ? getBubbleCycle(ctx, normalizedSlug) : null;
        const excluded = cycle ? getBubbleCycleExclusions(cycle) : null;
        const cached = !forceFresh && !scope && ctx.launchEntryCache?.[normalizedSlug];
        if (cached && !excluded?.size) return Promise.resolve(cached);
        if (cached) {
            const freshCount = cached.playableTargets.filter(word => !excluded.has(word.id)).length;
            const hasMoreWords = cached.available_word_count > cached.words.length;
            if (freshCount >= getEntryRoundGoalCount(ctx, cached)
                || (!hasBubbleCycle(cached) && !hasMoreWords)) {
                return Promise.resolve(cached);
            }
        }
        const dialog = scope && ctx.rootEl.querySelector('[data-ll-level-game-loading]');
        const early = dialog && dialog.llLevelGameLaunch;
        if (early) delete dialog.llLevelGameLaunch;
        const matches = early && early.hash === root.location.hash && early.wordset === ctx.wordsetId;
        if (early && !matches) early.request.abort();
        launch.request = matches ? early.request : postWithDeadline(ctx.ajaxUrl, scope ? {
            action: 'll_tools_wordset_levels',
            operation: 'level_game',
            launch_mode: scope.slug,
            level: scope.level,
            nonce: scope.nonce,
            token: scope.token,
            wordset_id: ctx.wordsetId
        } : {
            action: ctx.launchAction,
            nonce: ctx.nonce || ctx.publicGamesNonce,
            wordset_id: ctx.wordsetId,
            game_slug: normalizedSlug,
            ...(ctx.lessonCategoryId != null ? { ll_game_category: ctx.lessonCategoryId } : {}),
            ...(cycle ? {
                bubble_cycle_word_ids: Array.from(excluded).join(','),
                ...(normalizedSlug === BUBBLE_POP_GAME_SLUG && cycle.shown.length ? {
                    bubble_recent_word_ids: cycle.shown.slice(0, BUBBLE_LEGACY_RECENT_PROMPT_LIMIT).join(',')
                } : {})
            } : {})
        }, ctx.launchRequestTimeoutMs);
        return new Promise(function (resolve, reject) {
            launch.request.done(resolve).fail(function () {
                reject(new Error('launch_request_failed'));
            });
        }).then(function (response) {
            const entry = response && response.success && response.data && response.data.game && typeof response.data.game === 'object'
                ? buildPreparedEntry(ctx, normalizedSlug, response.data.game)
                : null;
            if (!entry || entry.slug !== normalizedSlug) {
                throw new Error('missing_launch_entry');
            }
            if (ctx.pendingLaunch === launch && entry.launchable && entryHasLaunchPayload(entry)) {
                if (scope) {
                    scope.entry = entry;
                    // The phonemic scorer needs the raw IPA variants that playing cards do not retain.
                    if (entry.provider === 'embedded_model') scope.zipaEntry = response.data.game;
                    ctx.visibleCategoryIds = entry.category_ids;
                } else if (!ctx.gameProgressVersion || launch.syncedVersion === ctx.gameProgressVersion) {
                    ctx.launchEntryCache[normalizedSlug] = entry;
                }
            }
            return entry;
        });
    }

    function clearPendingLaunch(ctx) {
        const launch = ctx.pendingLaunch;
        if (!launch) {
            return;
        }
        ctx.pendingLaunch = null;
        if (launch.request) {
            launch.request.abort();
        }
        closeSpeakingAudioContext(launch.audioContext);
    }

    // Any choice can become the next target. Check both its normal prompt and
    // its Dragon recall question against every picture, in both directions.
    function picturePair(a, b) {
        const allowsPrompt = (left, right, prompt) => wordsCanShareRound(left, right, prompt.recordingType)
            && getPromptOptionPool(left, [right], prompt).length > 0;
        const allows = (x, y) => {
            const left = x.source || x;
            const right = y.source || y;
            const prompt = x.prompt || {url: x.audio, recordingType: 'isolation'};
            return allowsPrompt(left, right, prompt)
                && (!x.question || (x.question !== y.audio && x.question !== y.question
                    && allowsPrompt(left, right, {url: x.question, recordingType: 'question'})));
        };
        return a.id !== b.id && a.image !== b.image && a.audio !== b.audio && allows(a, b) && allows(b, a);
    }

    function pictureGameWords(ctx, entry, dragon) {
        // Play Again can lower a completed target's rank in the open game.
        // Keep the source catalog and its reviewed recordings intact.
        if (entry.slug === MONSTERS_GAME_SLUG || entry.reviewedDragon) return entry.words.map(word => ({...word}));
        const images = new Set();
        const recordings = new Set();
        const words = [];
        // Retain the preferred example before de-duplicating shared pictures
        // and recordings or applying the smaller Dragon Hatchery deck cap.
        for (const word of entry.words.slice().sort(byGamePriority)) {
            const types = getGamePromptRecordingTypes(word);
            const prompt = selectPromptAudio(word, types.includes('isolation') ? ['isolation'] : types);
            if (!prompt.url || recordings.has(prompt.url) || images.has(word.image)) continue;
            images.add(word.image);
            recordings.add(prompt.url);
            const card = {
                id: word.id, image: word.image, audio: prompt.url, source: word, prompt,
                game_priority: word.game_priority,
                label: ctx.frogPond?.showWords && !ctx.preReader ? gameWordText(word, word.title.trim()) : ''
            };
            if (dragon) {
                // Keep the exact clips for option checks. Courses with only one
                // recording use it for teaching and recall.
                const clip = type => types.includes(type)
                    ? word.audio_files.find(file => file.recording_type === type && file.url !== prompt.url)?.url
                    : '';
                card.intro = clip('introduction') || '';
                card.question = clip('question') || '';
            }
            words.push(card);
            if (dragon && words.length === 36) break;
        }
        return words;
    }

    function openPictureGame(ctx, entry) {
        const dragon = entry.slug === DRAGON_GAME_SLUG;
        const monsters = entry.slug === MONSTERS_GAME_SLUG;
        const cfg = monsters ? ctx.hungryMonsters : dragon ? ctx.dragonHatchery : ctx.frogPond;
        const game = monsters ? root.LLHungryMonsters : dragon ? root.LLDragonHatchery : root.LLFrogPond;
        if (!cfg || typeof game?.open !== 'function') throw new Error('picture_game_unavailable');
        const words = pictureGameWords(ctx, entry, dragon);
        if (words.length < (dragon || monsters ? 2 : 3)) throw new Error('not_enough_compatible_words');
        const eventSource = entry.slug.replace(/-/g, '_');
        let answered = false;
        const close = game.open({
            words,
            preReader: ctx.preReader,
            mistakeLimit: cfg.mistakeLimit ?? 1,
            canPair: picturePair,
            roundSize: monsters ? Math.min(6, words.length) : dragon ? 4 : resolveRoundGoalCount(getSelectedRoundOption(ctx), words.length),
            text: cfg.text,
            assets: cfg.assets,
            onAnswer({ word, correct, firstAttempt, recordingType }) {
                if (!ctx.isLoggedIn || api.__ctx !== ctx || ctx.closePictureGame !== close) return;
                // Only scored choices count. Teaching, replays and retries do
                // not add another exposure, and a miss belongs to the target.
                const prompt = { target: word.source || word, gameSlug: entry.slug, recordingType };
                if (firstAttempt) queueExposureOnce(ctx, prompt, { event_source: eventSource });
                queueOutcome(ctx, prompt, correct, correct && !firstAttempt, {
                    event_source: eventSource, ...(!correct && { wrong_hit: true })
                });
                // Keep still-unanswered goals ahead on the next deal in this game.
                if (correct) word.game_priority = 0;
                answered = true;
            },
            onClose() {
                if (answered) flushProgress(ctx);
                if (ctx.closePictureGame !== close) return;
                ctx.closePictureGame = null;
                showCatalog(ctx);
                ctx.catalogCards[entry.slug]?.$launchButton.get(0)?.focus({ preventScroll: true });
            }
        });
        ctx.closePictureGame = close;
        hideOverlay(ctx);
        ctx.$stage.removeAttr('data-ll-wordset-game-preparing').prop('hidden', true);
        setRunModalOpen(ctx, false);
    }

    function launchGame(ctx, slug, fromCatalogShortcut = false) {
        if (ctx.returningToWordset || ctx.closePictureGame) return Promise.resolve(null);
        const normalizedSlug = normalizeGameSlug(slug || getDefaultCatalogSlug(ctx));
        const scope = ctx.levelGame;
        if (scope && scope.slug !== normalizedSlug) return Promise.resolve(null);
        const cachedBubble = normalizedSlug === BUBBLE_POP_GAME_SLUG ? ctx.launchEntryCache?.[normalizedSlug] : null;
        const fallbackEntry = scope ? (scope.entry || { slug: normalizedSlug, launchable: true })
            : (cachedBubble || getPreparedCatalogEntry(ctx, normalizedSlug));
        // A home shortcut can request the signed launch while the catalog totals are still loading.
        const pendingShortcut = fromCatalogShortcut && canPlayCatalogCard(ctx, normalizedSlug)
            && (ctx.catalogCards[normalizedSlug] || (ctx.directPictureGame && CHILD_PICTURE_GAMES.includes(normalizedSlug)));
        if ((!pendingShortcut && !fallbackEntry?.launchable) || (
            !scope && isBrowserSpeakingGame(ctx, normalizedSlug)
            && (!ctx.browserSpeakingBridge || !ctx.browserSpeakingBridge.isSpeakingReady())
        )) {
            return Promise.resolve(null);
        }
        if (ctx.pendingLaunch) {
            return ctx.pendingLaunch.promise;
        }

        if (normalizedSlug === BUBBLE_POP_GAME_SLUG || normalizedSlug === DEFAULT_GAME_SLUG) {
            // Use the actual prompt player during the launch gesture, before
            // waiting for progress, the game payload or any remote media.
            const audio = ensurePromptAudio(ctx);
            if (!audio.src) {
                audio.src = SILENT_CLIP;
                audio.play()?.catch(() => {});
            }
        }

        if (normalizedSlug === WORD_RUSH_GAME_SLUG) {
            const close = root.LLWordRush.open({
                ...ctx.wordRush, guest: !ctx.isLoggedIn, wordsetId: ctx.wordsetId, ajaxUrl: ctx.ajaxUrl,
                learning: gameLearningOptions(ctx, normalizedSlug),
                onClose() {
                    if (ctx.closePictureGame !== close) return;
                    ctx.closePictureGame = null;
                    showCatalog(ctx);
                    ctx.catalogCards[normalizedSlug].$launchButton.get(0)?.focus({ preventScroll: true });
                }
            });
            if (typeof close === 'function') {
                ctx.closePictureGame = close;
                activateGameInteractionGuard();
            }
            return Promise.resolve(null);
        }

        const audioContext = ensureSpeakingSupported()
            && (normalizedSlug === SPEAKING_PRACTICE_GAME_SLUG || normalizedSlug === SPEAKING_STACK_GAME_SLUG)
            ? createSpeakingAudioContext()
            : null;
        const launch = { audioContext: audioContext, request: null, promise: null };
        ctx.pendingLaunch = launch;
        ctx.activeGameSlug = normalizedSlug;
        updateStageGameUi(ctx, normalizedSlug);
        ctx.$stage.attr('data-ll-wordset-game-preparing', '').prop('hidden', false);
        showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', { mode: 'loading', primaryLabel: '' });
        if (setRunModalOpen(ctx, true) && scope) {
            const handoff = ctx.rootEl.querySelector('[data-ll-level-game-loading][open]');
            if (handoff) {
                if (typeof handoff.close === 'function') handoff.close();
                else handoff.removeAttribute('open');
            }
        }
        if (ctx.directPictureGame) ctx.$overlaySecondary.trigger('focus');
        activateGameInteractionGuard();

        const sync = flushGameStudy(ctx, launch);
        const requestEntry = () => {
            launch.syncedVersion = ctx.syncedGameProgressVersion;
            return ctx.pendingLaunch === launch ? fetchLaunchEntry(ctx, normalizedSlug, launch) : null;
        };
        const request = sync ? sync.then(requestEntry) : requestEntry();
        launch.promise = request.catch(function () {
            if (launch.refreshSpeaking) throw new Error('speaking_catalog_refresh_failed');
            return entryHasLaunchPayload(fallbackEntry) ? fallbackEntry : null;
        }).then(async function (entry) {
            if (api.__ctx !== ctx || ctx.pendingLaunch !== launch) {
                return null;
            }
            const canRefillBubble = hasBubbleCycle(entry) && entry.bubble_cycle_remaining > 0
                && entry.available_word_count >= entry.minimum_word_count;
            if (!canRefillBubble && (!entry || !entry.launchable || !entryHasLaunchPayload(entry))) {
                if (launch.refreshSpeaking) {
                    showCatalog(ctx);
                    return null;
                }
                throw new Error('game_launch_unavailable');
            }

            if ([FROG_POND_GAME_SLUG, DRAGON_GAME_SLUG, MONSTERS_GAME_SLUG].includes(normalizedSlug)) {
                openPictureGame(ctx, entry);
                return entry;
            }
            if (scope && entry.provider === 'embedded_model' && isBrowserSpeakingGame(ctx, normalizedSlug)
                && !ctx.browserSpeakingBridge?.isSpeakingReady()) {
                if (!ctx.prepareLevelSpeaking) throw new Error('level_speech_model_unavailable');
                await ctx.prepareLevelSpeaking(scope.zipaEntry);
                if (api.__ctx !== ctx || ctx.pendingLaunch !== launch) return null;
            }
            startRun(ctx, entry);
            if (!ctx.run || ctx.run.slug !== normalizedSlug) {
                throw new Error('game_run_unavailable');
            }
            if (launch.audioContext) {
                speakingState(ctx).audioContext = launch.audioContext;
                launch.audioContext = null;
            }
            return entry;
        }).catch(function () {
            if (api.__ctx === ctx && ctx.pendingLaunch === launch) {
                showLaunchError(ctx, normalizedSlug);
            }
            return null;
        }).finally(function () {
            if (ctx.pendingLaunch === launch) {
                clearPendingLaunch(ctx);
            }
        });
        ctx.$overlaySecondary.trigger('focus');
        return launch.promise;
    }

    function showLaunchError(ctx, slug) {
        stopRun(ctx, { flush: true });
        ctx.activeGameSlug = slug;
        ctx.$stage.attr('data-ll-wordset-game-preparing', '').prop('hidden', false);
        showOverlay(ctx, String(gameText(ctx, 'gamesLoadError')), '', {
            mode: 'launch-error',
            primaryLabel: String(gameText(ctx, 'gamesRetry'))
        });
        ctx.$overlayPrimary.trigger('focus');
    }

    function updateAudioButtonUi($button, isPlaying) {
        if (!$button || !$button.length) {
            return;
        }
        $button.toggleClass('playing', !!isPlaying);
        $button.find('.ll-audio-mini-visualizer').toggleClass('active', !!isPlaying);
    }

    function updateReplayAudioUi(ctx, isPlaying) {
        if (!ctx || !ctx.$replayAudioButton || !ctx.$replayAudioButton.length) {
            return;
        }
        updateAudioButtonUi(ctx.$replayAudioButton, isPlaying);
    }

    function ensurePromptAudio(ctx) {
        if (ctx.promptAudio) {
            return ctx.promptAudio;
        }

        ctx.promptAudio = new Audio();
        ctx.promptAudio.preload = 'auto';

        ['playing', 'play'].forEach(function (eventName) {
            ctx.promptAudio.addEventListener(eventName, function () {
                updateReplayAudioUi(ctx, true);
            });
        });
        ['pause', 'ended', 'error'].forEach(function (eventName) {
            ctx.promptAudio.addEventListener(eventName, function () {
                updateReplayAudioUi(ctx, false);
            });
        });

        return ctx.promptAudio;
    }

    function bindAudioElementButtonUi(audioEl, $button) {
        if (!audioEl || !$button || !$button.length || audioEl.__llWordsetButtonUiBound) {
            return;
        }

        ['playing', 'play'].forEach(function (eventName) {
            audioEl.addEventListener(eventName, function () {
                updateAudioButtonUi($button, true);
            });
        });
        ['pause', 'ended', 'error'].forEach(function (eventName) {
            audioEl.addEventListener(eventName, function () {
                updateAudioButtonUi($button, false);
            });
        });
        audioEl.__llWordsetButtonUiBound = true;
    }

    function clearPromptAudioTimer(ctx) {
        if (!ctx || !ctx.promptAudioTimer) {
            return;
        }

        root.clearTimeout(ctx.promptAudioTimer);
        ctx.promptAudioTimer = 0;
    }

    function cancelQueuedPromptPlayback(ctx) {
        clearPromptAudioTimer(ctx);
        ctx.cancelLearningClip?.();
        ctx.promptPlaybackRequestId = toInt(ctx.promptPlaybackRequestId) + 1;
    }

    function pausePromptAudio(ctx, options) {
        const opts = options || {};
        if (opts.cancelQueued !== false) {
            cancelQueuedPromptPlayback(ctx);
        }
        if (ctx.promptAudio && typeof ctx.promptAudio.pause === 'function') {
            try {
                ctx.promptAudio.pause();
            } catch (_) { /* no-op */ }
        }
        updateReplayAudioUi(ctx, false);
    }

    function ensureFeedbackAudio(ctx) {
        if (ctx.feedbackAudio) {
            return ctx.feedbackAudio;
        }

        ctx.feedbackAudio = new Audio();
        ctx.feedbackAudio.preload = 'auto';
        return ctx.feedbackAudio;
    }

    function getFeedbackAudioSources(ctx, type, slugOrRun) {
        const gameConfig = getGameConfig(ctx, slugOrRun || (ctx && ctx.run));
        return type === 'correct'
            ? normalizeUrlList(gameConfig && gameConfig.correctHitAudioSources)
            : normalizeUrlList(gameConfig && gameConfig.wrongHitAudioSources);
    }

    function getFeedbackAudioVolume(ctx, type) {
        const gameConfig = getGameConfig(ctx, ctx && ctx.run);
        const configured = type === 'correct'
            ? Number(gameConfig && gameConfig.correctHitVolume)
            : Number(gameConfig && gameConfig.wrongHitVolume);
        return clamp(configured, 0.05, 1);
    }

    function getPromptAudioVolume(ctx, slugOrRun) {
        const gameConfig = getGameConfig(ctx, slugOrRun || (ctx && ctx.run));
        return clamp(Number(gameConfig && gameConfig.promptAudioVolume) || 1, 0.05, 1);
    }

    function getFeedbackAudioCacheKey(ctx, type, slugOrRun) {
        const soundType = (type === 'correct') ? 'correct' : 'wrong';
        const gameConfig = getGameConfig(ctx, slugOrRun || (ctx && ctx.run));
        const gameSlug = normalizeGameSlug(
            gameConfig && gameConfig.slug
                ? gameConfig.slug
                : getCurrentGameSlug(ctx)
        );
        return 'feedback:' + gameSlug + ':' + soundType;
    }

    function waitForFeedbackQueue(ctx) {
        return ctx && ctx.feedbackQueue && typeof ctx.feedbackQueue.then === 'function'
            ? ctx.feedbackQueue.catch(function () {})
            : Promise.resolve();
    }

    function stopTransientAudio(ctx) {
        if (!ctx || !Array.isArray(ctx.transientAudioInstances)) {
            return;
        }

        ctx.transientAudioInstances.forEach(function (audio) {
            if (!audio || typeof audio.pause !== 'function') {
                return;
            }
            try {
                audio.pause();
            } catch (_) { /* no-op */ }
        });
        ctx.transientAudioInstances.length = 0;
    }

    function stopLineupCardAudio(ctx) {
        const currentAudio = ctx && ctx.lineupCardAudio;
        const currentButton = ctx && ctx.lineupCardAudioButton;
        if (currentAudio && typeof currentAudio.pause === 'function') {
            try {
                currentAudio.pause();
            } catch (_) { /* no-op */ }
        }
        if (currentAudio && typeof currentAudio.currentTime !== 'undefined') {
            try {
                currentAudio.currentTime = 0;
            } catch (_) { /* no-op */ }
        }
        if (currentButton && currentButton.length) {
            updateAudioButtonUi(currentButton, false);
        }
        if (ctx) {
            ctx.lineupCardAudio = null;
            ctx.lineupCardAudioButton = null;
        }
    }

    function playLineupCardAudio(ctx, word, $button) {
        if (!ctx || !$button || !$button.length || !ctx.run || !isLineupRun(ctx, ctx.run)) {
            return Promise.resolve(false);
        }

        const source = selectLineupCardAudioSource(word);
        if (!source.url) {
            return Promise.resolve(false);
        }

        stopLineupCardAudio(ctx);

        const audio = new Audio();
        audio.preload = 'auto';
        audio.src = source.url;
        ctx.lineupCardAudio = audio;
        ctx.lineupCardAudioButton = $button;

        bindAudioElementButtonUi(audio, $button);
        registerTransientAudioInstance(ctx, audio);
        updateAudioButtonUi($button, false);

        const playAttempt = audio.play();
        if (playAttempt && typeof playAttempt.catch === 'function') {
            return playAttempt.then(function () {
                return true;
            }).catch(function () {
                updateAudioButtonUi($button, false);
                return false;
            });
        }

        return Promise.resolve(true);
    }

    function registerTransientAudioInstance(ctx, audio) {
        if (!ctx || !audio) {
            return;
        }
        if (!Array.isArray(ctx.transientAudioInstances)) {
            ctx.transientAudioInstances = [];
        }
        ctx.transientAudioInstances.push(audio);

        const release = function () {
            if (!Array.isArray(ctx.transientAudioInstances)) {
                return;
            }
            const index = ctx.transientAudioInstances.indexOf(audio);
            if (index !== -1) {
                ctx.transientAudioInstances.splice(index, 1);
            }
            audio.removeEventListener('ended', release);
            audio.removeEventListener('error', release);
            audio.removeEventListener('pause', release);
        };

        audio.addEventListener('ended', release);
        audio.addEventListener('error', release);
        audio.addEventListener('pause', release);
    }

    function playTransientEffectSound(ctx, sources, cacheKey, volume) {
        const sourceList = normalizeUrlList(sources);
        if (!sourceList.length) {
            return Promise.resolve(false);
        }

        return resolveReadyAudioSource(ctx, sourceList, cacheKey).then(function (source) {
            if (!source) {
                return false;
            }

            const audio = new Audio();
            audio.preload = 'auto';
            audio.volume = clamp(Number(volume) || 0.2, 0.05, 1);
            audio.src = source;
            registerTransientAudioInstance(ctx, audio);

            return Promise.resolve(audio.play()).catch(function () {
                try {
                    audio.pause();
                } catch (_) { /* no-op */ }
                return false;
            }).then(function () {
                return true;
            });
        }).catch(function () {
            return false;
        });
    }

    function playDecorativeBubblePopSound(ctx) {
        const gameConfig = getGameConfig(ctx, BUBBLE_POP_GAME_SLUG);
        return playTransientEffectSound(
            ctx,
            normalizeUrlList(gameConfig && gameConfig.correctHitAudioSources),
            'bubble-pop-ambient',
            (Number(gameConfig && gameConfig.correctHitVolume) || 0.28) * 0.92
        );
    }

    function stopFeedbackAudio(ctx) {
        if (!ctx) {
            return;
        }

        ctx.feedbackQueueVersion = toInt(ctx.feedbackQueueVersion) + 1;
        ctx.feedbackPlaying = false;
        ctx.feedbackQueue = Promise.resolve();

        if (ctx.feedbackAudio && typeof ctx.feedbackAudio.pause === 'function') {
            try {
                ctx.feedbackAudio.pause();
            } catch (_) { /* no-op */ }
        }
        if (ctx.feedbackAudio) {
            try {
                ctx.feedbackAudio.currentTime = 0;
            } catch (_) { /* no-op */ }
        }
    }

    function resolveReadyAudioSource(ctx, sources, cacheKey) {
        const sourceList = normalizeUrlList(sources);
        if (!sourceList.length) {
            return Promise.resolve('');
        }

        if (ctx.feedbackAudioSourceCache[cacheKey]) {
            return Promise.resolve(String(ctx.feedbackAudioSourceCache[cacheKey]));
        }

        let chain = Promise.resolve('');
        sourceList.forEach(function (source) {
            chain = chain.then(function (resolvedSource) {
                if (resolvedSource) {
                    return resolvedSource;
                }

                return ensureAudioLoaded(ctx, source).then(function (loaded) {
                    if (loaded) {
                        ctx.feedbackAudioSourceCache[cacheKey] = source;
                        return source;
                    }
                    return '';
                }).catch(function () {
                    return '';
                });
            });
        });

        return chain;
    }

    function warmFeedbackAudioSources(ctx, slugOrRun) {
        ['correct', 'wrong'].forEach(function (soundType) {
            const sources = getFeedbackAudioSources(ctx, soundType, slugOrRun);
            const cacheKey = getFeedbackAudioCacheKey(ctx, soundType, slugOrRun);
            if (!sources.length || !cacheKey) {
                return;
            }
            resolveReadyAudioSource(ctx, sources, cacheKey).catch(function () {});
        });
    }

    function waitForFeedbackAudioToFinish(ctx, audio, sequenceVersion, playback, fallbackMs) {
        return new Promise(function (resolve) {
            let settled = false;
            let timeoutId = 0;
            let lastPosition = Number(audio.currentTime) || 0;
            const timeoutMs = getAssetPreloadTimeoutMs(ctx);

            const cleanup = function () {
                if (timeoutId) {
                    root.clearTimeout(timeoutId);
                    timeoutId = 0;
                }
                audio.removeEventListener('ended', onDone);
                audio.removeEventListener('error', onDone);
                audio.removeEventListener('pause', onPause);
                audio.removeEventListener('timeupdate', onTimeUpdate);
            };

            const finish = function () {
                if (settled) {
                    return;
                }
                settled = true;
                cleanup();
                resolve();
            };

            const onDone = function () {
                finish();
            };
            const onPause = function () {
                if ((ctx.feedbackQueueVersion || 0) !== sequenceVersion || (audio.paused && !audio.ended)) {
                    finish();
                }
            };
            const onTimeout = function () {
                if ((ctx.feedbackQueueVersion || 0) === sequenceVersion && !audio.ended) {
                    if ((Number(audio.currentTime) || 0) > lastPosition) {
                        onTimeUpdate();
                        return;
                    }
                    // Do not let buffered feedback start over the next prompt.
                    try { audio.pause(); } catch (_) { /* no-op */ }
                }
                finish();
            };
            const onTimeUpdate = function () {
                const position = Number(audio.currentTime) || 0;
                if (position > lastPosition) {
                    lastPosition = position;
                    root.clearTimeout(timeoutId);
                    timeoutId = root.setTimeout(onTimeout, timeoutMs);
                }
            };

            if ((ctx.feedbackQueueVersion || 0) !== sequenceVersion) {
                finish();
                return;
            }

            audio.addEventListener('ended', onDone);
            audio.addEventListener('error', onDone);
            audio.addEventListener('pause', onPause);
            if (fallbackMs === null) {
                // Buffering can outlast the reported clip duration, so only time out after a stall.
                audio.addEventListener('timeupdate', onTimeUpdate);
            }
            // Start the watchdog before waiting on play(). Even a preloaded
            // feedback clip can stall here and block the entire turn queue.
            timeoutId = root.setTimeout(onTimeout, timeoutMs);
            playback.then(function () {
                if (settled || fallbackMs === null) return;
                root.clearTimeout(timeoutId);
                timeoutId = root.setTimeout(onTimeout, Math.max(140, toInt(fallbackMs)) + 80);
            }, finish);
        });
    }

    function playQueuedAudioSources(ctx, sources, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const sourceList = normalizeUrlList(sources);
        const cacheKey = String(opts.cacheKey || '');
        const volume = clamp(Number(opts.volume), 0.05, 1);
        const shouldPausePrompt = opts.pausePrompt !== false;

        if (!sourceList.length || !cacheKey) {
            return waitForFeedbackQueue(ctx);
        }

        if (shouldPausePrompt) {
            pausePromptAudio(ctx);
        }

        const sequenceVersion = toInt(ctx.feedbackQueueVersion);
        const queue = waitForFeedbackQueue(ctx);
        ctx.feedbackQueue = queue.then(function () {
            if ((ctx.feedbackQueueVersion || 0) !== sequenceVersion) {
                return;
            }

            // A failed preload probe must not stop a known recording from playing.
            const sourceReady = opts.skipPreload && sourceList.length === 1
                ? Promise.resolve(sourceList[0])
                : resolveReadyAudioSource(ctx, sourceList, cacheKey);
            return sourceReady.then(function (source) {
                if (!source || (ctx.feedbackQueueVersion || 0) !== sequenceVersion) {
                    return;
                }

                const feedbackAudio = ensureFeedbackAudio(ctx);
                const feedbackDurationMs = opts.waitForPlaybackEnd ? null : getLoadedAudioDurationMs(ctx, source);

                try {
                    feedbackAudio.pause();
                } catch (_) { /* no-op */ }
                try {
                    feedbackAudio.currentTime = 0;
                } catch (_) { /* no-op */ }

                feedbackAudio.volume = volume;
                if (feedbackAudio.src !== source) {
                    feedbackAudio.src = source;
                }

                ctx.feedbackPlaying = true;
                const playback = Promise.resolve().then(function () {
                    if ((ctx.feedbackQueueVersion || 0) === sequenceVersion) {
                        return feedbackAudio.play();
                    }
                });
                const finished = waitForFeedbackAudioToFinish(ctx, feedbackAudio, sequenceVersion, playback, feedbackDurationMs);
                return finished.finally(function () {
                    if ((ctx.feedbackQueueVersion || 0) === sequenceVersion) {
                        ctx.feedbackPlaying = false;
                    }
                });
            });
        }).catch(function () {});

        return ctx.feedbackQueue;
    }

    function playFeedbackSound(ctx, type) {
        const soundType = (type === 'correct') ? 'correct' : 'wrong';
        const sources = getFeedbackAudioSources(ctx, soundType);
        const cacheKey = getFeedbackAudioCacheKey(ctx, soundType);
        if (!sources.length) {
            return waitForFeedbackQueue(ctx);
        }

        return playQueuedAudioSources(ctx, sources, {
            cacheKey: cacheKey,
            volume: getFeedbackAudioVolume(ctx, soundType),
            pausePrompt: true
        });
    }

    function schedulePromptAutoReplay(ctx, run, source, requestId) {
        const promptDurationMs = Math.max(0, toInt(run && run.prompt && run.prompt.audioDurationMs) || getLoadedAudioDurationMs(ctx, source));
        const replayDelayMs = Math.max(0, toInt(run && run.prompt && run.prompt.autoReplayDelayMs));
        if (promptDurationMs <= 0 || replayDelayMs <= 0) {
            return;
        }

        clearPromptAudioTimer(ctx);
        ctx.promptAudioTimer = root.setTimeout(function () {
            ctx.promptAudioTimer = 0;
            if ((ctx.promptPlaybackRequestId || 0) !== requestId) {
                return;
            }
            if (!ctx.run || ctx.run !== run || run.paused || run.ended || !run.prompt || run.prompt.resolved) {
                return;
            }
            if (String(run.prompt.audioUrl || '') !== source) {
                return;
            }

            playPromptAudio(ctx, {
                allowAutoReplay: false
            });
        }, replayDelayMs);
    }

    // A tap is accepted during either clip. The next prompt waits for both clips AND the tap.
    // A manual replay or resume starts a fresh pair and invalidates all prior callbacks.
    function playLearningIntroduction(ctx, run, prompt) {
        cancelQueuedPromptPlayback(ctx);
        const audio = ensurePromptAudio(ctx);
        prompt.introHeard = false;
        let timer, clip = 0;
        const current = () => ctx.run === run && !run.ended && !run.paused && run.prompt === prompt
            && !prompt.resolved && ctx.cancelLearningClip === cancel;
        function cancel() {
            root.clearTimeout(timer);
            audio.removeEventListener('ended', ended);
            audio.removeEventListener('error', failed);
            if (ctx.cancelLearningClip === cancel) ctx.cancelLearningClip = null;
        }
        function failed() {
            if (current()) pauseRun(ctx, {reason: PAUSE_REASON_AUDIO});
        }
        function ended() {
            if (!current()) return;
            root.clearTimeout(timer);
            if (clip === 0) {
                clip++;
                timer = root.setTimeout(play, 210);
            } else {
                cancel();
                prompt.introHeard = true;
                finishIntroduction(ctx, run);
            }
        }
        function play() {
            if (!current()) return Promise.resolve(false);
            const word = prompt.learningTurn.word;
            const source = clip ? word.introductionUrl : word.isolationUrl;
            timer = root.setTimeout(failed, getAssetPreloadTimeoutMs(ctx));
            return playPromptAudio(ctx, {learningClip: source}).then(started => {
                if (started && current()) {
                    root.clearTimeout(timer);
                    const duration = Math.max(getLoadedAudioDurationMs(ctx, source), (Number(audio.duration) || 0) * 1000);
                    timer = root.setTimeout(failed, Math.max(12000, duration + 4000));
                }
                return started;
            });
        }
        ctx.cancelLearningClip = cancel;
        audio.addEventListener('ended', ended);
        audio.addEventListener('error', failed);
        return play();
    }

    function playPromptAudio(ctx, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const run = ctx.run;
        if (!run || run.paused || !run.prompt || !run.prompt.target) {
            return Promise.resolve(false);
        }

        const prompt = run.prompt;
        if (prompt.learningTurn?.kind === 'intro' && !opts.learningClip) {
            return playLearningIntroduction(ctx, run, prompt);
        }
        const source = String(opts.learningClip || prompt.audioUrl || '');
        if (!source) {
            return Promise.resolve(false);
        }

        const requestId = toInt(ctx.promptPlaybackRequestId) + 1;
        ctx.promptPlaybackRequestId = requestId;
        clearPromptAudioTimer(ctx);
        const current = () => ctx.promptPlaybackRequestId === requestId && ctx.run === run
            && !run.ended && !run.paused && run.prompt === prompt && !prompt.resolved;

        // Preloading uses a different player. The actual play() request may
        // stall even after a successful preload, including on a manual retry.
        if (prompt.waitingForAudio) {
            ctx.promptAudioTimer = root.setTimeout(() => {
                if (current()) pauseRun(ctx, { reason: PAUSE_REASON_AUDIO });
            }, getAssetPreloadTimeoutMs(ctx));
        }

        const playbackGate = opts.ignoreFeedbackQueue ? Promise.resolve() : waitForFeedbackQueue(ctx);
        return playbackGate.then(function () {
            if (!current()) return false;

            const promptAudio = ensurePromptAudio(ctx);

            try {
                promptAudio.pause();
            } catch (_) { /* no-op */ }

            try {
                promptAudio.currentTime = 0;
            } catch (_) { /* no-op */ }

            const gameConfig = getGameConfig(ctx, run);
            promptAudio.volume = clamp(Number(gameConfig && gameConfig.promptAudioVolume) || 1, 0.05, 1);
            if (promptAudio.src !== source) {
                promptAudio.src = source;
            }

            updateReplayAudioUi(ctx, false);
            return Promise.resolve(promptAudio.play());
        }).then(function () {
            if (!current()) return false;
            if (prompt.waitingForAudio) {
                clearPromptAudioTimer(ctx);
                if (ctx.pageHidden || root.document?.visibilityState === 'hidden') {
                    pauseRun(ctx, { reason: PAUSE_REASON_AUDIO });
                    return false;
                }
                prompt.waitingForAudio = false;
                run.lastFrameAt = 0;
                const startedAt = currentTimestamp();
                for (const card of run.cards) {
                    if (isActivePromptCard(run, card)) card.entryStartedAt = startedAt;
                }
                if ((isBubblePopRun(ctx, run) || run.bubbleCycle) && !prompt.learningTurn) {
                    rememberBubblePrompt(ctx, prompt.target.id);
                }
                if (ctx.overlayMode === 'loading') hideOverlay(ctx);
                requestRunFrame(ctx, run);
                if (!prompt.learningTurn && !run.coach?.nearing()) queueNextPreparedPrompt(ctx, run);
            }
            updateReplayAudioUi(ctx, true);
            if (opts.allowAutoReplay) {
                schedulePromptAutoReplay(ctx, run, source, requestId);
            }
            return true;
        }).catch(function () {
            if (!current()) return false;
            updateReplayAudioUi(ctx, false);
            // A direct link may have no user gesture. Never charge a life or
            // count a missed answer for a prompt the learner could not hear.
            if (isBubblePopRun(ctx, run) || isSpaceShooterRun(ctx, run)) {
                pauseRun(ctx, {reason: PAUSE_REASON_AUDIO});
            }
            return false;
        });
    }

    function updateHud(ctx) {
        const run = ctx.run;
        if (!run) {
            return;
        }
        ctx.$coins.text(String(run.coins));
        ctx.$lives.text(String(run.lives));
    }

    function updatePauseUi(ctx) {
        const run = ctx.run;
        const isPaused = !!(run && run.paused);
        const pauseLabel = String(gameText(ctx, 'gamesPauseRun'));
        const resumeLabel = String(gameText(ctx, 'gamesResumeRun'));

        if (ctx.$pauseButton && ctx.$pauseButton.length) {
            ctx.$pauseButton
                .toggleClass('is-paused', isPaused)
                .attr('aria-label', isPaused ? resumeLabel : pauseLabel);
        }
        if (ctx.$pauseIcon && ctx.$pauseIcon.length) {
            ctx.$pauseIcon.html(isPaused ? '&#9654;' : '&#10074;&#10074;');
        }
    }

    function setGameGuardPageClass(enabled) {
        if (!root.document) {
            return;
        }

        const method = enabled ? 'add' : 'remove';
        const html = root.document.documentElement;
        const body = root.document.body;

        if (html && html.classList) {
            html.classList[method]('ll-tools-wordset-game-guard-active');
        }
        if (body && body.classList) {
            body.classList[method]('ll-tools-wordset-game-guard-active');
        }
    }

    function clearGamePopstateSuppression() {
        if (gameInteractionGuard.suppressResetTimer) {
            root.clearTimeout(gameInteractionGuard.suppressResetTimer);
            gameInteractionGuard.suppressResetTimer = null;
        }
        gameInteractionGuard.suppressNextPopstate = false;
    }

    function scheduleGamePopstateSuppressionReset() {
        if (gameInteractionGuard.suppressResetTimer) {
            root.clearTimeout(gameInteractionGuard.suppressResetTimer);
        }
        gameInteractionGuard.suppressResetTimer = root.setTimeout(function () {
            gameInteractionGuard.suppressResetTimer = null;
            gameInteractionGuard.suppressNextPopstate = false;
        }, 600);
    }

    function pushGameHistoryState() {
        if (!root.history || typeof root.history.pushState !== 'function') {
            return false;
        }

        gameInteractionGuard.historyToken += 1;

        try {
            const currentState = (root.history.state && typeof root.history.state === 'object')
                ? Object.assign({}, root.history.state)
                : {};
            currentState.llWordsetGameGuard = gameInteractionGuard.historyToken;
            root.history.pushState(currentState, root.document ? root.document.title : '', root.location.href);
            gameInteractionGuard.historyActive = true;
            return true;
        } catch (_) {
            return false;
        }
    }

    function consumeGameHistoryState() {
        if (!gameInteractionGuard.historyActive || !root.history || typeof root.history.back !== 'function') {
            gameInteractionGuard.historyActive = false;
            clearGamePopstateSuppression();
            return false;
        }

        gameInteractionGuard.historyActive = false;
        gameInteractionGuard.suppressNextPopstate = true;
        scheduleGamePopstateSuppressionReset();

        try {
            root.history.back();
            return true;
        } catch (_) {
            clearGamePopstateSuppression();
            return false;
        }
    }

    function getGameGuardViewportScale() {
        if (root.visualViewport && typeof root.visualViewport.scale === 'number' && isFinite(root.visualViewport.scale) && root.visualViewport.scale > 0) {
            return root.visualViewport.scale;
        }

        return 1;
    }

    function gameGuardViewportIsZoomed() {
        return getGameGuardViewportScale() > 1.01;
    }

    function getGameGuardTouchDistance(touches) {
        if (!touches || touches.length < 2) {
            return 0;
        }

        const first = touches[0];
        const second = touches[1];
        const dx = (Number(second.clientX) || 0) - (Number(first.clientX) || 0);
        const dy = (Number(second.clientY) || 0) - (Number(first.clientY) || 0);
        return Math.sqrt((dx * dx) + (dy * dy));
    }

    function resetGameGuardPinchDistance() {
        gameInteractionGuard.pinchDistance = 0;
    }

    function isRunModalVisible(ctx) {
        return !!(ctx && ctx.$runModal && ctx.$runModal.length && !ctx.$runModal.prop('hidden'));
    }

    function isGameGuardActive(ctx) {
        return !!gameInteractionGuard.active && (isRunModalVisible(ctx) || !!ctx?.closePictureGame);
    }

    function activateGameInteractionGuard() {
        if (gameInteractionGuard.active) {
            return;
        }

        gameInteractionGuard.active = true;
        setGameGuardPageClass(true);
        if (!gameInteractionGuard.historyActive && !(api.__ctx && api.__ctx.levelGame)) {
            pushGameHistoryState();
        }
    }

    function deactivateGameInteractionGuard(options) {
        const opts = (options && typeof options === 'object') ? options : {};

        gameInteractionGuard.active = false;
        resetGameGuardPinchDistance();
        setGameGuardPageClass(false);

        if (opts.historyAlreadyHandled) {
            gameInteractionGuard.historyActive = false;
            clearGamePopstateSuppression();
            return;
        }

        consumeGameHistoryState();
    }

    function toggleRunModalPageLock(isLocked) {
        if (!root.document) {
            return;
        }

        const html = root.document.documentElement;
        const body = root.document.body;
        if (html && html.classList) {
            html.classList.toggle('ll-wordset-game-run-modal-open', !!isLocked);
        }
        if (body && body.classList) {
            body.classList.toggle('ll-wordset-game-run-modal-open', !!isLocked);
        }
    }

    // Leave the dismiss backdrop interactive. Only retire the inert attributes
    // we added, including when replay replaces the run without closing it.
    function isolateGameLayer(layer, boundary) {
        const background = [];
        for (let branch = layer; branch && branch !== boundary; branch = branch.parentElement) {
            if (!branch.parentElement) {
                break;
            }
            Array.from(branch.parentElement.children).forEach(function (element) {
                if (element !== branch && !element.matches('[inert], script, style, link, template')) {
                    element.setAttribute('inert', '');
                    background.push(element);
                }
            });
        }
        return background;
    }

    function restoreGameLayer(background) {
        (background || []).forEach(function (element) {
            element.removeAttribute('inert');
        });
    }

    function trapRunTab(ctx, event) {
        const dialog = ctx.$runModalDialog.get(0);
        if (!dialog || event.defaultPrevented) {
            return;
        }
        const layer = ctx.$overlay.is(':visible') ? ctx.$overlay.get(0) : dialog;
        const controls = Array.from(layer.querySelectorAll('button, a[href], [tabindex]')).filter(function (element) {
            return element.tabIndex >= 0 && !element.disabled && !element.closest('[hidden], [inert]')
                && element.getClientRects().length && root.getComputedStyle(element).visibility !== 'hidden';
        });
        const active = root.document.activeElement;
        if (controls.indexOf(active) === -1 || active === controls[event.shiftKey ? 0 : controls.length - 1]) {
            event.preventDefault();
            (controls[event.shiftKey ? controls.length - 1 : 0] || dialog).focus();
        }
    }

    function setRunModalOpen(ctx, isOpen) {
        if (!ctx || !ctx.$runModal || !ctx.$runModal.length) {
            return false;
        }

        const wasOpen = isRunModalVisible(ctx);
        ctx.$runModal.prop('hidden', !isOpen);
        toggleRunModalPageLock(!!isOpen);
        if (isOpen) {
            if (!wasOpen) {
                const card = ctx.catalogCards[ctx.activeGameSlug];
                ctx.runOpener = card && card.$launchButton.get(0);
                ctx.runBackground = isolateGameLayer(ctx.$runModal.get(0), root.document.body);
            }
            // Start on the dialog so Space can fire without activating a button.
            const dialog = ctx.$runModalDialog.attr('tabindex', '-1').get(0);
            if (dialog) {
                dialog.focus({ preventScroll: true });
            }
            root.requestAnimationFrame(function () {
                syncCanvasSize(ctx);
            });
        } else if (wasOpen) {
            restoreGameLayer(ctx.runBackground);
            ctx.runBackground = null;
            if (ctx.runOpener && ctx.runOpener.isConnected) {
                ctx.runOpener.focus({ preventScroll: true });
            }
            ctx.runOpener = null;
        }
        return true;
    }

    function resetRunControls(run) {
        if (!run || !run.controls || typeof run.controls !== 'object') {
            return;
        }
        run.controls.left = false;
        run.controls.right = false;
        run.controls.fire = false;
    }

    function clearControlUi(ctx) {
        ctx.$controls.removeClass('is-active');
    }

    function scrollStageIntoView(ctx) {
        const stage = ctx && ctx.$stage ? ctx.$stage.get(0) : null;
        if (!stage) {
            return;
        }

        if (isRunModalVisible(ctx)) {
            return;
        }

        const performScroll = function () {
            const currentScroll = Number(root.pageYOffset || root.scrollY || 0);
            const targetTop = Math.max(0, Math.round(stage.getBoundingClientRect().top + currentScroll - 16));

            if (typeof root.scrollTo === 'function') {
                try {
                    root.scrollTo({
                        top: targetTop,
                        behavior: 'smooth'
                    });
                    return;
                } catch (_) { /* no-op */ }

                try {
                    root.scrollTo(0, targetTop);
                    return;
                } catch (_) { /* no-op */ }
            }

            if (typeof stage.scrollIntoView === 'function') {
                try {
                    stage.scrollIntoView({
                        block: 'start',
                        inline: 'nearest',
                        behavior: 'smooth'
                    });
                    return;
                } catch (_) { /* no-op */ }

                stage.scrollIntoView(true);
            }
        };

        if (typeof root.requestAnimationFrame === 'function') {
            root.requestAnimationFrame(performScroll);
            return;
        }

        root.setTimeout(performScroll, 0);
    }

    function updateStageGameUi(ctx, slugOrRun) {
        const rawSlug = slugOrRun && typeof slugOrRun === 'object'
            ? slugOrRun.slug
            : slugOrRun;
        const gameSlug = String(rawSlug || '').trim() === ''
            ? ''
            : normalizeGameSlug(rawSlug);
        const isSpeaking = gameSlug === SPEAKING_PRACTICE_GAME_SLUG;
        const isSpeakingStack = gameSlug === SPEAKING_STACK_GAME_SLUG;
        const isBubble = gameSlug === BUBBLE_POP_GAME_SLUG;
        const isLineup = gameSlug === LINEUP_GAME_SLUG;
        const isUnscramble = gameSlug === UNSCRAMBLE_GAME_SLUG;

        if (ctx && ctx.$stage && ctx.$stage.length) {
            ctx.$stage.attr('data-ll-wordset-active-game', gameSlug || '');
        }
        if (ctx && ctx.$hud && ctx.$hud.length) {
            ctx.$hud.prop('hidden', isSpeaking || isLineup || isUnscramble);
        }
        if (ctx && ctx.$controlsWrap && ctx.$controlsWrap.length) {
            ctx.$controlsWrap.prop('hidden', isBubble || isSpeaking || isSpeakingStack || isLineup || isUnscramble);
        }
        if (ctx && ctx.$canvasWrap && ctx.$canvasWrap.length) {
            ctx.$canvasWrap.prop('hidden', isSpeaking);
        }
        if (ctx && ctx.$canvas && ctx.$canvas.length) {
            ctx.$canvas.prop('hidden', isLineup || isUnscramble);
        }
        if (ctx && ctx.$replayAudioButton && ctx.$replayAudioButton.length) {
            ctx.$replayAudioButton.prop('hidden', isSpeaking || isSpeakingStack || isLineup || isUnscramble);
        }
        if (ctx && ctx.$pauseButton && ctx.$pauseButton.length) {
            ctx.$pauseButton.prop('hidden', isSpeaking || isLineup || isUnscramble);
        }
        if (ctx && ctx.$coins && ctx.$coins.length) {
            ctx.$coins.closest('.ll-wordset-game-stage__stat').prop('hidden', isSpeaking || isSpeakingStack || isLineup || isUnscramble);
        }
        if (ctx && ctx.$lives && ctx.$lives.length) {
            ctx.$lives.closest('.ll-wordset-game-stage__stat').prop('hidden', isSpeaking || isSpeakingStack || isLineup || isUnscramble);
        }
        if (ctx && ctx.$speakingStage && ctx.$speakingStage.length) {
            ctx.$speakingStage.prop('hidden', !isSpeaking);
        }
        if (ctx && ctx.$speakingStackStage && ctx.$speakingStackStage.length) {
            ctx.$speakingStackStage.prop('hidden', !isSpeakingStack);
        }
        if (ctx && ctx.$lineupStage && ctx.$lineupStage.length) {
            ctx.$lineupStage.prop('hidden', !(isLineup || isUnscramble));
            ctx.$lineupStage.attr('data-lineup-mode', isUnscramble ? 'unscramble' : (isLineup ? 'line-up' : ''));
        }
        if (ctx && ctx.canvas && typeof ctx.canvas.setAttribute === 'function') {
            ctx.canvas.setAttribute('aria-label', gameSlug ? getBoardLabel(ctx, gameSlug) : String(gameText(ctx, 'gamesBoardLabelDefault')));
        }
    }

    function resetGamesSurface(ctx, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        if (ctx.closePictureGame) {
            const close = ctx.closePictureGame;
            ctx.closePictureGame = null;
            close();
        }
        const shortcut = ctx.directPictureGame && CHILD_PICTURE_GAMES.includes(ctx.activeGameSlug)
            ? ctx.$page.find('[data-ll-young-' + ctx.activeGameSlug + ']').get(0) : null;
        if (!opts.keepModalOpen) {
            clearPendingLaunch(ctx);
        }
        stopRun(ctx, { flush: true });
        hideOverlay(ctx);
        ctx.activeGameSlug = '';
        updateStageGameUi(ctx, '');
        ctx.$stage.removeAttr('data-ll-wordset-game-preparing').prop('hidden', true);
        if (!opts.keepModalOpen) {
            setRunModalOpen(ctx, false);
            shortcut?.focus({preventScroll: true});
            deactivateGameInteractionGuard({
                historyAlreadyHandled: !!opts.historyAlreadyHandled
            });
        }
    }

    function setControlState(ctx, control, isActive) {
        const run = ctx.run;
        if (!run || run.paused || (isActive && run.prompt?.waitingForAudio)
            || !run.controls || !Object.prototype.hasOwnProperty.call(run.controls, control)) {
            return;
        }
        if (isBubblePopRun(ctx, run) || isSpeakingStackRun(ctx, run)) {
            return;
        }
        run.controls[control] = !!isActive;
        ctx.$controls.filter('[data-ll-wordset-game-control="' + control + '"]').toggleClass('is-active', !!isActive);
    }

    function clearPromptTimer(run, preserveRemaining) {
        if (!run) {
            return;
        }

        if (run.promptTimer) {
            root.clearTimeout(run.promptTimer);
            run.promptTimer = 0;
        }

        if (preserveRemaining) {
            run.promptTimerRemainingMs = Math.max(
                0,
                run.promptTimerReadyAt > 0 ? run.promptTimerReadyAt - currentTimestamp() : run.promptTimerRemainingMs || 0
            );
            run.promptTimerReadyAt = 0;
            return;
        }

        run.promptTimerReadyAt = 0;
        run.promptTimerRemainingMs = 0;
    }

    function schedulePrompt(ctx, delayMs) {
        const run = ctx.run;
        if (!run) {
            return;
        }

        clearPromptTimer(run, false);
        run.promptTimerRemainingMs = Math.max(0, delayMs || 0);
        run.promptTimerReadyAt = currentTimestamp() + run.promptTimerRemainingMs;
        run.promptTimer = root.setTimeout(function () {
            run.promptTimer = 0;
            run.promptTimerReadyAt = 0;
            run.promptTimerRemainingMs = 0;
            startNextPrompt(ctx);
        }, run.promptTimerRemainingMs);
    }

    function selectNextTarget(ctx, run) {
        if (!run.promptDeck.length && !run.bubbleCycle) {
            run.promptDeck = isBubblePopRun(ctx, run)
                ? selectBubbleRoundTargets(ctx, run.playableTargets)
                : shuffle(run.playableTargets).sort(byGamePriority);
        }
        while (run.promptDeck.length) {
            const candidate = run.promptDeck.shift();
            if (candidate) {
                return candidate;
            }
        }
        return null;
    }

    function refreshRunPlayableTargets(ctx, run) {
        if (!run) {
            return;
        }
        const { playableTargets: eligible, requireCategoryPair } = getPictureTargetPlan(run.slug, run.words, run.cardCount, run.bubbleCycle);
        run.requireCategoryPair = requireCategoryPair;
        run.playableTargets = run.bubbleCycle ? eligible : (isBubblePopRun(ctx, run)
            ? selectBubbleRoundTargets(ctx, eligible, run.totalRounds)
            : selectGameWords(run.slug, eligible, run.totalRounds || eligible.length));
        const playableLookup = {};
        run.playableTargets.forEach(function (word) {
            const wordId = toInt(word && word.id);
            if (wordId) {
                playableLookup[wordId] = true;
            }
        });
        run.promptDeck = run.promptDeck.filter(function (word) {
            return !!playableLookup[toInt(word && word.id)];
        });
        if (run.nextPreparedPrompt && !playableLookup[toInt(run.nextPreparedPrompt.target && run.nextPreparedPrompt.target.id)]) {
            run.nextPreparedPrompt = null;
        }
    }

    function buildPromptCandidate(ctx, run, targetWord) {
        const promptId = run.promptIdCounter + 1;
        const tryRecording = (audio, pool, mode) => {
            const cards = buildPromptCards(ctx, run, targetWord, pool, promptId, mode, audio.recordingType);
            return cards ? {
                target: targetWord, promptId, audioUrl: audio.url, recordingType: audio.recordingType,
                cards, distractorMode: mode
            } : null;
        };
        const fallback = [];
        for (const type of shuffle(getGamePromptRecordingTypes(targetWord))) {
            const audio = selectPromptAudio(targetWord, [type]);
            if (!audio.url) continue;
            const pool = getPromptOptionPool(targetWord, run.words, audio);
            const mode = selectDistractorStrategy(run, targetWord, pool, audio.recordingType);
            const candidate = tryRecording(audio, pool, mode);
            if (candidate) return candidate;
            if (run.bubbleCycle) fallback.push({ audio, pool });
        }
        // A word without a compatible category pair can still appear once with other safe choices.
        for (const { audio, pool } of fallback) {
            const candidate = tryRecording(audio, pool, 'same-category') || tryRecording(audio, pool, 'mixed');
            if (candidate) return candidate;
        }
        return null;
    }

    function preloadPromptCandidate(ctx, candidate) {
        if (!candidate || !candidate.target || !candidate.audioUrl) {
            return Promise.resolve({
                ready: false,
                failedWordIds: [],
                failedAudio: false
            });
        }

        const imageWords = candidate.cards.map(function (card) {
            return card.word;
        });

        return Promise.all([
            ensureAudioLoaded(ctx, candidate.audioUrl),
            Promise.all(imageWords.map(function (word) {
                return ensureWordImageLoaded(ctx, word).then(function (loaded) {
                    return {
                        wordId: toInt(word && word.id),
                        loaded: !!loaded
                    };
                });
            }))
        ]).then(function (results) {
            const audioReady = !!results[0];
            const imageResults = Array.isArray(results[1]) ? results[1] : [];
            const failedWordIds = imageResults.filter(function (entry) {
                return !entry.loaded && entry.wordId > 0;
            }).map(function (entry) {
                return entry.wordId;
            });

            return {
                ready: audioReady && failedWordIds.length === 0,
                failedWordIds: failedWordIds,
                failedAudio: !audioReady
            };
        });
    }

    function installBubbleCycleBatch(ctx, run, entry) {
        let cycle = getBubbleCycle(ctx);
        let exclusions = getBubbleCycleExclusions(cycle);
        const fresh = entry.playableTargets.filter(word => !exclusions.has(word.id));
        if (entry.bubble_cycle_remaining === 0 && !fresh.length) {
            // A refill after missing media can discover an earlier end. Only
            // an explicit new game may reset the cycle and start repeating.
            if (run.prompt) {
                run.poolComplete = true;
                run.promptDeck = [];
                return;
            }
            const last = cycle.shown[0];
            cycle = { shown: [], unavailable: [] };
            saveBubbleCycle(ctx, cycle);
            exclusions = getBubbleCycleExclusions(cycle);
            run.bubblePreviousCycleLast = last;
        }
        // A word that can't be prompted may still be a valid picture choice.
        run.words = entry.words.filter(word => ctx.imageCache[word.image]?.status !== 'error');
        run.coach?.exclude(run.words.map(word => word.id));
        pruneGamePreloads(ctx, run);
        const plan = run.words.length === entry.words.length ? entry
            : getPictureTargetPlan(run.slug, run.words, run.cardCount, true);
        run.playableTargets = plan.playableTargets;
        run.requireCategoryPair = plan.requireCategoryPair;
        const playable = new Set(run.playableTargets.map(word => word.id));
        const candidates = entry.bubble_cycle_candidate_ids || entry.words.map(word => word.id);
        skipUnavailableBubbleWords(ctx, uniqueIntList(candidates).filter(id => !exclusions.has(id) && !playable.has(id)));
        run.promptDeck = shuffle(run.playableTargets.filter(word => !exclusions.has(word.id))).sort(byGamePriority);
        if (run.promptDeck.length > 1 && run.promptDeck[0].id === run.bubblePreviousCycleLast) {
            run.promptDeck.push(run.promptDeck.shift());
        }
        run.bubblePreviousCycleLast = 0;
    }

    async function prepareBubbleCycleCandidate(ctx, run) {
        for (let attempt = 0; attempt <= BUBBLE_CYCLE_FETCH_LIMIT; attempt += 1) {
            if (ctx.run !== run || run.ended) return null;
            if (run.promptDeck.length) {
                const candidate = await preparePromptFromDeck(ctx, run);
                if (candidate) return candidate;
            }
            if (ctx.run !== run || run.ended) return null;
            if (attempt === BUBBLE_CYCLE_FETCH_LIMIT) break;
            if (!run.prompt || (run.prompt.resolved && run.awaitingPrompt && !run.paused)) {
                showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', { mode: 'loading', primaryLabel: '' });
            }
            const launch = { request: null };
            run.bubbleBatchLaunch = launch;
            try {
                const entry = await fetchLaunchEntry(ctx, run.slug, launch, true);
                if (ctx.run !== run || run.ended) return null;
                if (!hasBubbleCycle(entry)) break;
                installBubbleCycleBatch(ctx, run, entry);
                if (run.poolComplete) return { poolComplete: true };
            } finally {
                if (run.bubbleBatchLaunch === launch) run.bubbleBatchLaunch = null;
            }
        }
        throw new Error('bubble_cycle_refill_failed');
    }

    async function prepareLearningTurn(ctx, run, turn) {
        const target = normalizeWord(turn.word, ctx);
        const audio = {url: turn.word.isolationUrl, recordingType: 'isolation'};
        const pool = getPromptOptionPool(target, run.words, audio);
        // Check all four slots before teaching a word so it can reach its final challenge.
        const selection = selectCompatiblePromptWords(target, pool, 4, 'same-category', 'isolation');
        if (!selection) return null;
        const promptId = run.promptIdCounter + 1;
        const cards = shuffle(selection.slice(0, turn.choices)).map((word, index) =>
            createCard(run, word, index, word.id === target.id, 0, promptId));
        const candidate = {target, promptId, audioUrl: audio.url, recordingType: audio.recordingType,
            cards, distractorMode: 'same-category', learningTurn: turn};
        const [assets, introReady] = await Promise.all([
            preloadPromptCandidate(ctx, candidate),
            turn.kind === 'intro' ? ensureAudioLoaded(ctx, turn.word.introductionUrl) : true
        ]);
        return assets.ready && introReady ? candidate : null;
    }

    async function preparePromptCandidate(ctx, run) {
        const turn = run.coach?.due();
        if (turn) {
            const candidate = await prepareLearningTurn(ctx, run, turn).catch(() => null);
            if (ctx.run !== run || run.ended) return null;
            if (candidate) return candidate;
            run.coach.skip(turn);
        }
        return run.bubbleCycle ? prepareBubbleCycleCandidate(ctx, run) : preparePromptFromDeck(ctx, run);
    }

    async function preparePromptFromDeck(ctx, run) {
        const maxAttempts = Math.max(1, run.playableTargets.length);
        for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
            if (ctx.run !== run || run.ended) return null;
            const target = selectNextTarget(ctx, run);
            if (!target) return null;
            const candidate = buildPromptCandidate(ctx, run, target);
            if (!candidate) {
                if (run.bubbleCycle) skipUnavailableBubbleWords(ctx, [target.id]);
                continue;
            }

            const preload = await preloadPromptCandidate(ctx, candidate);
            // A late media error from a dismissed run must not change the
            // learner's persistent cycle or exclude a word on the next run.
            if (ctx.run !== run || run.ended) return null;
            if (preload.ready) return candidate;

            const failed = preload.failedAudio ? preload.failedWordIds.concat(target.id) : preload.failedWordIds;
            if (run.bubbleCycle) skipUnavailableBubbleWords(ctx, failed);
            // Audio-only failures can still supply picture choices in a cycle.
            const remove = new Set(run.bubbleCycle ? preload.failedWordIds : failed);
            if (remove.size) {
                run.words = run.words.filter(word => !remove.has(word.id));
                refreshRunPlayableTargets(ctx, run);
            }
        }
        return null;
    }

    function queueNextPreparedPrompt(ctx, run) {
        if (!run || run.ended || run.nextPreparedPrompt || run.nextPromptPromise
            || run.promptsResolved + 1 >= run.totalRounds) {
            return null;
        }

        run.nextPromptPromise = preparePromptCandidate(ctx, run).then(function (candidate) {
            if (!ctx.run || ctx.run !== run || run.ended) {
                return null;
            }
            run.nextPreparedPrompt = candidate;
            return candidate;
        }).catch(function () {
            // A failed prefetch is retried when the next prompt is actually requested.
            return null;
        }).finally(function () {
            if (ctx.run === run) {
                run.nextPromptPromise = null;
            }
        });

        return run.nextPromptPromise;
    }

    function applyPreparedPrompt(ctx, run, candidate) {
        if (!run || !candidate || !candidate.target) {
            return false;
        }

        const gameConfig = getGameConfig(ctx, run);
        const isBubbleGame = isBubblePopRun(ctx, run);
        const learningTurn = candidate.learningTurn;
        if (learningTurn || run.practiceChoices) {
            run.cards = [];
            run.bullets = [];
            resetRunControls(run);
            clearControlUi(ctx);
        }
        configurePracticeLayout(ctx, run, learningTurn ? candidate.cards.length : 0);
        candidate.cards.forEach(function (card) {
            applyCardDimensions(ctx, run, card);
        });
        if (isBubbleGame) {
            placeBubblePromptCards(run, candidate.cards);
        } else {
            assignPromptCardDepths(candidate.cards);
        }
        const targetCard = candidate.cards.find(function (card) {
            return !!card && card.isTarget;
        });
        const promptDurationMs = getLoadedAudioDurationMs(ctx, candidate.audioUrl);
        const safeLineRatio = clamp(Number(gameConfig && gameConfig.audioSafeLineRatio) || 0.6, 0.35, 0.7);
        const safeLineBufferMs = Math.max(0, toInt(gameConfig && gameConfig.audioSafeLineBufferMs) || 180);
        let promptCardSpeed = run.cardSpeed;
        const bubbleEntryRevealMs = isBubbleGame
            ? Math.max(220, toInt(gameConfig && gameConfig.cardEntryRevealMs) || 520)
            : 0;
        const bubbleRoundTimeMs = isBubbleGame
            ? Math.max(bubbleEntryRevealMs, promptDurationMs) + getBubbleAnswerWindowMs(run)
            : 0;
        const bubbleTravelTimeMs = bubbleRoundTimeMs - bubbleEntryRevealMs;
        const targetRevealMs = targetCard
            ? (isBubbleGame ? bubbleEntryRevealMs : getCardEntryRevealMs(ctx, targetCard))
            : 0;
        const targetVisibleY = targetCard ? getCardEntryVisibleY(ctx, run, targetCard) : 0;

        if (!isBubbleGame && targetCard && promptDurationMs > 0) {
            const distanceToSafeLine = Math.max(1, getSpaceShooterSafeLineY(run, targetCard, safeLineRatio) - targetVisibleY);
            const minTravelSeconds = Math.max(0.1, ((promptDurationMs + safeLineBufferMs - targetRevealMs) / 1000));
            const maxSafeSpeed = distanceToSafeLine / minTravelSeconds;
            if (isFinite(maxSafeSpeed) && maxSafeSpeed > 0) {
                promptCardSpeed = Math.min(run.cardSpeed, maxSafeSpeed);
            }
        }

        const promptStartedAt = currentTimestamp();
        candidate.cards.forEach(function (card) {
            const entryRevealMs = isBubbleGame ? bubbleEntryRevealMs : getCardEntryRevealMs(ctx, card);
            const entryVisibleY = getCardEntryVisibleY(ctx, run, card);
            const hiddenDistance = Math.max(card.height * 0.9, promptCardSpeed * (entryRevealMs / 1000));
            const availableTravelSeconds = Math.max(0.1, ((promptDurationMs + safeLineBufferMs - entryRevealMs) / 1000));
            const maxSafeSpeed = isBubbleGame ? Infinity
                : Math.max(1, getSpaceShooterSafeLineY(run, card, safeLineRatio) - entryVisibleY) / availableTravelSeconds;
            const variedCardSpeed = promptCardSpeed * Math.max(0.86, Number(card.fallSpeedFactor) || 1);
            card.entryRevealMs = entryRevealMs;
            card.entryStartedAt = promptStartedAt;
            if (!isBubbleGame) {
                card.entryVisibleX = laneCenterX(run, card.laneIndex);
            }
            card.entryStartX = card.entryVisibleX;
            if (!isBubbleGame) card.entryStartY = entryVisibleY - hiddenDistance;
            card.entryVisibleY = entryVisibleY;
            if (isBubbleGame) {
                card.bubbleBaseX = card.entryVisibleX;
                card.bubbleBaseY = card.entryVisibleY;
                card.x = card.entryStartX;
            }
            card.y = card.entryStartY;
            card.speed = isBubbleGame
                ? (getBubbleTravelDistance(run, card) * 1000) / bubbleTravelTimeMs
                : Math.min(variedCardSpeed, maxSafeSpeed);
        });
        const replayTiming = getPromptAutoReplayTiming(ctx, run, promptDurationMs, targetCard);

        run.useSameCategoryDistractorsNext = candidate.distractorMode !== 'same-category';
        run.promptIdCounter = candidate.promptId;
        run.prompt = {
            target: candidate.target,
            learningTurn,
            practiceStars: learningTurn ? Math.max(0, learningTurn.step - 1) : undefined,
            promptId: candidate.promptId,
            flight: isSpaceShooterRun(ctx, run) && run.practiceChoices !== 1 && root.LLToolsSpaceFlight?.render
                ? { age: 0, progress: 0 } : null,
            waitingForAudio: true,
            audioUrl: candidate.audioUrl,
            recordingType: candidate.recordingType,
            distractorMode: String(candidate.distractorMode || 'mixed'),
            cardSpeed: promptCardSpeed,
            audioDurationMs: promptDurationMs,
            autoReplayDelayMs: replayTiming.delayMs,
            autoReplayBaseDelayMs: replayTiming.baseDelayMs,
            safeLineCrossDelayMs: replayTiming.safeLineCrossDelayMs,
            autoReplaySafeLineGated: replayTiming.gatedBySafeLine,
            gameSlug: normalizeGameSlug(run.slug),
            hadWrongBefore: false,
            wrongCount: 0,
            wrongHitRecoveryUntil: 0,
            lifePenaltyApplied: false,
            exposureTracked: false,
            hadUserActivity: false,
            activityFinalized: false,
            resolved: false
        };
        if (isBubbleGame) {
            run.prompt.bubbleRoundTimeMs = bubbleRoundTimeMs;
            run.prompt.bubbleTravelTimeMs = bubbleTravelTimeMs;
            run.prompt.bubbleTimeRemainingMs = bubbleRoundTimeMs;
        }
        // Keep exit animations during the transition, then show only the new bubble choices.
        run.cards = isBubbleGame ? candidate.cards : run.cards.concat(candidate.cards);
        if (!isBubbleGame && learningTurn?.kind === 'intro') centerPracticeIntro(run, targetCard);
        if (isBubbleGame) {
            refreshBubblePromptCardPositions(run, promptStartedAt);
        }
        playPromptAudio(ctx, {
            allowAutoReplay: true
        });
        return true;
    }

    function activePromptId(run) {
        return toInt(run && run.prompt && run.prompt.promptId);
    }

    function isWrongHitRecoveryActive(run, now) {
        return !!(
            run
            && run.prompt
            && !run.prompt.resolved
            && Number(run.prompt.wrongHitRecoveryUntil || 0) > Number(now || 0)
        );
    }

    function isActivePromptCard(run, card) {
        return !!card && activePromptId(run) > 0 && toInt(card.promptId) === activePromptId(run);
    }

    function startNextPrompt(ctx) {
        const run = ctx.run;
        if (!run || run.ended || run.awaitingPrompt) {
            return;
        }
        // Cached audio can finish before the last picture leaves the canvas.
        // Let the same animation loop clear it, even across pause and resume.
        if (isBubblePopRun(ctx, run) && run.prompt?.resolved && run.cards.some(card =>
            (card.resolvedFalling || card.exploding) && card.y - getBubbleRadius(card) < run.height)) {
            run.bubbleWaitingForExit = true;
            requestRunFrame(ctx, run);
            return;
        }
        if (runReachedGoal(run)) {
            endRun(ctx, 'win');
            return;
        }

        run.awaitingPrompt = true;
        run.readyWhenVisible = false;
        removeResolvedObjects(run, currentTimestamp());
        if (run.bubbleCycle && run.bubbleBatchLaunch && !run.paused) {
            showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', { mode: 'loading', primaryLabel: '' });
        }
        const preparedPromptPromise = run.nextPreparedPrompt
            ? Promise.resolve(run.nextPreparedPrompt)
            : (run.nextPromptPromise || preparePromptCandidate(ctx, run));

        preparedPromptPromise.then(function (candidate) {
            if (!ctx.run || ctx.run !== run || run.ended) {
                return;
            }

            const hidden = ctx.pageHidden || root.document?.visibilityState === 'hidden';
            if (run.paused || (candidate && hidden)) {
                run.nextPreparedPrompt = candidate;
                run.awaitingPrompt = false;
                run.readyWhenVisible = !run.paused;
                return;
            }
            run.awaitingPrompt = false;
            run.nextPreparedPrompt = null;
            if (run.bubbleCycle && candidate?.poolComplete) {
                run.totalRounds = run.promptsResolved;
                run.finishesPool = true;
                endRun(ctx, 'win');
            } else if (!applyPreparedPrompt(ctx, run, candidate)) showPromptFailure(ctx, run);
        }).catch(function () {
            if (!ctx.run || ctx.run !== run) {
                return;
            }
            run.awaitingPrompt = false;
            run.nextPreparedPrompt = null;
            if (!run.paused) showPromptFailure(ctx, run);
        });
    }

    function showPromptFailure(ctx, run) {
        if (ctx.run !== run || run.ended) return;
        if (!run.bubbleCycle) {
            if (!run.prompt) showLaunchError(ctx, run.slug);
            else endRun(ctx);
            return;
        }
        showOverlay(ctx, String(gameText(ctx, 'gamesLoadError')), '', {
            mode: 'bubble-batch-error', primaryLabel: String(gameText(ctx, 'gamesRetry'))
        });
        ctx.$overlayPrimary.trigger('focus');
    }

    function currentTimestamp() {
        return (root.performance && typeof root.performance.now === 'function') ? root.performance.now() : Date.now();
    }

    function getWrongHitRecoveryMs(ctx) {
        const gameConfig = getGameConfig(ctx, ctx && ctx.run);
        const fireIntervalMs = Math.max(80, toInt(gameConfig && gameConfig.fireIntervalMs) || 165);
        return Math.max(180, fireIntervalMs + 40);
    }

    function getRunEventSource(run) {
        return normalizeGameSlug(run && run.slug) === BUBBLE_POP_GAME_SLUG
            ? 'bubble_pop'
            : 'space_shooter';
    }

    function markRunActivity(ctx) {
        const run = ctx && ctx.run;
        if (!run || run.paused || run.ended || !run.prompt || run.prompt.resolved || run.prompt.waitingForAudio) {
            return false;
        }

        run.prompt.hadUserActivity = true;
        return true;
    }

    function applyPromptLifePenalty(run, penalty) {
        const normalizedPenalty = Math.max(0, toInt(penalty) || 0);
        if (!run || !run.prompt || run.prompt.resolved || run.prompt.lifePenaltyApplied || normalizedPenalty <= 0) {
            return false;
        }

        run.lives = Math.max(0, run.lives - normalizedPenalty);
        run.prompt.lifePenaltyApplied = true;
        return true;
    }

    function finalizePromptActivity(run) {
        if (!run || !run.prompt || run.prompt.activityFinalized) {
            return Math.max(0, toInt(run && run.inactiveRounds));
        }

        const hadUserActivity = !!run.prompt.hadUserActivity;
        run.inactiveRounds = hadUserActivity
            ? 0
            : Math.max(0, toInt(run.inactiveRounds)) + 1;
        run.lastResolvedPromptHadUserActivity = hadUserActivity;
        run.prompt.activityFinalized = true;
        return run.inactiveRounds;
    }

    function maybePauseForInactivity(ctx) {
        const run = ctx && ctx.run;
        if (!run || !run.prompt || !run.prompt.resolved || run.ended) {
            return false;
        }

        const inactiveRounds = finalizePromptActivity(run);
        if (run.forgiving || inactiveRounds < INACTIVITY_ROUND_PAUSE_LIMIT) {
            return false;
        }

        pauseRun(ctx, {
            reason: PAUSE_REASON_INACTIVITY,
            resumeAction: RESUME_ACTION_NEXT_PROMPT,
            summary: formatMessage(
                gameText(ctx, 'gamesInactivePauseSummary'),
                [INACTIVITY_ROUND_PAUSE_LIMIT]
            )
        });
        return true;
    }

    function removeResolvedObjects(run, now) {
        run.cards = run.cards.filter(function (card) {
            if (card.resolvedFalling) {
                if (normalizeGameSlug(run && run.slug) === BUBBLE_POP_GAME_SLUG) {
                    const halfWidth = Math.max(1, Number(card.width) || 0) / 2;
                    const halfHeight = Math.max(1, Number(card.height) || 0) / 2;
                    if ((card.x + halfWidth) < 0) {
                        return false;
                    }
                    if ((card.x - halfWidth) > run.width) {
                        return false;
                    }
                    if ((card.y + halfHeight) < 0) {
                        return false;
                    }
                    if ((card.y - halfHeight) > run.height) {
                        return false;
                    }
                } else if ((card.y - (card.height / 2)) > (run.height + card.height)) {
                    return false;
                }
            }
            if (card.exploding && now >= card.removeAt) {
                return false;
            }
            return true;
        });
        run.explosions = run.explosions.filter(function (explosion) {
            return now < (explosion.startedAt + explosion.duration);
        });
    }

    function fireBullet(run) {
        if (normalizeGameSlug(run && run.slug) !== DEFAULT_GAME_SLUG) {
            return;
        }
        run.bullets.push({
            x: run.shipX,
            y: run.metrics.shotOriginY,
            flightId: run.prompt?.flight ? run.prompt.promptId : null,
            radius: 3,
            speed: run.metrics.bulletSpeed
        });
    }

    function getSteadyStateCardSpeed(run, promptsResolved) {
        const resolvedCount = Math.max(0, toInt(promptsResolved));
        const rampTurns = Math.max(1, toInt(run && run.speedRampTurns) || 10);
        const resolvedBeyondRamp = Math.max(0, resolvedCount - rampTurns);
        const isShooter = normalizeGameSlug(run && run.slug) === DEFAULT_GAME_SLUG;
        const speed = clamp(
            86 + (Math.floor(resolvedBeyondRamp / 3) * 10),
            86,
            !isShooter && run.width < 480 ? 148 : 178
        );
        return isShooter
            ? (run.metrics.shotOriginY / SPACE_SHOOTER_FALL_SECONDS) * (speed / 86)
            : speed;
    }

    function getRunCardSpeed(run) {
        const steadyStateSpeed = getSteadyStateCardSpeed(run, run && run.promptsResolved);
        const rampTurns = Math.max(1, toInt(run && run.speedRampTurns) || 10);
        const rampProgress = clamp((run && run.promptsResolved) / rampTurns, 0, 1);
        const introFactor = clamp(Number(run && run.speedRampStartFactor) || 0.5, 0.25, 0.95);
        const introSpeed = steadyStateSpeed * introFactor;

        if (rampProgress >= 1) {
            return steadyStateSpeed;
        }

        return introSpeed + ((steadyStateSpeed - introSpeed) * rampProgress);
    }

    function markPromptResolved(run) {
        if (!run.prompt || run.prompt.resolved) {
            return false;
        }
        run.prompt.resolved = true;
        if (run.prompt.learningTurn) return true;
        run.coach?.normal();
        run.promptsResolved += 1;
        run.cardSpeed = getRunCardSpeed(run);
        return true;
    }

    function setBubbleReleaseOrigin(card) {
        // Release can happen while bubbles are still entering the board.
        card.bubbleBaseX = card.x;
        card.bubbleBaseY = card.y;
        card.entryRevealMs = 0;
    }

    function releaseResolvedPromptCards(run, targetCard) {
        const bubble = normalizeGameSlug(run.slug) === BUBBLE_POP_GAME_SLUG;
        const promptId = activePromptId(run);
        if (bubble && targetCard) applyBubbleBlastImpulse(run, targetCard.x, targetCard.y, getBubbleRadius(targetCard), targetCard);
        run.cards.forEach(function (entry) {
            if (!entry || entry === targetCard || entry.exploding || entry.resolvedFalling || toInt(entry.promptId) !== promptId) return;
            entry.resolvedFalling = true;
            if (!bubble) {
                entry.speed = Math.max(entry.speed * 3.3, run.cardSpeed * 3.6);
                return;
            }

            // Push each intact bubble away from the burst until its trailing
            // rim clears a real edge. Keep the exit time similar on every screen.
            setBubbleReleaseOrigin(entry);
            const radius = getBubbleRadius(entry) + 4;
            let dx = entry.x - (targetCard?.x ?? run.width / 2);
            let dy = entry.y - (targetCard?.y ?? run.height / 2);
            // Split a single file of pictures across opposite edges instead
            // of sending the trailing bubble through the one in front of it.
            if (targetCard && run.metrics.laneCount > 2) {
                const sign = entry.laneIndex % 2 ? -1 : 1;
                if (run.metrics.bubbleLayout.columns === 1) dx += sign * Math.abs(dy) * 0.9;
                if (run.metrics.bubbleLayout.columns === run.metrics.laneCount) dy += sign * Math.abs(dx) * 0.9;
            }
            const length = Math.hypot(dx, dy);
            const vx = length ? dx / length : 0;
            const vy = length ? dy / length : -1;
            const toX = vx < 0 ? entry.x + radius : run.width - entry.x + radius;
            const toY = vy < 0 ? entry.y + radius : run.height - entry.y + radius;
            const distance = Math.min(vx ? toX / Math.abs(vx) : Infinity, vy ? toY / Math.abs(vy) : Infinity);
            const speed = Math.max(380, distance / randomBetween(0.31, 0.39));
            entry.releaseMaxSpeed = speed * 1.4;
            entry.releaseDriftX = vx * speed;
            entry.releaseDriftY = vy * speed;
            entry.bubbleImpulseVelocityX = vx * speed * 0.38;
            entry.bubbleImpulseVelocityY = vy * speed * 0.38;
        });
    }

    function showBubbleBonusLife(ctx, run, card) {
        const stage = ctx.$stage.get(0);
        const canvas = ctx.canvas?.getBoundingClientRect();
        if (!stage?.animate || !canvas?.width || !canvas.height) return Promise.resolve();

        const bounds = stage.getBoundingClientRect();
        const lives = ctx.$lives.get(0);
        const icon = lives?.closest('.ll-wordset-game-stage__stat')?.querySelector('.ll-wordset-game-stage__stat-icon') || lives;
        const target = icon?.getBoundingClientRect();
        const counterVisible = target?.width > 0 && target?.height > 0;
        const reduceMotion = root.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const bubbleX = canvas.left + card.x * canvas.width / run.width;
        const bubbleY = canvas.top + card.y * canvas.height / run.height;
        const toX = counterVisible ? target.left + target.width / 2 : bubbleX;
        const toY = counterVisible ? target.top + target.height / 2 : Math.max(bounds.top + 24, bubbleY - 56);
        const fromX = reduceMotion ? toX : bubbleX;
        const fromY = reduceMotion ? toY : bubbleY;
        const dx = toX - fromX;
        const dy = toY - fromY;

        const heart = stage.ownerDocument.createElement('span');
        heart.className = 'll-wordset-game-stage__bonus-life';
        heart.dataset.llWordsetBonusLife = '';
        heart.setAttribute('aria-hidden', 'true');
        heart.style.left = (fromX - bounds.left - stage.clientLeft) + 'px';
        heart.style.top = (fromY - bounds.top - stage.clientTop) + 'px';
        stage.append(heart);

        const move = (x, y, scale) => 'translate(-50%, -50%) translate(' + x + 'px, ' + y + 'px) scale(' + scale + ')';
        const frames = reduceMotion ? [{ opacity: 0.45 }, { opacity: 1 }, { opacity: 0 }] : [
            { transform: move(0, 0, 0.85), opacity: 1, easing: 'ease-out' },
            { transform: move(dx * 0.35, dy * 0.6, 1.1), offset: 0.47, easing: 'ease-in' },
            { transform: move(dx, dy, 0.64), offset: 0.78 },
            { transform: move(dx, dy, 0.85), opacity: 1, offset: 0.9 },
            { transform: move(dx, dy, 0.68), opacity: 0 }
        ];
        run.bonusLifeEffect?.cancel();
        const effect = heart.animate(frames, { duration: reduceMotion ? 420 : 760, fill: 'both' });
        run.bonusLifeEffect = effect;
        return effect.finished.catch(function () { /* Cancelled by a pause or game exit. */ }).finally(function () {
            heart.remove();
            if (run.bonusLifeEffect === effect) run.bonusLifeEffect = null;
        });
    }

    function firePracticeIntro(ctx, card) {
        const run = ctx.run;
        if (!run || run.prompt?.introTapped || run.bullets.length || card.exploding) return;
        run.shipX = run.width / 2;
        fireBullet(run);
    }

    function finishIntroduction(ctx, run) {
        const prompt = run.prompt;
        if (prompt.resolved || !prompt.introTapped || !prompt.introHeard) return;
        const card = findTargetCard(run);
        run.coach.settle(prompt.learningTurn, true);
        markPromptResolved(run);
        if (card && isBubblePopRun(ctx, run)) {
            popPictureBubble(run, card);
        } else if (card) {
            card.exploding = true;
            card.explosionStyle = 'correct';
            card.explosionDuration = 290;
            card.removeAt = currentTimestamp() + 290;
        }
        schedulePrompt(ctx, 360);
    }

    function handleLearningHit(ctx, run, card) {
        const prompt = run.prompt;
        const intro = prompt.learningTurn.kind === 'intro';
        if (intro && prompt.introTapped) return;
        const bubble = isBubblePopRun(ctx, run);
        if (!bubble || (intro && !prompt.introHeard)) {
            // Acknowledge early taps immediately while the picture stays up
            // for the voice. The full burst follows the second recording.
            spawnExplosion(run, {x: card.x, y: card.y, radius: card.width * .74,
                primaryColor: 'rgba(255,220,112,.96)', secondaryColor: 'rgba(255,255,255,.94)',
                duration: 420, style: bubble ? 'bubble-pop' : 'ring', rayCount: 12});
        }
        if (intro) {
            prompt.introTapped = true;
            run.bullets.length = 0;
            finishIntroduction(ctx, run);
            return;
        }
        const clean = !prompt.hadWrongBefore;
        const {learned} = run.coach.settle(prompt.learningTurn, clean);
        if (clean) prompt.practiceStars++;
        markPromptResolved(run);
        if (bubble) popPictureBubble(run, card);
        else {
            card.exploding = true;
            card.explosionStyle = 'correct';
            card.explosionDuration = 280;
            card.removeAt = currentTimestamp() + 280;
        }
        releaseResolvedPromptCards(run, card);
        playFeedbackSound(ctx, 'correct');
        schedulePrompt(ctx, learned ? 900 : 560);
    }

    function handleCorrectHit(ctx, card) {
        const run = ctx.run;
        if (!run || !run.prompt || run.prompt.resolved) {
            return;
        }
        const gameConfig = getGameConfig(ctx, run);
        const isBubbleGame = isBubblePopRun(ctx, run);
        if (run.prompt.learningTurn) return handleLearningHit(ctx, run, card);
        let feedbackPlayback = playFeedbackSound(ctx, 'correct');

        queueExposureOnce(ctx, run.prompt);
        queueOutcome(ctx, run.prompt, true, !!run.prompt.hadWrongBefore, { event_source: getRunEventSource(run) });

        run.coins += Math.max(1, toInt(gameConfig && gameConfig.correctCoinReward) || 1);
        let bonusLife = false;
        if (!run.prompt.hadWrongBefore) run.firstTry += 1;
        if (isBubbleGame) {
            run.correctAnswers += 1;
            const beyondFirstBonus = run.correctAnswers - BUBBLE_POP_FIRST_BONUS_LIFE;
            if (beyondFirstBonus >= 0 && beyondFirstBonus % BUBBLE_POP_BONUS_LIFE_INTERVAL === 0) {
                run.lives += 1;
                bonusLife = true;
            }
        }
        updateHud(ctx);
        if (isBubbleGame) popPictureBubble(run, card);
        else {
            card.exploding = true;
            card.explosionStyle = 'correct';
            card.explosionDuration = 220;
            card.removeAt = currentTimestamp() + card.explosionDuration;
            spawnExplosion(run, {
                x: card.x, y: card.y, radius: card.width * 0.72,
                primaryColor: 'rgba(16, 185, 129, 0.96)', secondaryColor: 'rgba(103, 232, 249, 0.78)',
                duration: 300, style: 'ring'
            });
        }

        markPromptResolved(run);
        releaseResolvedPromptCards(run, card);
        if (bonusLife) {
            feedbackPlayback = Promise.all([
                showBubbleBonusLife(ctx, run, card),
                playQueuedAudioSources(ctx, gameConfig.bonusLifeAudioSources, {
                    cacheKey: 'bubble-pop-bonus-life',
                    volume: 0.26,
                    skipPreload: true,
                    waitForPlaybackEnd: true
                })
            ]);
        }
        feedbackPlayback.finally(function () {
            if (!ctx.run || ctx.run !== run || run.ended) {
                return;
            }
            if (maybePauseForInactivity(ctx)) {
                return;
            }
            startNextPrompt(ctx);
        });
    }

    function handleWrongHit(ctx, card) {
        const run = ctx.run;
        if (!run || !run.prompt || run.prompt.resolved) {
            return;
        }
        const gameConfig = getGameConfig(ctx, run);
        const isBubbleGame = isBubblePopRun(ctx, run);
        const now = currentTimestamp();
        if (isWrongHitRecoveryActive(run, now)) {
            return;
        }
        const feedbackPlayback = playFeedbackSound(ctx, 'wrong');

        if (!run.prompt.learningTurn) {
            queueExposureOnce(ctx, run.prompt);
            queueOutcome(ctx, run.prompt, false, false, { event_source: getRunEventSource(run), wrong_hit: true });
        }
        run.prompt.hadWrongBefore = true;
        run.prompt.wrongCount += 1;
        run.prompt.wrongHitRecoveryUntil = now + getWrongHitRecoveryMs(ctx);

        if (!run.forgiving && !run.prompt.learningTurn) {
            applyPromptLifePenalty(run, Math.max(1, toInt(gameConfig && gameConfig.wrongHitLifePenalty) || 1));
        }
        if (!run.prompt.learningTurn) run.coins = Math.max(0, run.coins - Math.max(0, toInt(gameConfig && gameConfig.wrongHitCoinPenalty)));
        run.bullets.length = 0;
        run.lastFireAt = now;
        setControlState(ctx, 'fire', false);
        updateHud(ctx);

        if (isBubbleGame) {
            const exitSpeed = Math.max(760, (card.y + getBubbleRadius(card)) / 0.36);
            setBubbleReleaseOrigin(card);
            card.resolvedFalling = true;
            card.releaseMaxSpeed = exitSpeed;
            card.releaseDriftX = 0;
            card.releaseDriftY = -exitSpeed;
            card.bubbleImpulseVelocityX = 0;
            card.bubbleImpulseVelocityY = 0;
        } else {
            card.exploding = true;
            card.explosionStyle = 'dramatic';
            card.explosionDuration = 420;
            card.removeAt = now + card.explosionDuration;
            spawnExplosion(run, {
                x: card.x,
                y: card.y,
                radius: Math.max(card.width, card.height) * 1.12,
                primaryColor: 'rgba(248, 113, 113, 0.98)',
                secondaryColor: 'rgba(251, 191, 36, 0.92)',
                duration: 520,
                style: 'burst',
                rayCount: 18,
                spin: 0.18
            });
            spawnExplosion(run, {
                x: card.x + ((Math.random() * 18) - 9),
                y: card.y + ((Math.random() * 18) - 9),
                radius: Math.max(card.width, card.height) * 0.82,
                primaryColor: 'rgba(255, 255, 255, 0.94)',
                secondaryColor: 'rgba(249, 115, 22, 0.9)',
                duration: 360,
                style: 'burst',
                rayCount: 12,
                spin: -0.22
            });
            spawnExplosion(run, {
                x: card.x,
                y: card.y,
                radius: Math.max(card.width, card.height) * 1.34,
                primaryColor: 'rgba(255, 214, 10, 0.7)',
                secondaryColor: 'rgba(248, 113, 113, 0.55)',
                duration: 420,
                style: 'ring'
            });
        }

        if (run.lives <= 0) {
            markPromptResolved(run);
            resetRunControls(run);
            clearControlUi(ctx);
            feedbackPlayback.finally(function () {
                if (ctx.run === run) {
                    endRun(ctx);
                }
            });
            return;
        }

        const replayPrompt = function () {
            if (!ctx.run || ctx.run !== run || run.paused || run.ended || !run.prompt || run.prompt.resolved) {
                return;
            }
            if (activePromptId(run) !== toInt(card && card.promptId)) {
                return;
            }
            playPromptAudio(ctx, {
                allowAutoReplay: true,
                ignoreFeedbackQueue: !isBubbleGame
            });
        };
        if (isBubbleGame) {
            feedbackPlayback.then(replayPrompt);
        } else {
            root.setTimeout(replayPrompt, 72);
        }
    }

    function handlePromptTimeout(ctx) {
        const run = ctx.run;
        if (!run || !run.prompt || run.prompt.resolved) {
            return;
        }
        const gameConfig = getGameConfig(ctx, run);
        pausePromptAudio(ctx);
        const untouchedTimeout = !run.prompt.hadWrongBefore;
        if (run.prompt.learningTurn) {
            run.coach.settle(run.prompt.learningTurn, false);
            markPromptResolved(run);
            if (isBubblePopRun(ctx, run)) releaseResolvedPromptCards(run, null);
            else run.cards = [];
            schedulePrompt(ctx, PROMPT_TIMEOUT_TRANSITION_MS);
            return;
        }

        // Young profiles save practice only for deliberate answers.
        if (untouchedTimeout && !run.forgiving) {
            queueExposureOnce(ctx, run.prompt);
            queueOutcome(ctx, run.prompt, false, false, {
                event_source: getRunEventSource(run),
                timeout: true
            });
        }

        if (!run.forgiving) {
            run.coins = Math.max(0, run.coins - Math.max(0, toInt(gameConfig && gameConfig.timeoutCoinPenalty) || 1));
        }
        updateHud(ctx);
        markPromptResolved(run);
        if (isBubblePopRun(ctx, run)) releaseResolvedPromptCards(run, null);
        else run.cards = run.cards.filter(card => !isActivePromptCard(run, card));
        if (run.lives <= 0) {
            run.ended = true;
            root.setTimeout(function () {
                endRun(ctx);
            }, 220);
            return;
        }
        if (maybePauseForInactivity(ctx)) {
            return;
        }
        schedulePrompt(ctx, PROMPT_TIMEOUT_TRANSITION_MS);
    }

    function findTargetCard(run) {
        for (let index = 0; index < run.cards.length; index += 1) {
            if (run.cards[index] && run.cards[index].isTarget && !run.cards[index].exploding && isActivePromptCard(run, run.cards[index])) {
                return run.cards[index];
            }
        }
        return null;
    }

    function getCanvasPoint(ctx, event) {
        if (!ctx || !ctx.canvas || !ctx.run) {
            return null;
        }

        const rect = ctx.canvas.getBoundingClientRect();
        if (!rect || rect.width <= 0 || rect.height <= 0) {
            return null;
        }

        const originalEvent = event && event.originalEvent ? event.originalEvent : event;
        // A finger already resting on the tablet can be first in touches.
        const touch = originalEvent?.changedTouches?.[0] || originalEvent?.touches?.[0] || originalEvent;
        if (!touch) {
            return null;
        }

        return {
            x: (Number(touch.clientX || 0) - rect.left) * (ctx.run.width / rect.width),
            y: (Number(touch.clientY || 0) - rect.top) * (ctx.run.height / rect.height)
        };
    }

    function findBubbleCardAtPoint(run, point) {
        if (!run || !point) {
            return null;
        }

        for (let index = run.cards.length - 1; index >= 0; index -= 1) {
            const card = run.cards[index];
            if (!card || card.exploding || card.resolvedFalling || !isActivePromptCard(run, card)) {
                continue;
            }

            const radius = getBubbleRadius(card) * 1.04;
            const dx = Number(point.x) - Number(card.x);
            const dy = Number(point.y) - Number(card.y);
            if ((dx * dx) + (dy * dy) <= radius * radius) {
                return card;
            }
        }

        return null;
    }

    function findDecorativeBubbleAtPoint(run, point) {
        if (!run || !point) {
            return null;
        }

        for (let index = run.decorativeBubbles.length - 1; index >= 0; index -= 1) {
            const bubble = run.decorativeBubbles[index];
            if (!bubble || bubble.exploding) {
                continue;
            }

            const radius = getFloatingBodyRadius(bubble) * 1.08;
            const dx = Number(point.x) - Number(bubble.x);
            const dy = Number(point.y) - Number(bubble.y);
            if ((dx * dx) + (dy * dy) <= radius * radius) {
                return bubble;
            }
        }

        return null;
    }

    function handleCanvasPress(ctx, event) {
        const run = ctx.run;
        const pod = run?.practiceChoices === 1 && isSpaceShooterRun(ctx, run);
        if (!run || run.paused || run.ended || run.prompt?.waitingForAudio || (!pod && !isBubblePopRun(ctx, run))) {
            return;
        }

        event.preventDefault();
        if (shouldIgnoreSyntheticMouseFromTouch(ctx, event, 'canvas')) {
            return;
        }
        const point = getCanvasPoint(ctx, event);
        if (!point) {
            return;
        }

        // A tablet can deliver pointerdown, touchstart and click for one tap.
        // Match only follow-up events so two fast presses still count separately.
        const last = run.lastCanvasPress;
        const now = currentTimestamp();
        const followUp = last && ((event.type === 'touchstart' && last.type === 'pointerdown')
            || (event.type === 'click' && last.type !== 'click'));
        if (followUp && now - last.time < 750 && Math.hypot(point.x - last.x, point.y - last.y) < 12) {
            last.type = event.type;
            return;
        }
        run.lastCanvasPress = { type: event.type, time: now, x: point.x, y: point.y };
        if (pod) {
            const card = run.prompt && !run.prompt.resolved ? findTargetCard(run) : null;
            if (card && Math.abs(point.x - card.x) <= card.width / 2 && Math.abs(point.y - card.y) <= card.height / 2) {
                markRunActivity(ctx);
                firePracticeIntro(ctx, card);
            }
            return;
        }
        markRunActivity(ctx);
        if (run.prompt && !run.prompt.resolved) {
            const card = findBubbleCardAtPoint(run, point);
            if (card) {
                if (card.isTarget) {
                    handleCorrectHit(ctx, card);
                } else {
                    handleWrongHit(ctx, card);
                }
                return;
            }
        }

        const decorativeBubble = findDecorativeBubbleAtPoint(run, point);
        if (decorativeBubble) {
            popDecorativeBubble(run, decorativeBubble);
            playDecorativeBubblePopSound(ctx);
        }
    }

    function shouldKeepSpeakingStackScreenAwake(ctx) {
        const run = ctx.run;
        return isSpeakingStackRun(ctx, run) && !run.paused && !run.ended && !ctx.pageHidden
            && root.document?.visibilityState === 'visible';
    }

    async function releaseSpeakingStackWakeLock(sentinel) {
        if (sentinel && !sentinel.released) {
            try {
                await sentinel.release();
            } catch (_) {
                // The browser also releases this lock when the document becomes inactive.
            }
        }
    }

    function clearSpeakingStackWakeLock(ctx) {
        const sentinel = ctx.speakingStackWakeLock;
        ctx.speakingStackWakeLock = null;
        ctx.speakingStackWakeLockRequest = null;
        releaseSpeakingStackWakeLock(sentinel);
    }

    async function syncSpeakingStackWakeLock(ctx) {
        if (!shouldKeepSpeakingStackScreenAwake(ctx)) {
            clearSpeakingStackWakeLock(ctx);
            return;
        }

        const wakeLock = root.navigator?.wakeLock;
        if (typeof wakeLock?.request !== 'function' || ctx.speakingStackWakeLockRequest
            || (ctx.speakingStackWakeLock && !ctx.speakingStackWakeLock.released)) {
            return;
        }

        const request = {};
        ctx.speakingStackWakeLockRequest = request;
        try {
            const sentinel = await wakeLock.request('screen');
            if (ctx.speakingStackWakeLockRequest === request && shouldKeepSpeakingStackScreenAwake(ctx)) {
                ctx.speakingStackWakeLock = sentinel;
            } else {
                releaseSpeakingStackWakeLock(sentinel);
            }
        } catch (_) {
            // Wake-lock availability depends on the browser and device.
        } finally {
            if (ctx.speakingStackWakeLockRequest === request) {
                ctx.speakingStackWakeLockRequest = null;
            }
        }
    }

    function celebrateGameWin(ctx) {
        if (root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const confetti = root.document.createElement('div');
        confetti.className = 'll-wordset-game-stage__confetti';
        confetti.setAttribute('data-ll-wordset-game-confetti', '');
        confetti.setAttribute('aria-hidden', 'true');
        const colors = ['#facc15', '#fb7185', '#5eead4', '#60a5fa', '#a78bfa'];
        const pieceCount = 24;
        for (let index = 0; index < pieceCount; index++) {
            const piece = root.document.createElement('span');
            piece.style.left = ((index + 0.5) * 100 / pieceCount) + '%';
            piece.style.backgroundColor = colors[index % colors.length];
            piece.style.animationDelay = (index % 7 * 35) + 'ms';
            piece.style.setProperty('--ll-confetti-drift', Math.round(randomBetween(-70, 70)) + 'px');
            piece.style.setProperty('--ll-confetti-turn', Math.round(randomBetween(-640, 640)) + 'deg');
            confetti.appendChild(piece);
        }
        ctx.$overlay.get(0).appendChild(confetti);
        root.setTimeout(function () { confetti.remove(); }, 1900);
    }

    function finishSpeakingStackRun(ctx, reason) {
        const run = ctx.run;
        if (!run || run.ended) {
            return;
        }

        run.ended = true;
        clearSpeakingStackWakeLock(ctx);
        updateSpeakingStackBlastControl(ctx, run);
        teardownSpeaking(ctx);
        flushProgress(ctx);
        pausePromptAudio(ctx);
        stopFeedbackAudio(ctx);
        stopTransientAudio(ctx);
        updatePauseUi(ctx);

        const isWin = reason === 'win';
        const remainingCards = getSpeakingStackActiveCards(run);
        if (!isWin) {
            remainingCards.forEach(function (card) {
                queueOutcome(ctx, {
                    target: card.word,
                    recordingType: 'isolation',
                    gameSlug: SPEAKING_STACK_GAME_SLUG
                }, false, false, {
                    event_source: 'speaking_stack',
                    stack_end_reason: String(reason || 'stacked')
                });
            });
        }

        showOverlay(
            ctx,
            isWin
                ? String(gameText(ctx, 'gamesSpeakingStackWinTitle'))
                : String(
                    reason === 'silence'
                        ? (gameText(ctx, 'gamesSpeakingStackLoseSilenceTitle'))
                        : (gameText(ctx, 'gamesSpeakingStackLoseStackedTitle'))
                ),
            formatMessage(gameText(ctx, 'gamesSpeakingStackSummary'), [
                toInt(run.clearedCount),
                toInt(run.totalWordCount)
            ]),
            {
                mode: 'game-over',
                primaryLabel: String(isWin
                    ? (gameText(ctx, 'gamesNewGame'))
                    : (gameText(ctx, 'gamesReplayRun')))
            }
        );
        if (isWin) {
            celebrateGameWin(ctx);
        }
    }

    function stepSpeakingStackRun(ctx, now, dtMs) {
        const run = ctx.run;
        if (!run || run.ended) {
            return;
        }
        if (run.blastTargeting || run.blastPlayback) {
            removeResolvedObjects(run, now);
            return;
        }
        if (canAutoBlastSpeakingStack(run)) {
            removeResolvedObjects(run, now);
            if (!hasSpeakingStackAttemptInProgress(ctx) && !run.cards.some(card => card.exploding)) {
                autoBlastSpeakingStackCard(ctx, run, now);
            }
            return;
        }

        const simulationWindowMs = Math.min(160, Math.max(0, dtMs || 0));
        if (!run.allWordsQueued && now >= Number(run.nextSpawnAt || 0) && !isSpeakingStackSpawnBlocked(ctx, run, now)) {
            spawnSpeakingStackCard(ctx, run, now);
            scheduleNextSpeakingStackSpawn(ctx, run, now);
            setSpeakingStackProgressFromRun(ctx, run);
        }

        // Catch up through short main-thread stalls without turning a dropped frame into slow-motion falling.
        let remainingMs = simulationWindowMs;
        while (remainingMs > 0.01) {
            const dt = Math.min(40, remainingMs) / 1000;
            run.cards.forEach(function (card) {
                if (!card || card.exploding) {
                    return;
                }

                const targetX = isFinite(Number(card.stackTargetX)) ? Number(card.stackTargetX) : Number(card.x || 0);
                const targetY = isFinite(Number(card.stackTargetY)) ? Number(card.stackTargetY) : Number(card.y || 0);
                if (Number(card.y) < targetY) {
                    const nextY = Math.min(targetY, Number(card.y || 0) + ((Number(card.speed) || 0) * dt));
                    const startY = isFinite(Number(card.entryStartY)) ? Number(card.entryStartY) : nextY;
                    const startX = isFinite(Number(card.entryStartX)) ? Number(card.entryStartX) : targetX;
                    const fallProgress = clamp((nextY - startY) / Math.max(1, targetY - startY), 0, 1);

                    card.y = nextY;
                    card.x = lerp(startX, targetX, easeOutCubic(fallProgress));
                } else {
                    card.y = targetY;
                    card.x = targetX;
                    card.lastSettledX = targetX;
                    card.lastSettledY = targetY;
                }
            });
            remainingMs -= 40;
        }

        if (run.visibleTargetSince === null && getVisibleSpeakingStackCards(run).length) {
            run.visibleTargetSince = now;
        }
        if (isSpeakingStackCleared(run)
            && !hasSpeakingStackAttemptInProgress(ctx)
            && !run.cards.some(function (card) { return !!(card && card.exploding); })) {
            finishSpeakingStackRun(ctx, 'win');
            removeResolvedObjects(run, now);
            return;
        }
        // Finish a word already in the microphone or recognition pipeline before applying a loss.
        if (hasSpeakingStackAttemptInProgress(ctx)) {
            removeResolvedObjects(run, now);
            return;
        }

        const topDangerY = getSpeakingStackTopDangerY(ctx, run);
        const reachedTop = getSpeakingStackActiveCards(run).some(function (card) {
            const occupiedY = Number(card.y || 0);
            const targetY = Number(card.stackTargetY || occupiedY);
            const hasLanded = Math.abs(occupiedY - targetY) <= 0.5;
            return hasLanded && (occupiedY - (Number(card.height || 0) / 2)) <= topDangerY;
        });
        if (reachedTop) {
            finishSpeakingStackRun(ctx, 'stacked');
            removeResolvedObjects(run, now);
            return;
        }

        if (
            run.allWordsQueued
            && getSpeakingStackActiveCards(run).length
            && (now - Math.max(Number(run.finalSpawnedAt || 0), Number(run.lastSpeechAt || 0))) >= Math.max(1000, toInt((getGameConfig(ctx, run) || {}).finalSilenceMs) || 10000)
        ) {
            finishSpeakingStackRun(ctx, 'silence');
            removeResolvedObjects(run, now);
            return;
        }

        removeResolvedObjects(run, now);
    }

    function stepRun(ctx, now, dtMs) {
        const run = ctx.run;
        if (!run || !run.prompt) {
            if (run && isSpeakingStackRun(ctx, run)) {
                stepSpeakingStackRun(ctx, now, dtMs);
            }
            return;
        }
        if (isSpeakingStackRun(ctx, run)) {
            stepSpeakingStackRun(ctx, now, dtMs);
            return;
        }

        const dt = Math.min(40, Math.max(0, dtMs || 0)) / 1000;
        const solo = run.practiceChoices === 1;
        if (isBubblePopRun(ctx, run)) {
            const stepMs = dt * 1000;
            // A solo floats in just like a regular prompt but waits at center
            // without spending any response time. Even an early tap is valid.
            const entering = run.prompt.bubbleTimeRemainingMs > run.prompt.bubbleTravelTimeMs;
            const endTime = solo ? run.prompt.bubbleTravelTimeMs : 0;
            const clockStepMs = !run.prompt.resolved && (entering || !isWrongHitRecoveryActive(run, now))
                ? Math.min(stepMs, Math.max(0, run.prompt.bubbleTimeRemainingMs - endTime))
                : 0;
            run.prompt.bubbleTimeRemainingMs -= clockStepMs;
            const entryElapsedMs = run.prompt.bubbleRoundTimeMs - run.prompt.bubbleTimeRemainingMs;
            const progress = getBubbleTravelProgress(run);
            run.cards.forEach(function (card) {
                if (!card || card.exploding) {
                    return;
                }

                if (!card.resolvedFalling && card.entryRevealMs > 0) {
                    if (entryElapsedMs + 0.001 < card.entryRevealMs) {
                        updateBubbleEntryPosition(run, card);
                        return;
                    }

                    card.entryRevealMs = 0;
                    const floatReference = ensureBubbleFloatReference(card, now);
                    card.bubbleFloatReferenceX = floatReference.x;
                    card.bubbleFloatReferenceY = floatReference.y;
                }

                const impulseDamping = Math.max(0, 1 - (5.2 * dt));
                card.bubbleImpulseVelocityX = (Number(card.bubbleImpulseVelocityX) || 0) * impulseDamping;
                card.bubbleImpulseVelocityY = (Number(card.bubbleImpulseVelocityY) || 0) * impulseDamping;
                if (card.resolvedFalling) {
                    const releaseMaxSpeed = Math.max(
                        BUBBLE_RELEASE_MAX_SPEED,
                        Number(card.releaseMaxSpeed) || 0
                    );
                    const releaseDriftY = isFinite(Number(card.releaseDriftY))
                        ? Number(card.releaseDriftY)
                        : -card.speed;
                    const releaseVelocity = clampVectorMagnitude(
                        Number(card.releaseDriftX) + (Number(card.bubbleImpulseVelocityX) || 0),
                        releaseDriftY + (Number(card.bubbleImpulseVelocityY) || 0),
                        releaseMaxSpeed
                    );
                    card.bubbleBaseY += releaseVelocity.y * dt;
                    card.bubbleBaseX += releaseVelocity.x * dt;
                    return;
                }

                updateBubbleTravelPosition(run, card, progress);
            });

            refreshBubblePromptCardPositions(run, now);
            updateDecorativeBubblePositions(run, now, dt);
        } else {
            const gameConfig = getGameConfig(ctx, run);
            const direction = (run.controls.right ? 1 : 0) - (run.controls.left ? 1 : 0);
            if (solo) run.shipX = run.width / 2;
            else if (direction !== 0) {
                run.shipX = clamp(
                    run.shipX + (direction * run.metrics.shipSpeed * dt),
                    run.metrics.shipWidth / 2,
                    run.width - (run.metrics.shipWidth / 2)
                );
            }

            if (run.controls.fire && (!solo || !run.prompt.introTapped) && (now - run.lastFireAt) >= Math.max(80, toInt(gameConfig && gameConfig.fireIntervalMs) || 165)) {
                fireBullet(run);
                run.lastFireAt = now;
            }

            run.bullets.forEach(function (bullet) {
                bullet.y -= bullet.speed * dt;
            });
            run.bullets = run.bullets.filter(function (bullet) {
                return bullet.y > -16 && (bullet.flightId == null || bullet.flightId === run.prompt.promptId);
            });

            run.cards.forEach(function (card) {
                if (!card.exploding) {
                    if (!card.resolvedFalling && card.entryRevealMs > 0) {
                        const elapsedMs = Math.max(0, now - Number(card.entryStartedAt || 0));
                        if (elapsedMs < card.entryRevealMs) {
                            const easedProgress = easeOutCubic(elapsedMs / card.entryRevealMs);
                            card.y = card.entryStartY + ((card.entryVisibleY - card.entryStartY) * easedProgress);
                            return;
                        }
                        card.entryRevealMs = 0;
                        card.y = card.entryVisibleY;
                    }
                    card.y += card.speed * dt;
                }
            });
        }

        if (run.prompt.flight && !run.prompt.resolved) {
            const lead = findTargetCard(run);
            run.prompt.flight.age += dt;
            if (lead) {
                run.prompt.flight.progress = clamp((lead.y - lead.height / 2) / run.metrics.shotOriginY, 0, 1);
            }
        }
        let collisionHandled = false;
        if (!run.prompt.resolved && isSpaceShooterRun(ctx, run)) {
            outerLoop:
            for (let bulletIndex = run.bullets.length - 1; bulletIndex >= 0; bulletIndex -= 1) {
                const bullet = run.bullets[bulletIndex];
                for (let cardIndex = 0; cardIndex < run.cards.length; cardIndex += 1) {
                    const card = run.cards[cardIndex];
                    if (!card || card.exploding || card.resolvedFalling || !isActivePromptCard(run, card)) {
                        continue;
                    }
                    const hit = bullet.x >= (card.x - (card.width / 2))
                        && bullet.x <= (card.x + (card.width / 2))
                        && (bullet.flightId != null
                            ? bullet.y <= run.metrics.shotOriginY * run.prompt.flight.progress
                            : bullet.y >= card.y - card.height / 2 && bullet.y <= card.y + card.height / 2);
                    if (!hit) {
                        continue;
                    }

                    run.bullets.splice(bulletIndex, 1);
                    if (card.isTarget) {
                        handleCorrectHit(ctx, card);
                    } else {
                        handleWrongHit(ctx, card);
                    }
                    markRunActivity(ctx);
                    collisionHandled = true;
                    break outerLoop;
                }
            }
        }

        if (collisionHandled) {
            removeResolvedObjects(run, now);
            return;
        }

        const targetCard = findTargetCard(run);
        if (!solo && !run.prompt.resolved && !isWrongHitRecoveryActive(run, now)) {
            if (!targetCard) {
                handlePromptTimeout(ctx);
            } else if (
                (isBubblePopRun(ctx, run) && run.prompt.bubbleTimeRemainingMs <= 0)
                || (isSpaceShooterRun(ctx, run) && (targetCard.y - (targetCard.height / 2)) > run.metrics.shotOriginY)
            ) {
                handlePromptTimeout(ctx);
            }
        }

        removeResolvedObjects(run, now);
        if (run.bubbleWaitingForExit && !run.cards.length) {
            run.bubbleWaitingForExit = false;
            startNextPrompt(ctx);
        }
    }

    function requestRunFrame(ctx, run) {
        if (run.rafId || run.ended || run.paused || ctx.run !== run) return;
        run.rafId = root.requestAnimationFrame(function (timestamp) {
            run.rafId = 0;
            if (ctx.run !== run || run.ended || run.paused || run.prompt?.waitingForAudio) return;
            stepRun(ctx, timestamp, timestamp - (run.lastFrameAt || timestamp));
            renderRun(ctx, timestamp);
            run.lastFrameAt = timestamp;
            requestRunFrame(ctx, run);
        });
    }

    function wordsetExitLink(ctx, overlayMode) {
        const link = ctx.$catalogBackLink.get(0);
        if (!link?.getAttribute('href')) return null;
        if (!ctx.levelGame && (overlayMode !== 'game-over' || !link.getAttribute('aria-label'))) return null;

        if (ctx.offlineMode) return link.getAttribute('href') === '#ll-offline-study-view' ? link : null;
        if (link.origin !== root.location.origin || !['https:', 'http:'].includes(link.protocol)) return null;
        if (link.pathname === root.location.pathname && link.search === root.location.search) return null;
        return link;
    }

    function showOverlay(ctx, title, summary, options) {
        ctx.$overlay.find('[data-ll-picture-results], [data-ll-game-learn]').remove();
        ctx.$overlay.children('[data-ll-wordset-game-confetti]').remove();
        const opts = options || {};
        const summaryText = String(summary || '');
        const primaryLabel = Object.prototype.hasOwnProperty.call(opts, 'primaryLabel')
            ? String(opts.primaryLabel || '')
            : String(gameText(ctx, 'gamesReplayRun'));
        const secondaryLabel = Object.prototype.hasOwnProperty.call(opts, 'secondaryLabel')
            ? String(opts.secondaryLabel || '')
            : (ctx.directPictureGame ? ctx.$overlaySecondary.attr('aria-label')
                : (wordsetExitLink(ctx, opts.mode)?.getAttribute('aria-label') || String(gameText(ctx, 'gamesBackToCatalog'))));
        const isLoadingMode = String(opts.mode || '') === 'loading';

        ctx.overlayMode = String(opts.mode || '');
        const badgeIcon = isLoadingMode ? '' : ctx.directPictureGame && opts.mode === 'launch-error'
            ? '<svg viewBox="0 0 24 24" class="ll-wordset-game-card__icon-svg" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M12 3 2 21h20L12 3Zm0 6v5m0 3v1"/></svg>'
            : getCatalogCardIconMarkup(getCurrentGameSlug(ctx), ctx.catalogIcons);
        ctx.$overlay.find('[data-ll-wordset-game-overlay-icon]').html(badgeIcon).prop('hidden', !badgeIcon);
        ctx.$overlayTitle.text(title).prop('hidden', isLoadingMode);
        ctx.$overlaySummary.text(summaryText).prop('hidden', summaryText === '');
        if (ctx.$overlayPrimary && ctx.$overlayPrimary.length) {
            ctx.$overlayPrimary.children('.ll-wordset-game-stage__enable-audio').remove();
            if (ctx.pictorialDirectGame) ctx.$overlayPrimary.attr('aria-label', primaryLabel);
            else ctx.$overlayPrimary.text(primaryLabel);
            if (opts.enableAudio) {
                ctx.$overlayPrimary.prepend('<svg class="ll-wordset-game-stage__enable-audio" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 9h4l5-4v14l-5-4H3Z"/><path d="M16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/></svg>');
            }
            ctx.$overlayPrimary.prop('hidden', primaryLabel === '');
        }
        if (ctx.$overlaySecondary && ctx.$overlaySecondary.length) {
            if (!ctx.pictorialDirectGame) ctx.$overlaySecondary.text(secondaryLabel);
            ctx.$overlaySecondary.prop('hidden', secondaryLabel === '');
        }
        if (ctx.$overlayCard && ctx.$overlayCard.length) {
            ctx.$overlayCard.prop('hidden', isLoadingMode && secondaryLabel === '');
        }
        if (ctx.$overlayLoading && ctx.$overlayLoading.length) {
            ctx.$overlayLoading.prop('hidden', !isLoadingMode);
        }
        if (ctx.$overlayLoadingText && ctx.$overlayLoadingText.length) {
            ctx.$overlayLoadingText.text(title);
        }
        ctx.$overlay
            .attr('data-ll-wordset-game-overlay-mode', ctx.overlayMode || '')
            .attr('aria-busy', isLoadingMode ? 'true' : 'false')
            .prop('hidden', false);
        if (!ctx.overlayBackground) {
            ctx.overlayBackground = isolateGameLayer(ctx.$overlay.get(0), ctx.$stage.get(0));
        }
        if (!isLoadingMode && isRunModalVisible(ctx)) {
            ctx.$overlayPrimary.trigger('focus');
        }
    }

    function hideOverlay(ctx) {
        const moveFocus = ctx.directPictureGame && ctx.$overlay.get(0)?.contains(root.document.activeElement);
        ctx.$overlay.children('[data-ll-wordset-game-confetti]').remove();
        const returnFocus = ctx.run && ctx.$runModalDialog.length && ctx.$overlay.has(root.document.activeElement).length;
        restoreGameLayer(ctx.overlayBackground);
        ctx.overlayBackground = null;
        ctx.overlayMode = '';
        if (ctx.$overlayCard && ctx.$overlayCard.length) {
            ctx.$overlayCard.prop('hidden', false);
        }
        if (ctx.$overlayLoading && ctx.$overlayLoading.length) {
            ctx.$overlayLoading.prop('hidden', true);
        }
        if (ctx.$overlayPrimary && ctx.$overlayPrimary.length) {
            ctx.$overlayPrimary.prop('hidden', false);
        }
        if (ctx.$overlaySecondary && ctx.$overlaySecondary.length) {
            ctx.$overlaySecondary.prop('hidden', false);
        }
        ctx.$overlay
            .attr('data-ll-wordset-game-overlay-mode', '')
            .removeAttr('aria-busy')
            .prop('hidden', true);
        if (moveFocus) ctx.$stage.find('.ll-wordset-game-stage__hud [data-ll-wordset-game-run-dismiss]').trigger('focus');
        else if (returnFocus) {
            ctx.$runModalDialog.get(0).focus({ preventScroll: true });
        }
    }

    function pauseRun(ctx, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const run = ctx.run;
        if (!run || run.ended || run.paused) {
            return;
        }

        run.paused = true;
        run.bonusLifeEffect?.cancel();
        clearPromptTimer(run, opts.preservePromptTimer !== false);
        pausePromptAudio(ctx);
        stopLineupCardAudio(ctx);
        stopFeedbackAudio(ctx);
        resetRunControls(run);
        clearControlUi(ctx);
        run.resumeAction = String(opts.resumeAction || '');
        if (!run.resumeAction && (!run.prompt || run.prompt.resolved)) {
            run.resumeAction = RESUME_ACTION_NEXT_PROMPT;
        }
        run.pauseReason = String(opts.reason || 'manual');
        if (isSpeakingStackRun(ctx, run)) {
            clearSpeakingStackWakeLock(ctx);
            run.blastTargeting = false;
            run.blastPlayback = null;
            updateSpeakingStackBlastControl(ctx, run);
            teardownSpeaking(ctx);
            setSpeakingStatus(ctx, String(gameText(ctx, 'gamesPaused')), { state: 'paused' });
        }
        updatePauseUi(ctx);
        showOverlay(
            ctx,
            Object.prototype.hasOwnProperty.call(opts, 'title')
                ? String(opts.title || '')
                : String(gameText(ctx, 'gamesPaused')),
            Object.prototype.hasOwnProperty.call(opts, 'summary')
                ? String(opts.summary || '')
                : '',
            {
                mode: 'paused',
                enableAudio: run.pauseReason === PAUSE_REASON_AUDIO,
                primaryLabel: run.pauseReason === PAUSE_REASON_AUDIO
                    ? gameText(ctx, 'gamesReplayAudio') || gameText(ctx, 'gamesResumeRun')
                    : gameText(ctx, 'gamesResumeRun')
            }
        );
    }

    function resumeRun(ctx) {
        const run = ctx.run;
        if (!run || !run.paused) {
            return;
        }

        const resumeAction = String(run.resumeAction || '');
        const pauseReason = String(run.pauseReason || '');
        run.paused = false;
        run.lastFrameAt = 0;
        run.resumeAction = '';
        run.pauseReason = '';
        if (pauseReason === PAUSE_REASON_INACTIVITY) {
            run.inactiveRounds = 0;
        }
        hideOverlay(ctx);
        updatePauseUi(ctx);
        requestRunFrame(ctx, run);

        if (isSpeakingStackRun(ctx, run)) {
            syncSpeakingStackWakeLock(ctx);
            updateSpeakingStackBlastControl(ctx, run);
            const needsCapture = !isSpeakingStackCleared(run) && !canAutoBlastSpeakingStack(run);
            if (needsCapture) {
                speakingState(ctx).audioContext = createSpeakingAudioContext();
            }
            if (ctx.feedbackAudio) {
                // Reset the native player after the microphone session was released.
                try {
                    ctx.feedbackAudio.removeAttribute?.('src');
                    ctx.feedbackAudio.load?.();
                } catch (_) { /* no-op */ }
            }
            if (run.pendingReferenceAudio.size) {
                const version = ctx.feedbackQueueVersion;
                setSpeakingStatus(ctx, '', { state: 'playback' });
                run.pendingReferenceAudio.forEach(function (reference) {
                    playSpeakingStackReference(ctx, run, reference);
                });
                waitForFeedbackQueue(ctx).then(function () {
                    if (ctx.run === run && !run.paused && !run.ended && ctx.feedbackQueueVersion === version) {
                        queueSpeakingStackCaptureRestart(ctx, 120);
                    }
                });
            } else if (needsCapture) {
                setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackReady')));
                queueSpeakingStackCaptureRestart(ctx, 40);
            }
            return;
        }

        if (resumeAction === RESUME_ACTION_NEXT_PROMPT) {
            startNextPrompt(ctx);
            return;
        }

        if (run.promptTimerRemainingMs > 0) {
            schedulePrompt(ctx, run.promptTimerRemainingMs);
            return;
        }

        if (run.prompt && !run.prompt.resolved) {
            playPromptAudio(ctx, {
                allowAutoReplay: false
            });
        }
    }

    function pictureRoundResults(ctx, run, isWin) {
        const result = $('<div class="ll-picture-results" data-ll-picture-results></div>');
        const stat = (symbol, count, key) => {
            const label = gameText(ctx, key);
            const value = $('<span role="img"></span>').attr('aria-label', label + ' ' + count).attr('title', label);
            $('<b aria-hidden="true"></b>').text(symbol).appendTo(value);
            value.append(root.document.createTextNode(String(count))).appendTo(result);
        };
        stat('✓', run.firstTry, 'gamesFirstTry');
        stat('↻', Math.max(0, run.promptsResolved - run.firstTry), 'gamesToPractice');
        result.insertBefore(ctx.$overlaySummary);
        // A short practice run, a loss and a curriculum rotation are not the
        // end of the available pool. Preserve the level's own return action.
        if (!isWin || !run.finishesPool || ctx.levelGame) return;
        const label = gameText(ctx, 'gamesLearnNewWords');
        if (!label) return;
        const categoryIds = uniqueIntList(run.words.flatMap(getWordCategoryIds));
        let learn;
        if (ctx.offlineMode) {
            if (typeof ctx.offlineBridge?.learnNewWords !== 'function') return;
            learn = () => {
                resetGamesSurface(ctx);
                ctx.offlineBridge.learnNewWords({slug: run.slug, categoryIds});
            };
        } else if (ctx.directPictureGame) {
            learn = () => {
                resetGamesSurface(ctx);
                root.dispatchEvent(new CustomEvent('lltools:game-learn', { detail: {wordsetId: ctx.wordsetId, categoryIds} }));
            };
        } else {
            if (!ctx.learnUrl) return;
            const destination = new URL(ctx.learnUrl, root.location.href);
            if (destination.origin !== root.location.origin || !['http:', 'https:'].includes(destination.protocol)) return;
            // A guest has no saved study history. Send just the last category
            // so the course can offer a different lesson when one exists.
            destination.hash = 'll-learn-new' + (!ctx.isLoggedIn && categoryIds.length === 1 ? '=' + categoryIds[0] : '');
            learn = () => {
                const leave = () => {
                    if (ctx.run !== run) return;
                    resetGamesSurface(ctx, { historyAlreadyHandled: true });
                    root.location.replace(destination.href);
                };
                const pending = flushGameStudy(ctx);
                if (pending) Promise.resolve(pending).then(leave, leave);
                else leave();
            };
        }
        const button = $('<button type="button" class="ll-wordset-game-stage__overlay-button ll-picture-learn" data-ll-game-learn></button>');
        button.attr('aria-label', label).append('<svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6Q8 3 2 5v14q5-2 10 1 5-3 10-1V5q-6-2-10 1v14M15 11h4m-2-2v4"/></svg>');
        if (!ctx.pictorialDirectGame) button.append(root.document.createTextNode(label));
        button.one('click', learn).insertBefore(ctx.$overlayPrimary);
    }

    function endRun(ctx, reason) {
        const run = ctx.run;
        if (!run || run.ended) {
            return;
        }
        const isWin = String(reason || '') === 'win';

        run.ended = true;
        run.coach?.close();
        run.bonusLifeEffect?.cancel();
        run.awaitingPrompt = false;
        run.nextPreparedPrompt = null;
        run.nextPromptPromise = null;
        if (run.rafId) {
            root.cancelAnimationFrame(run.rafId);
            run.rafId = 0;
        }
        run.paused = false;
        run.resumeAction = '';
        run.pauseReason = '';
        clearPromptTimer(run, false);
        resetRunControls(run);
        clearControlUi(ctx);
        pausePromptAudio(ctx);
        stopLineupCardAudio(ctx);
        stopFeedbackAudio(ctx);
        stopTransientAudio(ctx);
        updatePauseUi(ctx);
        flushProgress(ctx);

        const summary = isWin
            ? formatMessage(gameText(ctx, 'gamesWinSummary'), [
                toInt(run.promptsResolved),
                Math.max(toInt(run.promptsResolved), getRunTotalRounds(run)),
                toInt(run.coins)
            ])
            : formatMessage(gameText(ctx, 'gamesSummary'), [
                run.coins,
                run.promptsResolved
            ]);
        showOverlay(
            ctx,
            String(isWin
                ? (gameText(ctx, 'gamesWinTitle'))
                : (gameText(ctx, 'gamesGameOver'))),
            summary,
            {
                mode: 'game-over',
                primaryLabel: String(isWin
                    ? (gameText(ctx, 'gamesNewGame'))
                    : (gameText(ctx, 'gamesReplayRun')))
            }
        );
        if (isBubblePopRun(ctx, run) || isSpaceShooterRun(ctx, run)) pictureRoundResults(ctx, run, isWin);
        if (isWin && isBubblePopRun(ctx, run) && root.LLToolsChildFeedback) {
            root.LLToolsChildFeedback.play('victory');
            celebrateGameWin(ctx);
        }
    }

    function stopRun(ctx, options) {
        const opts = options || {};
        const run = ctx.run;
        clearSpeakingStackWakeLock(ctx);
        teardownSpeaking(ctx);
        if (!run) {
            return;
        }

        run.bonusLifeEffect?.cancel();
        run.coach?.close();
        if (run.rafId) {
            root.cancelAnimationFrame(run.rafId);
            run.rafId = 0;
        }
        run.paused = false;
        run.awaitingPrompt = false;
        run.nextPreparedPrompt = null;
        run.nextPromptPromise = null;
        run.bubbleBatchLaunch?.request?.abort();
        run.bubbleBatchLaunch = null;
        run.resumeAction = '';
        run.pauseReason = '';
        clearPromptTimer(run, false);
        pausePromptAudio(ctx);
        stopLineupCardAudio(ctx);
        stopFeedbackAudio(ctx);
        stopTransientAudio(ctx);
        resetRunControls(run);
        clearControlUi(ctx);
        if (opts.flush !== false) {
            flushProgress(ctx);
        }
        resetLineupStage(ctx);
        ctx.run = null;
        pruneGamePreloads(ctx);
        updateSpeakingStackBlastControl(ctx, null);
        updatePauseUi(ctx);
    }

    function showCatalog(ctx, options) {
        if (ctx.returningToWordset) return;
        const back = wordsetExitLink(ctx, options?.overlayMode);
        if (back) {
            if (ctx.offlineMode) {
                resetGamesSurface(ctx, options);
                back.click();
                return;
            }
            ctx.returningToWordset = true;
            clearPendingLaunch(ctx);
            stopRun(ctx, { flush: false });
            const leave = function () {
                resetGamesSurface(ctx, { historyAlreadyHandled: true });
                ctx.returningToWordset = false;
                root.location.replace(back.href);
            };
            const flushed = flushGameStudy(ctx);
            if (flushed) Promise.resolve(flushed).then(leave, leave);
            else leave();
            return;
        }
        resetGamesSurface(ctx, options);
        syncCanvasSize(ctx);
        if (ctx.levelGame) {
            ctx.levelGame = null;
            bootstrapCatalog(ctx);
        } else if (ctx.offlineMode && typeof ctx.offlineBridge?.getCatalog === 'function') {
            bootstrapCatalog(ctx);
        }
    }

    function selectRoundWords(entry, roundGoal) {
        const words = Array.isArray(entry && entry.words) ? entry.words.slice() : [];
        const desiredCount = Math.max(0, toInt(roundGoal));
        if (!desiredCount || words.length <= desiredCount) {
            return words;
        }

        return selectGameWords(entry.slug, toInt(entry.round_word_cap) > 0 ? shuffle(words) : words, desiredCount);
    }

    function selectShuffledRoundWords(ctx, gameSlug, entry, roundGoal) {
        const words = selectRoundWords(entry, roundGoal);
        if (words.length < 2) {
            return words;
        }

        ctx.runWordOrderHistory = (ctx.runWordOrderHistory && typeof ctx.runWordOrderHistory === 'object')
            ? ctx.runWordOrderHistory
            : {};

        const historyKey = normalizeGameSlug(gameSlug || '');
        const previousSignature = String(ctx.runWordOrderHistory[historyKey] || '');
        const fallbackSignature = previousSignature || getOrderedIdSignature(words);
        const shuffledWords = shuffle(words).sort(byGamePriority);
        if (getOrderedIdSignature(shuffledWords) === fallbackSignature) {
            // Avoid repeating the last deal without pushing a goal behind
            // a lower-ranked prompt. A strict ranking has only one order.
            const tie = shuffledWords.findIndex((word, i) => i > 0 && word.game_priority === shuffledWords[i - 1].game_priority);
            if (tie > 0) {
                [shuffledWords[tie - 1], shuffledWords[tie]] = [shuffledWords[tie], shuffledWords[tie - 1]];
            }
        }

        ctx.runWordOrderHistory[historyKey] = getOrderedIdSignature(shuffledWords);
        return shuffledWords;
    }

    function selectRoundTargets(entry, roundGoal) {
        const targets = Array.isArray(entry && entry.playableTargets) ? entry.playableTargets.slice() : [];
        const desiredCount = Math.max(0, toInt(roundGoal));
        if (!desiredCount || targets.length <= desiredCount) {
            return targets;
        }

        return selectGameWords(entry.slug, targets, desiredCount);
    }

    function selectBubbleRoundTargets(ctx, words, roundGoal = 0) {
        const count = Math.min(roundGoal || words.length, words.length);
        const recency = new Map(getBubbleCycle(ctx).shown.map((id, index) => [id, index]));
        const fresh = words.filter(word => !recency.has(word.id));
        const preferred = shuffle(selectGameWords(BUBBLE_POP_GAME_SLUG, fresh, count)).sort(byGamePriority);
        if (preferred.length === count) return preferred;
        const older = words.filter(word => recency.has(word.id))
            .sort((left, right) => recency.get(right.id) - recency.get(left.id));
        return preferred.concat(older.slice(0, count - preferred.length));
    }

    function selectRoundSequences(entry, roundGoal) {
        const sequences = Array.isArray(entry && entry.sequences) ? entry.sequences.slice() : [];
        const desiredCount = Math.max(0, toInt(roundGoal));
        if (!desiredCount || sequences.length <= desiredCount) {
            return sequences;
        }

        return sequences.slice(0, desiredCount);
    }

    function getLineupMoveArrow(direction, move) {
        const isRtl = normalizeLineupDirection(direction) === 'rtl';
        if (move === 'earlier') {
            return isRtl ? '\u2192' : '\u2190';
        }
        return isRtl ? '\u2190' : '\u2192';
    }

    function resetLineupStage(ctx) {
        if (!ctx) {
            return;
        }
        teardownUnscrambleDrag(ctx);
        stopLineupCardAudio(ctx);
        if (ctx.$lineupProgress && ctx.$lineupProgress.length) {
            ctx.$lineupProgress.text('');
        }
        if (ctx.$lineupCategory && ctx.$lineupCategory.length) {
            ctx.$lineupCategory.text('');
        }
        if (ctx.$lineupInstruction && ctx.$lineupInstruction.length) {
            ctx.$lineupInstruction.text(String(gameText(ctx, 'gamesLineupInstruction')));
        }
        if (ctx.$lineupPrompt && ctx.$lineupPrompt.length) {
            ctx.$lineupPrompt.prop('hidden', true);
        }
        if (ctx.$lineupStage && ctx.$lineupStage.length) {
            ctx.$lineupStage.attr('data-lineup-prompt-type', '');
        }
        if (ctx.$lineupPromptImageWrap && ctx.$lineupPromptImageWrap.length) {
            ctx.$lineupPromptImageWrap.prop('hidden', true);
        }
        if (ctx.$lineupPromptImage && ctx.$lineupPromptImage.length) {
            ctx.$lineupPromptImage.attr('src', '').attr('alt', '');
        }
        if (ctx.$lineupPromptTextWrap && ctx.$lineupPromptTextWrap.length) {
            ctx.$lineupPromptTextWrap.prop('hidden', true);
        }
        if (ctx.$lineupPromptText && ctx.$lineupPromptText.length) {
            ctx.$lineupPromptText.text('');
        }
        if (ctx.$lineupPromptLabel && ctx.$lineupPromptLabel.length) {
            ctx.$lineupPromptLabel.text(String(gameText(ctx, 'gamesUnscramblePromptLabel')));
        }
        if (ctx.$lineupStatus && ctx.$lineupStatus.length) {
            ctx.$lineupStatus.text('').attr('data-lineup-status-kind', '').prop('hidden', true);
        }
        if (ctx.$lineupCards && ctx.$lineupCards.length) {
            ctx.$lineupCards.empty().attr('dir', 'ltr');
            ctx.$lineupCards.css('--ll-unscramble-unit-count', '');
        }
        if (ctx.$lineupShuffle && ctx.$lineupShuffle.length) {
            ctx.$lineupShuffle.prop('hidden', true).prop('disabled', true);
        }
        if (ctx.$lineupSkip && ctx.$lineupSkip.length) {
            ctx.$lineupSkip.prop('hidden', true).prop('disabled', true);
        }
        if (ctx.$lineupCheck && ctx.$lineupCheck.length) {
            ctx.$lineupCheck
                .text(String(gameText(ctx, 'gamesLineupCheck')))
                .removeClass('ll-wordset-lineup-stage__action--ghost ll-wordset-lineup-stage__action--skip')
                .addClass('ll-wordset-lineup-stage__action--primary')
                .prop('hidden', true)
                .prop('disabled', true);
        }
        if (ctx.$lineupNext && ctx.$lineupNext.length) {
            ctx.$lineupNext.prop('hidden', true).prop('disabled', true);
        }
    }

    function setLineupStatus(ctx, text, kind) {
        if (!(ctx && ctx.$lineupStatus && ctx.$lineupStatus.length)) {
            return;
        }

        const message = String(text || '').trim();
        ctx.$lineupStatus
            .text(message)
            .attr('data-lineup-status-kind', String(kind || ''))
            .prop('hidden', message === '');
    }

    function clearLineupCheck(run) {
        if (!run) {
            return;
        }
        run.lineupCheck = null;
    }

    function setLineupPrompt(ctx, prompt) {
        const data = (prompt && typeof prompt === 'object') ? prompt : {};
        const promptType = String(data.type || '').trim().toLowerCase();
        const promptText = String(data.text || '').trim();
        const promptImage = String(data.image || '').trim();
        const showPrompt = promptType === 'image'
            ? promptImage !== ''
            : promptText !== '';

        if (ctx.$lineupPrompt && ctx.$lineupPrompt.length) {
            ctx.$lineupPrompt.prop('hidden', !showPrompt);
        }
        if (ctx.$lineupStage && ctx.$lineupStage.length) {
            ctx.$lineupStage.attr('data-lineup-prompt-type', showPrompt ? promptType : '');
        }
        if (ctx.$lineupPromptImageWrap && ctx.$lineupPromptImageWrap.length) {
            ctx.$lineupPromptImageWrap.prop('hidden', !(showPrompt && promptType === 'image' && promptImage !== ''));
        }
        if (ctx.$lineupPromptImage && ctx.$lineupPromptImage.length) {
            ctx.$lineupPromptImage
                .attr('src', promptType === 'image' ? promptImage : '')
                .attr('alt', promptType === 'image'
                    ? String(gameText(ctx, 'gamesUnscramblePromptLabel'))
                    : '');
        }
        if (ctx.$lineupPromptTextWrap && ctx.$lineupPromptTextWrap.length) {
            ctx.$lineupPromptTextWrap.prop('hidden', !(showPrompt && promptType !== 'image' && promptText !== ''));
        }
        if (ctx.$lineupPromptText && ctx.$lineupPromptText.length) {
            ctx.$lineupPromptText.text(promptType === 'image' ? '' : promptText);
        }
        if (ctx.$lineupPromptLabel && ctx.$lineupPromptLabel.length) {
            ctx.$lineupPromptLabel.text(String(gameText(ctx, 'gamesUnscramblePromptLabel')));
        }
    }

    function cloneUnscrambleUnits(units) {
        return (Array.isArray(units) ? units : []).map(function (unit, index) {
            const row = (unit && typeof unit === 'object') ? unit : {};
            return {
                id: toInt(row.id) || (index + 1),
                text: String(row.text || ''),
                movable: !!row.movable,
                target_position: Math.max(0, toInt(row.target_position) || index)
            };
        });
    }

    function getUnscrambleMovableSlotIndices(units) {
        const slots = [];
        (Array.isArray(units) ? units : []).forEach(function (unit, index) {
            if (unit && unit.movable) {
                slots.push(index);
            }
        });
        return slots;
    }

    function applyUnscrambleMovableUnitOrder(units, movableUnits) {
        const sourceUnits = cloneUnscrambleUnits(units);
        const sourceMovableUnits = Array.isArray(movableUnits) ? movableUnits : [];
        let movableIndex = 0;

        return sourceUnits.map(function (unit) {
            if (!unit.movable) {
                return unit;
            }

            const nextUnit = sourceMovableUnits[movableIndex] || unit;
            movableIndex += 1;
            return {
                id: toInt(nextUnit.id) || unit.id,
                text: String(nextUnit.text || ''),
                movable: true,
                target_position: unit.target_position
            };
        });
    }

    function getUnscrambleMovableSignature(units) {
        return (Array.isArray(units) ? units : []).map(function (unit) {
            return String(toInt(unit && unit.id));
        }).join(',');
    }

    function countUnscrambleVisibleMatches(targetUnits, currentUnits) {
        const sourceTargetUnits = Array.isArray(targetUnits) ? targetUnits : [];
        const sourceCurrentUnits = Array.isArray(currentUnits) ? currentUnits : [];
        const totalCount = Math.min(sourceTargetUnits.length, sourceCurrentUnits.length);
        let matchedCount = 0;

        for (let index = 0; index < totalCount; index += 1) {
            const targetUnit = sourceTargetUnits[index] || null;
            const currentUnit = sourceCurrentUnits[index] || null;
            if (!(targetUnit && targetUnit.movable) || !(currentUnit && currentUnit.movable)) {
                continue;
            }

            if (currentUnit.text === targetUnit.text) {
                matchedCount += 1;
            }
        }

        return matchedCount;
    }

    function improveUnscrambleMovableOrder(targetUnits, movableUnits) {
        let bestOrder = Array.isArray(movableUnits) ? movableUnits.slice() : [];
        let bestUnits = applyUnscrambleMovableUnitOrder(targetUnits, bestOrder);
        let bestScore = countUnscrambleVisibleMatches(targetUnits, bestUnits);
        let improved = true;

        while (improved && bestScore > 0) {
            improved = false;

            for (let leftIndex = 0; leftIndex < bestOrder.length; leftIndex += 1) {
                let didSwap = false;

                for (let rightIndex = leftIndex + 1; rightIndex < bestOrder.length; rightIndex += 1) {
                    const candidateOrder = bestOrder.slice();
                    const swappedUnit = candidateOrder[leftIndex];
                    candidateOrder[leftIndex] = candidateOrder[rightIndex];
                    candidateOrder[rightIndex] = swappedUnit;

                    const candidateUnits = applyUnscrambleMovableUnitOrder(targetUnits, candidateOrder);
                    const candidateScore = countUnscrambleVisibleMatches(targetUnits, candidateUnits);
                    if (candidateScore < bestScore) {
                        bestOrder = candidateOrder;
                        bestUnits = candidateUnits;
                        bestScore = candidateScore;
                        improved = true;
                        didSwap = true;
                        break;
                    }
                }

                if (didSwap) {
                    break;
                }
            }
        }

        return {
            movableUnits: bestOrder,
            fullUnits: bestUnits,
            score: bestScore
        };
    }

    function buildUnscrambleOrder(units, maxAttempts) {
        const sourceUnits = cloneUnscrambleUnits(units);
        const movableUnits = sourceUnits.filter(function (unit) {
            return !!unit.movable;
        });
        if (movableUnits.length < 2) {
            return sourceUnits;
        }

        const signature = getUnscrambleMovableSignature(movableUnits);
        const attempts = Math.max(8, (toInt(maxAttempts) || 6) * 4);
        let bestResult = improveUnscrambleMovableOrder(sourceUnits, movableUnits.slice());
        let bestIsDifferent = false;

        for (let attemptIndex = 0; attemptIndex < attempts; attemptIndex += 1) {
            const shuffledMovable = shuffle(movableUnits);
            const improvedResult = improveUnscrambleMovableOrder(sourceUnits, shuffledMovable);
            if (getUnscrambleMovableSignature(improvedResult.movableUnits) === signature) {
                continue;
            }

            if (!bestIsDifferent || improvedResult.score < bestResult.score) {
                bestResult = improvedResult;
                bestIsDifferent = true;
            }

            if (bestResult.score <= 0) {
                break;
            }
        }

        if (!bestIsDifferent) {
            const rotatedMovable = movableUnits.slice(1).concat(movableUnits.slice(0, 1));
            const rotatedResult = improveUnscrambleMovableOrder(sourceUnits, rotatedMovable);
            if (getUnscrambleMovableSignature(rotatedResult.movableUnits) !== signature) {
                bestResult = rotatedResult;
            }
        }

        return bestResult.fullUnits;
    }

    function findUnscrambleSwapIndex(units, currentIndex, moveDirection) {
        const direction = moveDirection === 'earlier' ? -1 : 1;
        let pointer = currentIndex + direction;
        while (pointer >= 0 && pointer < units.length) {
            if (units[pointer] && units[pointer].movable) {
                return pointer;
            }
            pointer += direction;
        }
        return -1;
    }

    function reorderUnscrambleUnits(units, currentIndex, targetIndex) {
        const sourceUnits = cloneUnscrambleUnits(units);
        const movableSlotIndices = getUnscrambleMovableSlotIndices(sourceUnits);
        const sourceSlot = movableSlotIndices.indexOf(currentIndex);
        const targetSlot = movableSlotIndices.indexOf(targetIndex);

        if (sourceSlot < 0 || targetSlot < 0 || sourceSlot === targetSlot) {
            return null;
        }

        const movableUnits = movableSlotIndices.map(function (slotIndex) {
            return sourceUnits[slotIndex];
        });
        const movedUnit = movableUnits.splice(sourceSlot, 1)[0];
        movableUnits.splice(targetSlot, 0, movedUnit);

        return applyUnscrambleMovableUnitOrder(sourceUnits, movableUnits);
    }

    function evaluateUnscrambleOrder(run) {
        const targetWord = run && run.currentWord;
        const currentUnits = Array.isArray(run && run.currentOrder) ? run.currentOrder : [];
        const targetUnits = Array.isArray(targetWord && targetWord.unscramble_units) ? targetWord.unscramble_units : [];
        const totalCount = Math.min(currentUnits.length, targetUnits.length);
        const correctUnitIds = {};
        const incorrectUnitIds = {};
        let matchedCount = 0;
        let movableCount = 0;

        for (let index = 0; index < totalCount; index += 1) {
            const currentUnit = currentUnits[index] || null;
            const targetUnit = targetUnits[index] || null;
            const currentId = toInt(currentUnit && currentUnit.id);
            const currentMovable = !!(currentUnit && currentUnit.movable);

            if (!currentMovable) {
                continue;
            }

            movableCount += 1;
            if (currentId > 0 && currentUnit.text === targetUnit?.text) {
                correctUnitIds[currentId] = true;
                matchedCount += 1;
            } else if (currentId > 0) {
                incorrectUnitIds[currentId] = true;
            }
        }

        return {
            matchedCount: matchedCount,
            totalCount: movableCount,
            correctUnitIds: correctUnitIds,
            incorrectUnitIds: incorrectUnitIds
        };
    }

    function getLineupPromptState(run, word, gameSlug) {
        if (!run || !word) {
            return null;
        }

        const wordId = toInt(word.id);
        if (!wordId) {
            return null;
        }

        run.lineupPromptState = (run.lineupPromptState && typeof run.lineupPromptState === 'object')
            ? run.lineupPromptState
            : {};

        if (!run.lineupPromptState[wordId]) {
            run.lineupPromptState[wordId] = {
                target: word,
                recordingType: '',
                gameSlug: normalizeGameSlug(gameSlug || LINEUP_GAME_SLUG),
                exposureTracked: false,
                hadWrongBefore: false
            };
        }

        return run.lineupPromptState[wordId];
    }

    function getLineupCardText(word, allowIpa) {
        const candidates = [
            word && word.title,
            word && word.label,
            word && word.prompt_label,
            word && word.translation,
            word && word.recording_text,
            allowIpa && word && word.recording_ipa
        ];

        for (let index = 0; index < candidates.length; index += 1) {
            const candidate = String(candidates[index] || '').trim();
            if (candidate) {
                if (index === 4 && root.LLZazaki) return root.LLZazaki.display(candidate);
                return index < 3 ? gameWordText(word, candidate) : candidate;
            }
        }

        return '';
    }

    function getLineupCardWordForButton(ctx, $button) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || !run.currentOrder) {
            return null;
        }

        const $card = $button.closest('[data-ll-wordset-lineup-card]');
        if (!$card || !$card.length) {
            return null;
        }

        const words = Array.isArray(run.currentOrder) ? run.currentOrder : [];
        const wordId = toInt($card.attr('data-word-id'));
        if (wordId > 0) {
            for (let index = 0; index < words.length; index += 1) {
                if (toInt(words[index] && words[index].id) === wordId) {
                    return words[index];
                }
            }
        }

        const cardIndex = toInt($card.attr('data-lineup-index')) - 1;
        if (!isFinite(cardIndex) || cardIndex < 0 || cardIndex >= words.length) {
            return null;
        }

        return words[cardIndex];
    }

    function renderLineupSequence(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || !run.currentSequence) {
            resetLineupStage(ctx);
            return;
        }

        const sequence = run.currentSequence;
        const direction = normalizeLineupDirection(sequence.direction);
        const words = Array.isArray(run.currentOrder) ? run.currentOrder.slice() : [];
        const checkState = (run.lineupCheck && typeof run.lineupCheck === 'object') ? run.lineupCheck : null;
        stopLineupCardAudio(ctx);

        if (ctx.$lineupProgress && ctx.$lineupProgress.length) {
            ctx.$lineupProgress.text(formatMessage(
                gameText(ctx, 'gamesLineupProgress'),
                [Math.max(1, toInt(run.currentSequenceIndex) + 1), Math.max(1, getRunTotalRounds(run))]
            ));
        }
        if (ctx.$lineupCategory && ctx.$lineupCategory.length) {
            ctx.$lineupCategory.text(String(sequence.category_name || ''));
        }
        if (ctx.$lineupInstruction && ctx.$lineupInstruction.length) {
            ctx.$lineupInstruction.text(String(gameText(ctx, 'gamesLineupInstruction')));
        }
        setLineupPrompt(ctx, null);

        if (ctx.$lineupCards && ctx.$lineupCards.length) {
            const markup = words.map(function (word, index) {
                const wordId = toInt(word && word.id);
                const isCorrect = !!(checkState && checkState.correctWordIds && checkState.correctWordIds[wordId]);
                const isIncorrect = !!(checkState && checkState.incorrectWordIds && checkState.incorrectWordIds[wordId]);
                const canMoveEarlier = !run.sequenceLocked && index > 0;
                const canMoveLater = !run.sequenceLocked && index < (words.length - 1);
                const cardText = getLineupCardText(word, ctx.allowIpa);
                const hasCardAudio = !!selectLineupCardAudioSource(word).url;

                return '' +
                    '<li class="ll-wordset-lineup-stage__card'
                        + (isCorrect ? ' is-correct' : '')
                        + (isIncorrect ? ' is-incorrect' : '')
                        + '" data-ll-wordset-lineup-card data-lineup-index="' + escapeHtml(String(index + 1)) + '" data-word-id="' + escapeHtml(String(wordId)) + '">' +
                        '<div class="ll-wordset-lineup-stage__card-order" aria-hidden="true">' + escapeHtml(String(index + 1)) + '</div>' +
                        '<div class="ll-wordset-lineup-stage__card-body">' +
                            '<p class="ll-wordset-lineup-stage__card-text" dir="auto">' + escapeHtml(String(cardText || '')) + '</p>' +
                            '<button type="button" class="ll-wordset-lineup-stage__card-audio ll-prompt-audio-button" data-ll-wordset-lineup-audio aria-label="' + escapeHtml(String(gameText(ctx, 'gamesReplayRun'))) + '"' + (hasCardAudio ? '' : ' disabled') + '>' +
                                '<span class="ll-repeat-audio-ui">' +
                                    '<span class="ll-repeat-icon-wrap" aria-hidden="true">' +
                                        '<span class="ll-audio-play-icon" aria-hidden="true">' +
                                            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="7 6 11 12" focusable="false" aria-hidden="true">' +
                                                '<path d="M9.2 6.5c-.8-.5-1.8.1-1.8 1v9c0 .9 1 1.5 1.8 1l8.3-4.5c.8-.4.8-1.6 0-2L9.2 6.5z" fill="currentColor"/>' +
                                            '</svg>' +
                                        '</span>' +
                                    '</span>' +
                                    '<span class="ll-audio-mini-visualizer" aria-hidden="true">' +
                                        '<span class="bar" data-bar="1"></span>' +
                                        '<span class="bar" data-bar="2"></span>' +
                                        '<span class="bar" data-bar="3"></span>' +
                                        '<span class="bar" data-bar="4"></span>' +
                                        '<span class="bar" data-bar="5"></span>' +
                                        '<span class="bar" data-bar="6"></span>' +
                                    '</span>' +
                                '</span>' +
                            '</button>' +
                            '<div class="ll-wordset-lineup-stage__card-actions">' +
                                '<button type="button" class="ll-wordset-lineup-stage__move" data-ll-wordset-lineup-move="earlier"' + (canMoveEarlier ? '' : ' disabled') + '>' +
                                    '<span aria-hidden="true">' + escapeHtml(getLineupMoveArrow(direction, 'earlier')) + '</span>' +
                                    '<span class="screen-reader-text">' + escapeHtml(String(gameText(ctx, 'gamesLineupMoveEarlier'))) + '</span>' +
                                '</button>' +
                                '<button type="button" class="ll-wordset-lineup-stage__move" data-ll-wordset-lineup-move="later"' + (canMoveLater ? '' : ' disabled') + '>' +
                                    '<span aria-hidden="true">' + escapeHtml(getLineupMoveArrow(direction, 'later')) + '</span>' +
                                    '<span class="screen-reader-text">' + escapeHtml(String(gameText(ctx, 'gamesLineupMoveLater'))) + '</span>' +
                                '</button>' +
                            '</div>' +
                        '</div>' +
                    '</li>';
            }).join('');

            ctx.$lineupCards.html(markup).attr('dir', direction);
        }

        if (ctx.$lineupShuffle && ctx.$lineupShuffle.length) {
            ctx.$lineupShuffle.prop('hidden', false).prop('disabled', !!run.sequenceLocked || words.length < 2);
        }
        if (ctx.$lineupSkip && ctx.$lineupSkip.length) {
            ctx.$lineupSkip.prop('hidden', true).prop('disabled', true);
        }
        if (ctx.$lineupCheck && ctx.$lineupCheck.length) {
            ctx.$lineupCheck
                .text(String(gameText(ctx, 'gamesLineupCheck')))
                .removeClass('ll-wordset-lineup-stage__action--ghost ll-wordset-lineup-stage__action--skip')
                .addClass('ll-wordset-lineup-stage__action--primary')
                .prop('hidden', false);
            ctx.$lineupCheck.prop('disabled', !!run.sequenceLocked || words.length < 2);
        }
        if (ctx.$lineupNext && ctx.$lineupNext.length) {
            const isLastSequence = (toInt(run.currentSequenceIndex) + 1) >= getRunTotalRounds(run);
            ctx.$lineupNext
                .text(String(isLastSequence
                    ? (gameText(ctx, 'gamesLineupFinish'))
                    : (gameText(ctx, 'gamesLineupNext'))))
                .prop('hidden', !run.sequenceLocked)
                .prop('disabled', !run.sequenceLocked);
        }
    }

    function moveLineupCard(ctx, index, direction) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || run.sequenceLocked) {
            return false;
        }

        const currentOrder = Array.isArray(run.currentOrder) ? run.currentOrder.slice() : [];
        const currentIndex = parseInt(index, 10);
        if (!currentOrder.length || !isFinite(currentIndex) || currentIndex < 0 || currentIndex >= currentOrder.length) {
            return false;
        }

        let targetIndex = currentIndex;
        if (direction === 'earlier') {
            targetIndex -= 1;
        } else if (direction === 'later') {
            targetIndex += 1;
        }
        if (targetIndex < 0 || targetIndex >= currentOrder.length || targetIndex === currentIndex) {
            return false;
        }

        const moved = currentOrder.splice(currentIndex, 1)[0];
        currentOrder.splice(targetIndex, 0, moved);
        run.currentOrder = currentOrder;
        clearLineupCheck(run);
        setLineupStatus(ctx, '', '');
        renderLineupSequence(ctx);
        return true;
    }

    function shuffleLineupCards(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || run.sequenceLocked || !run.currentSequence) {
            return false;
        }

        const sourceWords = Array.isArray(run.currentSequence.words) ? run.currentSequence.words : [];
        if (sourceWords.length < 2) {
            return false;
        }

        const gameConfig = getGameConfig(ctx, run) || {};
        run.currentOrder = shuffleUntilDifferent(sourceWords, toInt(gameConfig.shuffleRetries) || 6);
        clearLineupCheck(run);
        setLineupStatus(ctx, '', '');
        renderLineupSequence(ctx);
        return true;
    }

    function markLineupIncorrectWords(run) {
        if (!run || !run.currentSequence) {
            return {
                matchedCount: 0,
                totalCount: 0,
                correctWordIds: {},
                incorrectWordIds: {}
            };
        }

        const currentWords = Array.isArray(run.currentOrder) ? run.currentOrder : [];
        const targetWords = Array.isArray(run.currentSequence.words) ? run.currentSequence.words : [];
        const totalCount = Math.min(currentWords.length, targetWords.length);
        const correctWordIds = {};
        const incorrectWordIds = {};
        let matchedCount = 0;

        for (let index = 0; index < totalCount; index += 1) {
            const currentWord = currentWords[index];
            const targetWord = targetWords[index];
            const currentWordId = toInt(currentWord && currentWord.id);
            const targetWordId = toInt(targetWord && targetWord.id);

            if (currentWordId > 0 && currentWordId === targetWordId) {
                correctWordIds[currentWordId] = true;
                matchedCount += 1;
                continue;
            }

            if (currentWordId > 0) {
                incorrectWordIds[currentWordId] = true;
                const currentPrompt = getLineupPromptState(run, currentWord);
                if (currentPrompt) {
                    currentPrompt.hadWrongBefore = true;
                }
            }

            if (targetWordId > 0) {
                incorrectWordIds[targetWordId] = true;
                const targetPrompt = getLineupPromptState(run, targetWord);
                if (targetPrompt) {
                    targetPrompt.hadWrongBefore = true;
                }
            }
        }

        return {
            matchedCount: matchedCount,
            totalCount: totalCount,
            correctWordIds: correctWordIds,
            incorrectWordIds: incorrectWordIds
        };
    }

    function showLineupSequence(ctx, index) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run)) {
            return;
        }

        const targetIndex = Math.max(0, toInt(index));
        if (targetIndex >= getRunTotalRounds(run)) {
            finishLineupRun(ctx);
            return;
        }

        const sequence = run.sequences[targetIndex];
        if (!sequence || !Array.isArray(sequence.words) || !sequence.words.length) {
            finishLineupRun(ctx);
            return;
        }

        run.currentSequenceIndex = targetIndex;
        run.currentSequence = sequence;
        run.currentOrder = shuffleUntilDifferent(sequence.words, toInt((getGameConfig(ctx, run) || {}).shuffleRetries) || 6);
        run.currentAttemptCount = 0;
        run.sequenceLocked = false;
        run.lineupCheck = null;
        run.lineupPromptState = {};
        sequence.words.forEach(function (word) {
            getLineupPromptState(run, word);
        });
        setLineupStatus(ctx, '', '');
        renderLineupSequence(ctx);
    }

    function finishLineupRun(ctx) {
        const run = ctx && ctx.run;
        if (!run || run.ended) {
            return;
        }

        run.ended = true;
        run.sequenceLocked = true;
        pausePromptAudio(ctx);
        stopLineupCardAudio(ctx);
        stopFeedbackAudio(ctx);
        stopTransientAudio(ctx);
        resetRunControls(run);
        clearControlUi(ctx);
        updatePauseUi(ctx);
        flushProgress(ctx);

        showOverlay(
            ctx,
            String(gameText(ctx, 'gamesLineupDoneTitle')),
            formatMessage(gameText(ctx, 'gamesLineupSummary'), [
                toInt(run.perfectSequenceCount),
                Math.max(1, getRunTotalRounds(run)),
                Math.max(0, toInt(run.retryCount))
            ]),
            {
                mode: 'game-over',
                primaryLabel: String(gameText(ctx, 'gamesNewGame'))
            }
        );
    }

    function advanceLineupSequence(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || run.ended) {
            return;
        }

        const nextIndex = toInt(run.currentSequenceIndex) + 1;
        if (nextIndex >= getRunTotalRounds(run)) {
            finishLineupRun(ctx);
            return;
        }

        showLineupSequence(ctx, nextIndex);
    }

    function checkLineupSequence(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isLineupRun(ctx, run) || run.ended || run.sequenceLocked || !run.currentSequence) {
            return;
        }

        run.currentAttemptCount = Math.max(0, toInt(run.currentAttemptCount)) + 1;
        const check = markLineupIncorrectWords(run);
        run.lineupCheck = check;

        if (check.matchedCount < check.totalCount) {
            run.retryCount = Math.max(0, toInt(run.retryCount)) + 1;
            setLineupStatus(
                ctx,
                formatMessage(
                    gameText(ctx, 'gamesLineupTryAgain'),
                    [check.matchedCount, Math.max(1, check.totalCount)]
                ),
                'incorrect'
            );
            renderLineupSequence(ctx);
            return;
        }

        run.sequenceLocked = true;
        run.promptsResolved = Math.max(0, toInt(run.promptsResolved)) + 1;
        if (toInt(run.currentAttemptCount) <= 1) {
            run.perfectSequenceCount = Math.max(0, toInt(run.perfectSequenceCount)) + 1;
        }

        (Array.isArray(run.currentSequence.words) ? run.currentSequence.words : []).forEach(function (word) {
            const promptState = getLineupPromptState(run, word);
            if (!promptState) {
                return;
            }

            queueExposureOnce(ctx, promptState, {
                event_source: 'lineup',
                sequence_direction: normalizeLineupDirection(run.currentSequence.direction),
                sequence_length: Math.max(0, toInt(run.currentSequence.word_count) || (run.currentSequence.words || []).length)
            });
            queueOutcome(ctx, promptState, true, !!promptState.hadWrongBefore, {
                event_source: 'lineup',
                sequence_category_id: toInt(run.currentSequence.category_id),
                sequence_category_name: String(run.currentSequence.category_name || ''),
                sequence_direction: normalizeLineupDirection(run.currentSequence.direction),
                sequence_length: Math.max(0, toInt(run.currentSequence.word_count) || (run.currentSequence.words || []).length),
                sequence_attempts: Math.max(1, toInt(run.currentAttemptCount)),
                needed_retry: promptState.hadWrongBefore ? 1 : 0
            });
        });

        setLineupStatus(ctx, String(gameText(ctx, 'gamesLineupCorrect')), 'correct');
        renderLineupSequence(ctx);
    }

    function renderUnscrambleWord(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || !run.currentWord) {
            resetLineupStage(ctx);
            return;
        }

        const word = run.currentWord;
        const direction = normalizeLineupDirection(word.unscramble_direction);
        const units = Array.isArray(run.currentOrder) ? run.currentOrder.slice() : [];
        const checkState = (run.lineupCheck && typeof run.lineupCheck === 'object') ? run.lineupCheck : null;

        if (ctx.$lineupProgress && ctx.$lineupProgress.length) {
            ctx.$lineupProgress.text(formatMessage(
                gameText(ctx, 'gamesUnscrambleProgress'),
                [Math.max(1, toInt(run.currentWordIndex) + 1), Math.max(1, getRunTotalRounds(run))]
            ));
        }
        if (ctx.$lineupCategory && ctx.$lineupCategory.length) {
            ctx.$lineupCategory.text(String(word.category_name || ''));
        }
        if (ctx.$lineupInstruction && ctx.$lineupInstruction.length) {
            ctx.$lineupInstruction.text(String(gameText(ctx, 'gamesUnscrambleInstruction')));
        }
        setLineupPrompt(ctx, {
            type: String(word.unscramble_prompt_type || ''),
            text: String(word.unscramble_prompt_text || ''),
            image: String(word.unscramble_prompt_image || '')
        });

        if (ctx.$lineupCards && ctx.$lineupCards.length) {
            const unitCount = Math.max(1, units.length);
            const markup = units.map(function (unit, index) {
                const unitId = toInt(unit && unit.id);
                const isMovable = !!(unit && unit.movable);
                const isCorrect = !!(checkState && checkState.correctUnitIds && checkState.correctUnitIds[unitId]);
                const isIncorrect = !!(checkState && checkState.incorrectUnitIds && checkState.incorrectUnitIds[unitId]);
                const tileText = String(unit && unit.text || '');
                const tileAriaLabel = tileText.trim() !== ''
                    ? tileText
                    : String(gameText(ctx, 'gamesUnscrambleStaticTile'));

                return '' +
                    '<li class="ll-wordset-lineup-stage__card ll-wordset-lineup-stage__card--tile'
                        + (isMovable ? '' : ' is-static')
                        + (isCorrect ? ' is-correct' : '')
                        + (isIncorrect ? ' is-incorrect' : '')
                        + '" data-ll-wordset-lineup-card'
                        + (isMovable ? ' data-ll-wordset-unscramble-tile="1" tabindex="0"' : '')
                        + ' data-lineup-index="' + escapeHtml(String(index + 1)) + '" data-unit-id="' + escapeHtml(String(unitId)) + '"'
                        + (isMovable ? ' aria-label="' + escapeHtml(tileAriaLabel) + '"' : ' aria-hidden="true"') + '>' +
                        '<div class="ll-wordset-lineup-stage__card-body">' +
                            '<p class="ll-wordset-lineup-stage__card-text ll-wordset-lineup-stage__card-text--tile" dir="auto">' + escapeHtml(tileText || '\u00A0') + '</p>' +
                        '</div>' +
                    '</li>';
            }).join('');

            ctx.$lineupCards
                .html(markup)
                .attr('dir', direction)
                .css('--ll-unscramble-unit-count', String(unitCount));
        }

        if (ctx.$lineupShuffle && ctx.$lineupShuffle.length) {
            ctx.$lineupShuffle.prop('hidden', true).prop('disabled', true);
        }
        if (ctx.$lineupSkip && ctx.$lineupSkip.length) {
            ctx.$lineupSkip
                .text(String(gameText(ctx, 'gamesUnscrambleSkip')))
                .prop('hidden', !!run.sequenceLocked)
                .prop('disabled', !!run.sequenceLocked);
        }
        if (ctx.$lineupCheck && ctx.$lineupCheck.length) {
            ctx.$lineupCheck
                .text(String(gameText(ctx, 'gamesLineupCheck')))
                .removeClass('ll-wordset-lineup-stage__action--ghost ll-wordset-lineup-stage__action--skip')
                .addClass('ll-wordset-lineup-stage__action--primary')
                .prop('hidden', true)
                .prop('disabled', true);
        }
        if (ctx.$lineupNext && ctx.$lineupNext.length) {
            ctx.$lineupNext
                .text(String(gameText(ctx, 'gamesLineupNext')))
                .prop('hidden', true)
                .prop('disabled', true);
        }
    }

    function getUnscrambleSolvedWordAudioSource(word) {
        const currentWord = (word && typeof word === 'object') ? word : {};
        const preferredSource = String(currentWord.speaking_best_correct_audio_url || '').trim();
        if (preferredSource) {
            return preferredSource;
        }

        const selectedPromptAudio = selectPromptAudio(currentWord, ['isolation']);
        if (selectedPromptAudio && selectedPromptAudio.url) {
            return String(selectedPromptAudio.url).trim();
        }

        return String(currentWord.audio || '').trim();
    }

    function queueUnscrambleSolvedWordAdvance(ctx, run, word, movement) {
        if (!ctx || !run || !word || run.ended || run.unscrambleCompletionQueued) {
            return;
        }

        const solvedWord = word;
        const solvedWordIndex = Math.max(0, toInt(run.currentWordIndex));
        const solvedWordId = toInt(solvedWord && solvedWord.id);
        const audioSource = getUnscrambleSolvedWordAudioSource(solvedWord);

        run.unscrambleCompletionQueued = true;

        let playback = playFeedbackSound(ctx, 'correct');
        if (audioSource) {
            playback = playback.then(function () {
                if (!ctx.run || ctx.run !== run || run.ended || run.currentWord !== solvedWord || !run.sequenceLocked) {
                    return false;
                }

                return playQueuedAudioSources(ctx, [audioSource], {
                    cacheKey: 'unscramble-word:' + String(solvedWordId > 0 ? solvedWordId : audioSource),
                    volume: getPromptAudioVolume(ctx, run),
                    pausePrompt: false
                });
            });
        }

        const settledPlayback = Promise.resolve(playback).catch(function () {
            return false;
        });
        Promise.all([settledPlayback, movement]).then(function () {
            if (!ctx.run || ctx.run !== run || run.ended || !run.sequenceLocked || run.currentWord !== solvedWord) {
                return;
            }
            if (Math.max(0, toInt(run.currentWordIndex)) !== solvedWordIndex) {
                return;
            }
            if (solvedWordId > 0 && toInt(run.currentWord && run.currentWord.id) !== solvedWordId) {
                return;
            }

            advanceUnscrambleWord(ctx);
        });
    }

    function syncUnscrambleStatus(ctx, tilePositions) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || !run.currentWord) {
            return;
        }

        const check = evaluateUnscrambleOrder(run);
        run.lineupCheck = check;

        const solved = check.totalCount > 0 && check.matchedCount >= check.totalCount;
        if (solved) {
            if (!run.sequenceLocked) {
                const promptState = getLineupPromptState(run, run.currentWord, UNSCRAMBLE_GAME_SLUG);
                run.sequenceLocked = true;
                run.promptsResolved = Math.max(0, toInt(run.promptsResolved)) + 1;
                run.solvedWordCount = Math.max(0, toInt(run.solvedWordCount)) + 1;

                if (promptState) {
                    const neededRetry = Math.max(0, toInt(run.currentMoveCount)) > 0;
                    queueExposureOnce(ctx, promptState, {
                        event_source: 'unscramble',
                        prompt_type: String(run.currentWord.unscramble_prompt_type || ''),
                        tile_count: check.totalCount
                    });
                    queueOutcome(ctx, promptState, true, neededRetry, {
                        event_source: 'unscramble',
                        prompt_type: String(run.currentWord.unscramble_prompt_type || ''),
                        tile_count: check.totalCount,
                        moves: Math.max(0, toInt(run.currentMoveCount)),
                        needed_retry: neededRetry ? 1 : 0
                    });
                }
            }

            setLineupStatus(ctx, String(gameText(ctx, 'gamesUnscrambleCorrect')), 'correct');
        } else {
            setLineupStatus(
                ctx,
                formatMessage(
                    gameText(ctx, 'gamesUnscrambleStatus'),
                    [Math.max(0, check.matchedCount), Math.max(1, check.totalCount)]
                ),
                'progress'
            );
        }

        renderUnscrambleWord(ctx);
        const movement = animateUnscrambleTiles(ctx, tilePositions);
        if (solved) {
            queueUnscrambleSolvedWordAdvance(ctx, run, run.currentWord, movement);
        }
    }

    function captureUnscrambleTilePositions(ctx) {
        const cards = ctx.$lineupCards.get(0);
        if (!cards || typeof cards.animate !== 'function'
            || (root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
            return null;
        }

        const positions = new Map();
        for (const tile of cards.querySelectorAll(UNSCRAMBLE_TILE_SELECTOR)) {
            positions.set(tile.dataset.unitId, {
                index: tile.dataset.lineupIndex,
                rect: tile.getBoundingClientRect()
            });
        }
        return positions;
    }

    function animateUnscrambleTiles(ctx, positions) {
        if (!positions) {
            return;
        }

        const movements = [];
        for (const tile of ctx.$lineupCards.get(0).querySelectorAll(UNSCRAMBLE_TILE_SELECTOR)) {
            const previous = positions.get(tile.dataset.unitId);
            if (!previous || previous.index === tile.dataset.lineupIndex) {
                continue;
            }
            const current = tile.getBoundingClientRect();
            const x = previous.rect.left - current.left + (previous.rect.width - current.width) / 2;
            const y = previous.rect.top - current.top + (previous.rect.height - current.height) / 2;
            if (Math.abs(x) < 0.5 && Math.abs(y) < 0.5) {
                continue;
            }
            const animation = tile.animate([
                { transform: 'translate(' + String(x) + 'px, ' + String(y) + 'px)' },
                { transform: 'none' }
            ], { id: UNSCRAMBLE_MOVE_ANIMATION_ID, duration: 210, easing: 'ease-out' });
            movements.push(Promise.resolve(animation.finished).catch(function () { return false; }));
        }
        return Promise.all(movements);
    }

    function moveUnscrambleTile(ctx, index, direction) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.sequenceLocked) {
            return false;
        }

        const currentOrder = cloneUnscrambleUnits(run.currentOrder);
        const currentIndex = parseInt(index, 10);
        if (!currentOrder.length || !isFinite(currentIndex) || currentIndex < 0 || currentIndex >= currentOrder.length) {
            return false;
        }
        if (!currentOrder[currentIndex] || !currentOrder[currentIndex].movable) {
            return false;
        }

        const targetIndex = findUnscrambleSwapIndex(currentOrder, currentIndex, direction);
        if (targetIndex < 0 || targetIndex === currentIndex) {
            return false;
        }

        return moveUnscrambleTileToIndex(ctx, currentIndex, targetIndex);
    }

    function moveUnscrambleTileToIndex(ctx, currentIndex, targetIndex) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.sequenceLocked) {
            return false;
        }

        const reorderedUnits = reorderUnscrambleUnits(run.currentOrder, parseInt(currentIndex, 10), parseInt(targetIndex, 10));
        if (!reorderedUnits) {
            return false;
        }

        const tilePositions = captureUnscrambleTilePositions(ctx);
        teardownUnscrambleDrag(ctx);
        run.currentOrder = reorderedUnits;
        run.currentMoveCount = Math.max(0, toInt(run.currentMoveCount)) + 1;
        run.moveCount = Math.max(0, toInt(run.moveCount)) + 1;
        syncUnscrambleStatus(ctx, tilePositions);
        return true;
    }

    function getChangedTouchByIdentifier(touchList, touchId) {
        if (!touchList || typeof touchList.length !== 'number' || touchList.length < 1) {
            return null;
        }

        if (touchId === null || typeof touchId === 'undefined') {
            return touchList[0] || null;
        }

        for (let index = 0; index < touchList.length; index += 1) {
            if (touchList[index] && touchList[index].identifier === touchId) {
                return touchList[index];
            }
        }

        return null;
    }

    function getEventClientPoint(event, touchId) {
        if (!event || typeof event !== 'object') {
            return null;
        }

        const activeTouch = getChangedTouchByIdentifier(event.touches, touchId)
            || getChangedTouchByIdentifier(event.changedTouches, touchId);
        if (activeTouch) {
            return {
                x: Number(activeTouch.clientX) || 0,
                y: Number(activeTouch.clientY) || 0
            };
        }

        if (typeof event.clientX === 'number' || typeof event.clientY === 'number') {
            return {
                x: Number(event.clientX) || 0,
                y: Number(event.clientY) || 0
            };
        }

        return null;
    }

    function focusUnscrambleTile(ctx, unitId, preventScroll = false) {
        const targetUnitId = toInt(unitId);
        if (!ctx || !targetUnitId || !ctx.$lineupCards || !ctx.$lineupCards.length) {
            return;
        }

        const tile = ctx.$lineupCards.get(0).querySelector(UNSCRAMBLE_TILE_SELECTOR + '[data-unit-id="' + String(targetUnitId) + '"]');
        if (tile) {
            tile.focus({ preventScroll: preventScroll });
        }
    }

    function getUnscrambleKeyboardMoveDirection(direction, event) {
        const isRtl = normalizeLineupDirection(direction) === 'rtl';
        if (matchesKey(event, ['arrowleft', 'a'], ['arrowleft', 'keya'])) {
            return isRtl ? 'later' : 'earlier';
        }
        if (matchesKey(event, ['arrowright', 'd'], ['arrowright', 'keyd'])) {
            return isRtl ? 'earlier' : 'later';
        }
        return '';
    }

    function clearUnscrambleDragUi(ctx) {
        const drag = ctx && ctx.unscrambleDrag;
        if (!drag) {
            return;
        }

        if (ctx.$lineupStage && ctx.$lineupStage.length) {
            ctx.$lineupStage.removeAttr('data-unscramble-dragging');
        }
        if (drag.$tile && drag.$tile.length) {
            drag.$tile
                .removeClass('is-dragging')
                .css('--ll-unscramble-drag-x', '0px')
                .css('--ll-unscramble-drag-y', '0px');
        }
        if (drag.$targetTile && drag.$targetTile.length) {
            drag.$targetTile.removeClass('is-drop-target');
        }
    }

    function teardownUnscrambleDrag(ctx) {
        const drag = ctx && ctx.unscrambleDrag;
        if (!drag) {
            return;
        }

        clearUnscrambleDragUi(ctx);
        if (drag.pointerId !== null && drag.tile && typeof drag.tile.releasePointerCapture === 'function') {
            try {
                drag.tile.releasePointerCapture(drag.pointerId);
            } catch (error) {
                // Ignore stale pointer capture release attempts.
            }
        }
        ctx.unscrambleDrag = null;
    }

    function setUnscrambleDragTarget(ctx, target) {
        const drag = ctx.unscrambleDrag;
        if ((drag.$targetTile ? drag.$targetTile.get(0) : null) === target) {
            return;
        }

        if (drag.$targetTile && drag.$targetTile.length) {
            drag.$targetTile.removeClass('is-drop-target');
        }

        drag.$targetTile = target ? $(target) : null;

        if (drag.$targetTile && drag.$targetTile.length) {
            drag.$targetTile.addClass('is-drop-target');
        }
    }

    function getUnscrambleDragTarget(ctx, drag, point) {
        if (!point) {
            return null;
        }

        const cards = ctx.$lineupCards.get(0);
        const board = cards.getBoundingClientRect();
        if (point.x < board.left || point.x > board.right || point.y < board.top || point.y > board.bottom) {
            return null;
        }

        // Include the original slot and fixed spaces so these locations cannot select a neighboring tile.
        const sourceLeft = board.left + drag.sourceSlot.left - cards.scrollLeft;
        const sourceTop = board.top + drag.sourceSlot.top - cards.scrollTop;
        const source = {
            left: sourceLeft, top: sourceTop,
            right: sourceLeft + drag.sourceSlot.width, bottom: sourceTop + drag.sourceSlot.height
        };
        let closest = null;
        let closestDistanceSquared = 6 ** 2;
        for (const tile of cards.querySelectorAll('[data-ll-wordset-lineup-card]')) {
            const rect = tile === drag.tile ? source : tile.getBoundingClientRect();
            const x = Math.max(0, rect.left - point.x, point.x - rect.right);
            const y = Math.max(0, rect.top - point.y, point.y - rect.bottom);
            const distanceSquared = x * x + y * y;
            if (distanceSquared < closestDistanceSquared) {
                closest = tile;
                closestDistanceSquared = distanceSquared;
            }
        }
        return closest && closest !== drag.tile && closest.matches(UNSCRAMBLE_TILE_SELECTOR) ? closest : null;
    }

    function startUnscrambleTileDrag(ctx, event, tileElement) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.ended || run.sequenceLocked || ctx.unscrambleDrag || !tileElement) {
            return;
        }
        if (shouldIgnoreSyntheticMouseFromTouch(ctx, event, 'unscramble-drag')) {
            return;
        }
        if (typeof event.button === 'number' && event.button !== 0) {
            return;
        }

        const $tile = $(tileElement);
        const sourceIndex = toInt($tile.attr('data-lineup-index')) - 1;
        const unitId = toInt($tile.attr('data-unit-id'));
        const point = getEventClientPoint(event);

        if (sourceIndex < 0 || !unitId || !point) {
            return;
        }

        const cards = ctx.$lineupCards.get(0);
        if (typeof cards.getAnimations === 'function') {
            for (const animation of cards.getAnimations({ subtree: true })) {
                if (animation.id === UNSCRAMBLE_MOVE_ANIMATION_ID) {
                    animation.cancel();
                }
            }
        }
        const board = cards.getBoundingClientRect();
        const rect = tileElement.getBoundingClientRect();

        ctx.unscrambleDrag = {
            sourceIndex: sourceIndex,
            sourceSlot: {
                left: rect.left - board.left + cards.scrollLeft,
                top: rect.top - board.top + cards.scrollTop,
                width: rect.width,
                height: rect.height
            },
            unitId: unitId,
            tile: tileElement,
            $tile: $tile,
            $targetTile: null,
            pointerId: (typeof event.pointerId === 'number') ? event.pointerId : null,
            touchId: event.changedTouches && event.changedTouches.length ? event.changedTouches[0].identifier : null,
            startX: point.x,
            startY: point.y,
            hasMoved: false
        };

        if (ctx.unscrambleDrag.pointerId !== null && typeof tileElement.setPointerCapture === 'function') {
            try {
                tileElement.setPointerCapture(ctx.unscrambleDrag.pointerId);
            } catch (error) {
                // Ignore pointer capture failures and continue with document listeners.
            }
        }

        if (event.cancelable !== false) {
            event.preventDefault();
        }
    }

    function updateUnscrambleTileDrag(ctx, event) {
        const drag = ctx && ctx.unscrambleDrag;
        if (!drag) {
            return;
        }
        if (drag.pointerId !== null && typeof event.pointerId === 'number' && event.pointerId !== drag.pointerId) {
            return;
        }
        if (drag.touchId !== null && event.changedTouches && !getChangedTouchByIdentifier(event.changedTouches, drag.touchId) && !getChangedTouchByIdentifier(event.touches, drag.touchId)) {
            return;
        }

        const point = getEventClientPoint(event, drag.touchId);
        if (!point) {
            return;
        }

        const offsetX = point.x - drag.startX;
        const offsetY = point.y - drag.startY;
        if (!drag.hasMoved && Math.sqrt((offsetX * offsetX) + (offsetY * offsetY)) < 6) {
            return;
        }

        if (!drag.hasMoved) {
            drag.hasMoved = true;
            if (ctx.$lineupStage && ctx.$lineupStage.length) {
                ctx.$lineupStage.attr('data-unscramble-dragging', '1');
            }
            drag.$tile.addClass('is-dragging');
        }

        if (event.cancelable !== false) {
            event.preventDefault();
        }

        drag.$tile
            .css('--ll-unscramble-drag-x', offsetX + 'px')
            .css('--ll-unscramble-drag-y', offsetY + 'px');
        setUnscrambleDragTarget(ctx, getUnscrambleDragTarget(ctx, drag, point));
    }

    function finishUnscrambleTileDrag(ctx, event) {
        const drag = ctx && ctx.unscrambleDrag;
        if (!drag) {
            return;
        }
        if (event && drag.pointerId !== null && typeof event.pointerId === 'number' && event.pointerId !== drag.pointerId) {
            return;
        }
        if (event && drag.touchId !== null && event.changedTouches && !getChangedTouchByIdentifier(event.changedTouches, drag.touchId)) {
            return;
        }

        if (!drag.hasMoved || !event || event.type === 'pointercancel' || event.type === 'touchcancel') {
            teardownUnscrambleDrag(ctx);
            return;
        }

        const target = getUnscrambleDragTarget(ctx, drag, getEventClientPoint(event, drag.touchId));
        if (target && moveUnscrambleTileToIndex(ctx, drag.sourceIndex, toInt(target.dataset.lineupIndex) - 1)) {
            markRunActivity(ctx);
            focusUnscrambleTile(ctx, drag.unitId, true);
        } else {
            teardownUnscrambleDrag(ctx);
        }
    }

    function skipUnscrambleWord(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.ended || run.sequenceLocked) {
            return false;
        }

        const nextIndex = toInt(run.currentWordIndex) + 1;
        if (nextIndex >= getRunTotalRounds(run)) {
            finishUnscrambleRun(ctx);
            return true;
        }

        showUnscrambleWord(ctx, nextIndex);
        return true;
    }

    function shuffleUnscrambleTiles(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.sequenceLocked || !run.currentWord) {
            return false;
        }

        const sourceUnits = Array.isArray(run.currentWord.unscramble_units) ? run.currentWord.unscramble_units : [];
        if (!sourceUnits.length || Math.max(0, toInt(run.currentWord.unscramble_movable_unit_count)) < 2) {
            return false;
        }

        const gameConfig = getGameConfig(ctx, run) || {};
        run.currentOrder = buildUnscrambleOrder(sourceUnits, toInt(gameConfig.shuffleRetries) || 6);
        run.currentMoveCount = Math.max(0, toInt(run.currentMoveCount)) + 1;
        run.moveCount = Math.max(0, toInt(run.moveCount)) + 1;
        syncUnscrambleStatus(ctx);
        return true;
    }

    function showUnscrambleWord(ctx, index) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run)) {
            return;
        }

        const targetIndex = Math.max(0, toInt(index));
        if (targetIndex >= getRunTotalRounds(run)) {
            finishUnscrambleRun(ctx);
            return;
        }

        const word = run.words[targetIndex];
        if (!word || !Array.isArray(word.unscramble_units) || !word.unscramble_units.length) {
            finishUnscrambleRun(ctx);
            return;
        }

        teardownUnscrambleDrag(ctx);
        run.currentWordIndex = targetIndex;
        run.currentWord = word;
        run.currentOrder = buildUnscrambleOrder(word.unscramble_units, toInt((getGameConfig(ctx, run) || {}).shuffleRetries) || 6);
        run.currentMoveCount = 0;
        run.sequenceLocked = false;
        run.unscrambleCompletionQueued = false;
        run.lineupCheck = null;
        getLineupPromptState(run, word, UNSCRAMBLE_GAME_SLUG);
        syncUnscrambleStatus(ctx);
    }

    function finishUnscrambleRun(ctx) {
        const run = ctx && ctx.run;
        if (!run || run.ended) {
            return;
        }

        run.ended = true;
        run.sequenceLocked = true;
        teardownUnscrambleDrag(ctx);
        pausePromptAudio(ctx);
        stopFeedbackAudio(ctx);
        stopTransientAudio(ctx);
        resetRunControls(run);
        clearControlUi(ctx);
        updatePauseUi(ctx);
        flushProgress(ctx);

        showOverlay(
            ctx,
            String(gameText(ctx, 'gamesUnscrambleDoneTitle')),
            formatMessage(gameText(ctx, 'gamesUnscrambleSummary'), [
                Math.max(0, toInt(run.solvedWordCount)),
                Math.max(1, getRunTotalRounds(run)),
                Math.max(0, toInt(run.moveCount))
            ]),
            {
                mode: 'game-over',
                primaryLabel: String(gameText(ctx, 'gamesNewGame'))
            }
        );
    }

    function advanceUnscrambleWord(ctx) {
        const run = ctx && ctx.run;
        if (!run || !isUnscrambleRun(ctx, run) || run.ended) {
            return;
        }

        const nextIndex = toInt(run.currentWordIndex) + 1;
        if (nextIndex >= getRunTotalRounds(run)) {
            finishUnscrambleRun(ctx);
            return;
        }

        showUnscrambleWord(ctx, nextIndex);
    }

    function startUnscrambleRun(ctx, entry) {
        const gameSlug = normalizeGameSlug(entry && entry.slug);
        const keepModalOpen = isRunModalVisible(ctx);
        const selectedWords = selectShuffledRoundWords(ctx, gameSlug, entry, getEntryRoundGoalCount(ctx, entry));
        if (!selectedWords.length) {
            return;
        }

        resetGamesSurface(ctx, {
            keepModalOpen: keepModalOpen
        });
        ctx.activeGameSlug = gameSlug;
        updateStageGameUi(ctx, entry);
        showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', {
            mode: 'loading',
            primaryLabel: '',
            secondaryLabel: ''
        });
        ctx.$stage.prop('hidden', false);
        setRunModalOpen(ctx, true);
        activateGameInteractionGuard();

        ctx.run = {
            slug: gameSlug,
            words: selectedWords.slice(),
            currentWordIndex: 0,
            currentWord: null,
            currentOrder: [],
            currentMoveCount: 0,
            moveCount: 0,
            solvedWordCount: 0,
            lineupPromptState: {},
            lineupCheck: null,
            sequenceLocked: false,
            unscrambleCompletionQueued: false,
            controls: {
                left: false,
                right: false,
                fire: false
            },
            coins: 0,
            lives: 1,
            promptsResolved: 0,
            totalRounds: selectedWords.length,
            paused: false,
            ended: false,
            rafId: 0
        };

        setTrackerContext(ctx);
        updatePauseUi(ctx);
        resetLineupStage(ctx);

        showUnscrambleWord(ctx, 0);
        hideOverlay(ctx);
    }

    function startLineupRun(ctx, entry) {
        const gameSlug = normalizeGameSlug(entry && entry.slug);
        const gameConfig = getGameConfig(ctx, gameSlug) || {};
        const keepModalOpen = isRunModalVisible(ctx);
        const selectedSequences = selectRoundSequences(entry, getEntryRoundGoalCount(ctx, entry));
        if (!selectedSequences.length) {
            return;
        }

        resetGamesSurface(ctx, {
            keepModalOpen: keepModalOpen
        });
        ctx.activeGameSlug = gameSlug;
        updateStageGameUi(ctx, entry);
        showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', {
            mode: 'loading',
            primaryLabel: '',
            secondaryLabel: ''
        });
        ctx.$stage.prop('hidden', false);
        setRunModalOpen(ctx, true);
        activateGameInteractionGuard();

        ctx.run = {
            slug: gameSlug,
            sequences: selectedSequences.slice(),
            currentSequenceIndex: 0,
            currentSequence: null,
            currentOrder: [],
            currentAttemptCount: 0,
            lineupPromptState: {},
            lineupCheck: null,
            sequenceLocked: false,
            controls: {
                left: false,
                right: false,
                fire: false
            },
            coins: 0,
            lives: 1,
            promptsResolved: 0,
            totalRounds: selectedSequences.length,
            retryCount: 0,
            perfectSequenceCount: 0,
            paused: false,
            ended: false,
            rafId: 0,
            lineupConfig: gameConfig
        };

        setTrackerContext(ctx);
        updatePauseUi(ctx);
        resetLineupStage(ctx);

        showLineupSequence(ctx, 0);
        hideOverlay(ctx);
    }

    function startRun(ctx, entry) {
        const gameSlug = normalizeGameSlug(entry && entry.slug);
        if (gameSlug === UNSCRAMBLE_GAME_SLUG) {
            startUnscrambleRun(ctx, entry);
            return;
        }
        if (gameSlug === LINEUP_GAME_SLUG) {
            startLineupRun(ctx, entry);
            return;
        }
        if (gameSlug === SPEAKING_PRACTICE_GAME_SLUG) {
            startSpeakingRun(ctx, entry);
            return;
        }
        if (gameSlug === SPEAKING_STACK_GAME_SLUG) {
            startSpeakingStackRun(ctx, entry);
            return;
        }
        const gameConfig = getGameConfig(ctx, gameSlug);
        if (!gameConfig) {
            return;
        }
        const keepModalOpen = isRunModalVisible(ctx);
        resetGamesSurface(ctx, {
            keepModalOpen: keepModalOpen
        });
        ctx.activeGameSlug = gameSlug;
        updateStageGameUi(ctx, entry);
        showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', {
            mode: 'loading',
            primaryLabel: '',
            secondaryLabel: ''
        });
        ctx.$stage.prop('hidden', false);
        setRunModalOpen(ctx, true);
        activateGameInteractionGuard();

        const bubble = gameSlug === BUBBLE_POP_GAME_SLUG;
        const forgiving = bubble && ctx.preReader;
        const cycle = hasBubbleCycle(entry);
        // Remaining excludes previous runs. Zero on a fresh launch means
        // the learner explicitly chose to play again after the last cycle.
        const poolSize = cycle ? (entry.bubble_cycle_remaining || entry.available_word_count) : entry.playableTargets.length;
        const cycleLimit = !bubble && toInt(entry.round_word_cap) > 0 ? Math.min(poolSize, toInt(entry.round_word_cap)) : poolSize;
        const roundGoal = forgiving ? poolSize : (cycle
            ? resolveRoundGoalCount(getSelectedRoundOption(ctx), cycleLimit)
            : getEntryRoundGoalCount(ctx, entry));
        const selectedTargets = cycle ? [] : (bubble ? selectBubbleRoundTargets(ctx, entry.playableTargets, roundGoal)
            : selectRoundTargets(entry, roundGoal));

        ctx.run = {
            slug: gameSlug,
            words: entry.words.slice(),
            playableTargets: bubble ? selectedTargets : shuffle(selectedTargets),
            requireCategoryPair: entry.requireCategoryPair === true,
            promptDeck: bubble ? selectedTargets.slice() : [],
            bubbleCycle: cycle,
            prompt: null,
            cards: [],
            bullets: [],
            explosions: [],
            decorativeBubbles: [],
            controls: {
                left: false,
                right: false,
                fire: false
            },
            coins: 0,
            lives: gameConfig.lives,
            correctAnswers: 0,
            promptsResolved: 0,
            lastFireAt: 0,
            lastFrameAt: 0,
            shipX: 0,
            shipY: 0,
            width: 720,
            height: 960,
            dpr: 1,
            metrics: null,
            stars: [],
            cardCount: gameConfig.cardCount,
            cardSpeed: 86,
            promptIdCounter: 0,
            totalRounds: cycle ? roundGoal : selectedTargets.length,
            // A capped Shooter launch without cycle metadata may be only a
            // fraction of the available words, even when "all" was selected.
            finishesPool: roundGoal >= poolSize && (bubble || cycle || entry.available_word_count <= entry.words.length),
            firstTry: 0,
            forgiving,
            promptTimer: 0,
            promptTimerReadyAt: 0,
            promptTimerRemainingMs: 0,
            decorativeBubbleIdCounter: 0,
            speedRampTurns: gameConfig.introRampTurns,
            speedRampStartFactor: gameConfig.introRampStartFactor,
            useSameCategoryDistractorsNext: false,
            awaitingPrompt: false,
            nextPreparedPrompt: null,
            nextPromptPromise: null,
            inactiveRounds: 0,
            lastResolvedPromptHadUserActivity: false,
            resumeAction: '',
            pauseReason: '',
            paused: false,
            ended: false,
            rafId: 0
        };

        const learning = gameLearningOptions(ctx, gameSlug, entry.words);
        if (learning) ctx.run.coach = root.LLGameLearning.create(learning);
        if (cycle) installBubbleCycleBatch(ctx, ctx.run, entry);
        syncCanvasSize(ctx);
        ctx.run.cardSpeed = getRunCardSpeed(ctx.run);
        ctx.run.shipX = ctx.run.width / 2;
        ctx.run.shipY = ctx.run.metrics.shipY;
        ctx.run.stars = createStageStars(ctx.run);
        updateHud(ctx);
        updatePauseUi(ctx);
        setTrackerContext(ctx);
        scrollStageIntoView(ctx);
        warmFeedbackAudioSources(ctx, gameSlug);
        startNextPrompt(ctx);
    }

    function setCatalogEntries(ctx, entries) {
        ctx.catalogEntries = $.extend({}, entries, ctx.browserSpeakingEntries);
        ctx.catalogEntry = ctx.catalogEntries[getDefaultCatalogSlug(ctx)] || null;
    }

    function bootstrapCatalog(ctx) {
        const generation = ++ctx.catalogGeneration;
        const isCurrent = () => api.__ctx === ctx && ctx.catalogGeneration === generation;
        function failed() {
            if (isCurrent()) renderAllCatalogCards(ctx, null, false);
        }
        function populate(games) {
            if (!isCurrent()) return;
            const cards = Object.values(ctx.catalogCards).filter(card => !isBrowserSpeakingGame(ctx, card.slug));
            Promise.all(cards.map(async function (card) {
                // Missing optional entries are unavailable. Only the server chooses eligible games.
                let entry = null;
                if (games[card.slug]) {
                    try {
                        const prepared = buildPreparedEntry(ctx, card.slug, games[card.slug]);
                        entry = await resolveCatalogEntryAvailability(ctx, card.slug, prepared);
                    } catch (_) { /* This card can fail without blocking the other games. */ }
                }
                if (!isCurrent()) return;
                if (entry) ctx.catalogEntries[card.slug] = entry;
                if (card.slug === ctx.defaultCatalogSlug) ctx.catalogEntry = entry;
                renderCatalogCard(ctx, card.slug, entry, false);
                if (ctx.pendingCourseGame === card.slug) {
                    ctx.pendingCourseGame = '';
                    if (entry?.launchable && !ctx.pendingLaunch && !ctx.closePictureGame) launchGame(ctx, card.slug);
                }
            })).then(function () {
                if (isCurrent()) renderSpeakingNotice(ctx, ctx.catalogEntries, false);
            });
        }
        if (ctx.offlineMode && typeof ctx.offlineBridge?.getCatalog === 'function') {
            ctx.staticCatalog = ctx.offlineBridge.getCatalog();
        }
        setCatalogEntries(ctx, {});
        renderAllCatalogCards(ctx, null, true);
        if (ctx.staticCatalog && typeof ctx.staticCatalog === 'object') {
            populate(ctx.staticCatalog);
            return;
        }

        if (!(ctx.isLoggedIn || ctx.publicGamesNonce || ctx.offlineMode) || !ctx.ajaxUrl || !ctx.wordsetId || !ctx.bootstrapAction) {
            failed();
            return;
        }

        if (ctx.bootstrapRequest && typeof ctx.bootstrapRequest.abort === 'function') {
            ctx.bootstrapRequest.abort();
        }

        ctx.bootstrapRequest = postWithDeadline(ctx.ajaxUrl, {
            action: ctx.bootstrapAction,
            nonce: ctx.nonce || ctx.publicGamesNonce,
            wordset_id: ctx.wordsetId,
            ...(ctx.lessonCategoryId != null ? { ll_game_category: ctx.lessonCategoryId } : {}),
            ...(ctx.browserSpeakingOnly ? { browser_speaking_only: '1' } : {})
        }, ctx.catalogRequestTimeoutMs).done(function (response) {
            if (!isCurrent()) return;
            const payload = response && response.success && response.data && typeof response.data === 'object'
                ? response.data
                : null;
            if (!payload || !payload.games || typeof payload.games !== 'object') {
                failed();
                return;
            }
            if (payload.speaking_hidden_notice && typeof payload.speaking_hidden_notice === 'object') {
                ctx.speakingHiddenNotice = normalizeSpeakingNotice(payload.speaking_hidden_notice);
            }

            populate(payload.games);
        }).fail(failed);
    }

    function speakingState(ctx) {
        return (ctx && ctx.speaking && typeof ctx.speaking === 'object') ? ctx.speaking : null;
    }

    function clearSpeakingTimeout(state, key) {
        if (!state || !key || !state[key]) {
            return;
        }
        root.clearTimeout(state[key]);
        state[key] = 0;
    }

    function clearSpeakingInterval(state, key) {
        if (!state || !key || !state[key]) {
            return;
        }
        root.clearInterval(state[key]);
        state[key] = 0;
    }

    function scheduleSpeakingAttemptUrlRevoke(state, url) {
        if (!state || !url || !root.URL || typeof root.URL.revokeObjectURL !== 'function') {
            return;
        }

        root.setTimeout(function () {
            if (state.attemptAudioUrl === url) {
                return;
            }
            try {
                root.URL.revokeObjectURL(url);
            } catch (_) { /* no-op */ }
        }, 800);
    }

    function getActiveSpeakingMeterBars(ctx) {
        const run = ctx && ctx.run;
        if (isSpeakingStackRun(ctx, run)) {
            return ctx && ctx.$speakingStackMeterBars ? ctx.$speakingStackMeterBars : $();
        }
        return ctx && ctx.$speakingMeterBars ? ctx.$speakingMeterBars : $();
    }

    function setSpeakingStatus(ctx, text, options) {
        const run = ctx && ctx.run;
        const opts = (options && typeof options === 'object') ? options : {};
        if (isSpeakingStackRun(ctx, run)) {
            if (ctx && ctx.$speakingStackStatus && ctx.$speakingStackStatus.length) {
                const visualState = opts.state || 'idle';
                if (ctx.$speakingStackRecorder.length) {
                    const label = String(text || '');
                    ctx.$speakingStackRecorder.attr('data-speaking-stack-recorder-state', visualState);
                    if (ctx.$speakingStackStatus.text() !== label) {
                        ctx.$speakingStackStatus.text(label);
                    }
                    const message = visualState === 'error' ? label : '';
                    ctx.$speakingStackRecorderMessage.text(message).prop('hidden', !message);
                    ctx.$speakingStackHeardRow.prop('hidden', !!message || !ctx.$speakingStackHeard.text());
                } else if (visualState === 'listening') {
                    ctx.$speakingStackStatus
                        .attr('data-speaking-stack-status-kind', 'record')
                        .attr('aria-label', String(text || ''))
                        .html(getSpeakingStackListeningStatusMarkup(text));
                } else {
                    ctx.$speakingStackStatus
                        .attr('data-speaking-stack-status-kind', 'text')
                        .removeAttr('aria-label')
                        .text(String(text || ''));
                }
            }
            return;
        }
        if (ctx && ctx.$speakingStatus && ctx.$speakingStatus.length) {
            const label = String(text || '');
            if (ctx.$speakingStatus.text() !== label) {
                ctx.$speakingStatus.text(label);
            }
            const message = opts.state === 'error' ? label : '';
            ctx.$speakingRecorderMessage.text(message).prop('hidden', !message);
        }
    }

    function setSpeakingStackProgress(ctx, text) {
        if (!ctx || !ctx.$speakingStackProgress || !ctx.$speakingStackProgress.length) {
            return;
        }
        ctx.$speakingStackProgress.text(String(text || ''));
    }

    function usesIpaComparison(ctx, result) {
        return result?.comparison_mode === 'recording_ipa'
            || (result?.target_field || ctx.run?.targetField) === 'recording_ipa';
    }

    function getSpeakingDisplayTranscript(ctx, result, transcript) {
        // Speech providers can send a separate orthographic display alongside their raw IPA.
        if (typeof result?.display_transcript_text === 'string') {
            return root.LLZazaki?.display(result.display_transcript_text) ?? result.display_transcript_text;
        }
        const text = String(transcript || '');
        if (usesIpaComparison(ctx, result)) return ctx.allowIpa ? text : '';
        return root.LLZazaki?.display(text) ?? text;
    }

    function setSpeakingStackHeard(ctx, text, comparisons = []) {
        if (!ctx || !ctx.$speakingStackHeard || !ctx.$speakingStackHeard.length) {
            return;
        }

        const heardText = String(text || '').trim();
        const corrections = heardText ? comparisons : [];
        ctx.$speakingStackCorrection.prop('hidden', corrections.length === 0);
        ctx.$speakingStackCorrectSpelling.html(corrections.map(function ({ heard, target }) {
            return '<bdi>' + buildSpeakingDiffMarkup(target, heard, 'target') + '</bdi>';
        }).join(' · '));
        if (ctx.$speakingStackHeardRow && ctx.$speakingStackHeardRow.length) {
            ctx.$speakingStackHeardRow.prop('hidden', heardText === '');
        }
        if (!heardText) {
            ctx.$speakingStackHeard.empty();
            return;
        }

        const comparison = corrections.length === 1 && corrections[0].heard === heardText ? corrections[0] : null;
        ctx.$speakingStackHeard.html(comparison
            ? buildSpeakingDiffMarkup(heardText, comparison.target, 'heard')
            : escapeHtml(heardText));
    }

    function normalizeSpeakingStackSpelling(spelling) {
        return spelling.normalize('NFC').toLowerCase().replace(/[‘’ʼ]/gu, "'").replace(/\s+/gu, '');
    }

    function getSpeakingStackCandidateMap(run) {
        return new Map(getVisibleSpeakingStackCards(run).map(function (card) {
            return [toInt(card.word.id), card];
        }));
    }

    function countSpeakingStackRights(result) {
        const replies = Array.isArray(result?.matches) ? result.matches : [result];
        return new Set(replies.filter(reply => reply?.matched && reply.bucket === 'right').map(reply => reply.word_id)).size;
    }

    function isCurrentSpeakingStackWindow(ctx, run, windowCapture) {
        return ctx.run === run && !run.ended && !run.paused && !ctx.pageHidden
            && root.document?.visibilityState !== 'hidden'
            && !run.blastTargeting && !run.blastPlayback && !ctx.feedbackPlaying
            && speakingState(ctx)?.windowCapture === windowCapture && !windowCapture.finishing;
    }

    async function previewSpeakingStackWindow(ctx, run, windowCapture, transcript, timing) {
        if (!isCurrentSpeakingStackWindow(ctx, run, windowCapture)) return;
        const result = await scoreSpeakingStackTranscript(ctx, run, transcript, getSpeakingStackCandidateMap(run));
        if (!isCurrentSpeakingStackWindow(ctx, run, windowCapture)) return;
        const rights = countSpeakingStackRights(result);
        const reviewCount = Array.isArray(result?.matches) ? result.matches.length : 1;
        if (!rights || rights !== reviewCount) {
            windowCapture.latest = null;
            return;
        }
        const candidate = { result, transcript, rights, capturedAt: timing?.capturedAt };
        windowCapture.latest = candidate;
        if (rights > (windowCapture.best?.rights || 0)) {
            windowCapture.best = candidate;
        }
        tryFinishSpeakingStackWindowCapture(ctx, run, windowCapture, currentTimestamp());
    }

    function tryFinishSpeakingStackWindowCapture(ctx, run, windowCapture, now) {
        const state = speakingState(ctx);
        const latest = windowCapture.latest;
        // Leave room for natural gaps between words before committing an early match.
        if (!isCurrentSpeakingStackWindow(ctx, run, windowCapture) || !state.silenceStartedAt
            || now - state.silenceStartedAt < SPEAKING_STACK_ROLLING_PAUSE_MS || !latest?.rights
            || !(latest.capturedAt >= state.silenceStartedAt)) return false;
        finishSpeakingStackWindowCapture(ctx, run, windowCapture, latest);
        return true;
    }

    function finishSpeakingStackWindowCapture(ctx, run, windowCapture, accepted) {
        const state = speakingState(ctx);
        if (!isCurrentSpeakingStackWindow(ctx, run, windowCapture)) return;
        windowCapture.finishing = true;
        windowCapture.accepted = accepted;
        clearSpeakingTimeout(state, 'maxStopTimer');
        stopSpeakingMeterMonitoring(ctx);
        if (accepted) windowCapture.capture.stop();
        processSpeakingStackAttempt(ctx, null, windowCapture);
    }

    function fallbackSpeakingStackWindowCapture(ctx, run, windowCapture) {
        if (!isCurrentSpeakingStackWindow(ctx, run, windowCapture)) return;
        run.rollingCaptureUnavailable = true;
        cancelSpeakingCapture(ctx);
        queueSpeakingStackCaptureRestart(ctx, 0);
    }

    function resetSpeakingMeter(ctx) {
        const bars = getActiveSpeakingMeterBars(ctx);
        if (!bars.length) {
            return;
        }
        bars.each(function (index, element) {
            $(element).css('--ll-speaking-meter-level', '0.08');
        });
    }

    function updateSpeakingMeter(ctx, level) {
        const bars = getActiveSpeakingMeterBars(ctx);
        if (!bars.length) {
            return;
        }

        const normalized = clamp(Number(level) || 0, 0, 1);
        const activeBars = Math.max(1, Math.round(normalized * bars.length));
        bars.each(function (index, element) {
            const isActive = index < activeBars;
            const baseLevel = isActive
                ? clamp(0.28 + (normalized * 0.9) - (index * 0.025), 0.2, 1)
                : 0.08;
            $(element).css('--ll-speaking-meter-level', String(baseLevel));
        });
    }

    function setSpeakingRecordButton(ctx, label, disabled, state) {
        if (!ctx || !ctx.$speakingRecord || !ctx.$speakingRecord.length) {
            return;
        }
        const text = String(label || gameText(ctx, 'gamesSpeakingStartButton'));
        const visualState = String(state || '').trim() || (!!disabled ? 'processing' : 'idle');
        ctx.$speakingRecord
            .prop('disabled', !!disabled)
            .attr('aria-label', text)
            .attr('title', text)
            .attr('data-speaking-state', visualState);
    }

    function showSpeakingResult(ctx, isVisible) {
        if (!ctx || !ctx.$speakingResult || !ctx.$speakingResult.length) {
            return;
        }
        ctx.$speakingResult.prop('hidden', !isVisible);
        if (ctx.$speakingActions && ctx.$speakingActions.length) {
            ctx.$speakingActions.prop('hidden', !!isVisible);
        }
    }

    function setSpeakingReferenceAudioSource(ctx, audioUrl) {
        if (!ctx || !ctx.speakingCorrectAudio) {
            return;
        }
        const source = String(audioUrl || '').trim();
        try {
            ctx.speakingCorrectAudio.pause();
            ctx.speakingCorrectAudio.currentTime = 0;
            if (source) {
                ctx.speakingCorrectAudio.src = source;
            } else {
                ctx.speakingCorrectAudio.removeAttribute('src');
            }
        } catch (_) { /* no-op */ }
    }

    function clearSpeakingAttemptAudioSource(ctx) {
        const state = speakingState(ctx);
        const previousAttemptUrl = state && state.attemptAudioUrl ? String(state.attemptAudioUrl) : '';
        if (!ctx || !ctx.speakingAttemptAudio) {
            if (state) {
                state.attemptAudioUrl = '';
                scheduleSpeakingAttemptUrlRevoke(state, previousAttemptUrl);
            }
            return;
        }
        try {
            ctx.speakingAttemptAudio.pause();
            ctx.speakingAttemptAudio.currentTime = 0;
            ctx.speakingAttemptAudio.removeAttribute('src');
            if (typeof ctx.speakingAttemptAudio.load === 'function') {
                ctx.speakingAttemptAudio.load();
            }
        } catch (_) { /* no-op */ }
        if (state) {
            state.attemptAudioUrl = '';
            scheduleSpeakingAttemptUrlRevoke(state, previousAttemptUrl);
        }
        if (ctx.$speakingPlayAttempt && ctx.$speakingPlayAttempt.length) {
            ctx.$speakingPlayAttempt.prop('hidden', true);
            updateAudioButtonUi(ctx.$speakingPlayAttempt, false);
        }
    }

    function setSpeakingAttemptAudioSource(ctx, blob) {
        clearSpeakingAttemptAudioSource(ctx);
        const state = speakingState(ctx);
        if (!ctx || !ctx.speakingAttemptAudio || !state || !blob || !root.URL || typeof root.URL.createObjectURL !== 'function') {
            return '';
        }

        try {
            state.attemptAudioUrl = root.URL.createObjectURL(blob);
            ctx.speakingAttemptAudio.src = state.attemptAudioUrl;
            if (ctx.$speakingPlayAttempt && ctx.$speakingPlayAttempt.length) {
                ctx.$speakingPlayAttempt.prop('hidden', false);
            }
            return state.attemptAudioUrl;
        } catch (_) {
            state.attemptAudioUrl = '';
            return '';
        }
    }

    function resetSpeakingResultUi(ctx) {
        showSpeakingResult(ctx, false);
        if (ctx && ctx.$speakingPromptCard && ctx.$speakingPromptCard.length) {
            ctx.$speakingPromptCard.removeAttr('data-speaking-result').removeClass('has-image has-text');
        }
        if (ctx && ctx.$speakingBucket && ctx.$speakingBucket.length) {
            ctx.$speakingBucket.text('');
        }
        if (ctx && ctx.$speakingScore && ctx.$speakingScore.length) {
            ctx.$speakingScore.text('');
        }
        if (ctx && ctx.$speakingBar && ctx.$speakingBar.length) {
            ctx.$speakingBar.css('width', '0%').removeClass('is-right is-wrong');
        }
        if (ctx && ctx.$speakingTranscript && ctx.$speakingTranscript.length) {
            ctx.$speakingTranscript.text('');
        }
        if (ctx && ctx.$speakingTargetRow && ctx.$speakingTargetRow.length) {
            ctx.$speakingTargetRow.prop('hidden', true);
        }
        if (ctx && ctx.$speakingTarget && ctx.$speakingTarget.length) {
            ctx.$speakingTarget.text('');
        }
        if (ctx && ctx.$speakingPlayCorrect && ctx.$speakingPlayCorrect.length) {
            ctx.$speakingPlayCorrect.prop('hidden', true);
            updateAudioButtonUi(ctx.$speakingPlayCorrect, false);
        }
        if (ctx && ctx.$speakingPlayAttempt && ctx.$speakingPlayAttempt.length) {
            ctx.$speakingPlayAttempt.prop('hidden', true);
            updateAudioButtonUi(ctx.$speakingPlayAttempt, false);
        }
        setSpeakingReferenceAudioSource(ctx, '');
        clearSpeakingAttemptAudioSource(ctx);
    }

    function getSpeakingPromptText(word) {
        const source = (word && typeof word === 'object') ? word : {};
        if (String(source.image || '').trim() === '') {
            const translation = String(source.translation || '').trim();
            if (translation) {
                return translation;
            }
        }
        const prompt = String(source.speaking_prompt_text || source.translation || source.prompt_label || source.label || source.title || '').trim();
        return gameWordText(word, prompt);
    }

    function setSpeakingStackProgressFromRun(ctx, run) {
        if (!run) {
            setSpeakingStackProgress(ctx, '');
            return;
        }

        setSpeakingStackProgress(ctx, formatMessage(
            gameText(ctx, 'gamesSpeakingStackProgress'),
            [getSpeakingStackRemainingCount(run)]
        ));
    }

    function setSpeakingRoundProgress(ctx, run) {
        const total = run.words.length;
        ctx.$speakingRound
            .prop('max', Math.max(1, total))
            .prop('value', Math.min(run.promptsResolved, total))
            .attr('aria-valuetext', formatMessage(gameText(ctx, 'gamesSpeakingRound'), [
                Math.min(run.promptsResolved + 1, total), total
            ]));
    }

    function renderSpeakingPrompt(ctx, prompt, onReady) {
        const run = ctx.run;
        const word = prompt.target;
        const resource = getImageResource(ctx, word);
        const $frame = ctx.$speakingImageWrap;
        const $card = ctx.$speakingPromptCard;
        const isCurrent = () => ctx.run === run && run.prompt === prompt && !run.ended;
        $card.removeClass('is-entering');

        const reveal = function (hasImage) {
            if (!isCurrent()) {
                return;
            }
            $frame.removeClass('is-loading').removeAttr('aria-busy').prop('hidden', !hasImage);
            const promptText = getSpeakingPromptText(hasImage ? word : {...word, image: ''});
            if (hasImage) {
                // Reveal the loaded element so even an uncached image needs only one request.
                const $image = $(resource.image).addClass('ll-wordset-speaking-stage__image')
                    .attr({'data-ll-wordset-speaking-image': '', alt: promptText}).prop('hidden', false);
                if (ctx.$speakingImage.get(0) !== resource.image) {
                    ctx.$speakingImage.replaceWith($image);
                    ctx.$speakingImage = $image;
                }
            }
            ctx.$speakingTextWrap.prop('hidden', hasImage);
            ctx.$speakingText.text(hasImage ? '' : promptText);
            $card.toggleClass('has-image', hasImage).toggleClass('has-text', !hasImage);
            root.requestAnimationFrame(function () {
                if (isCurrent()) $card.addClass('is-entering');
            });
            setSpeakingReferenceAudioSource(ctx, String(word.speaking_best_correct_audio_url || ''));
            onReady(hasImage);
        };

        if (resource?.status === 'loading') {
            ctx.$speakingImage.prop('hidden', true);
            ctx.$speakingTextWrap.prop('hidden', true);
            $frame.prop('hidden', false).addClass('is-loading').attr('aria-busy', 'true');
            $card.addClass('has-image').removeClass('has-text');
            resource.promise.then(reveal);
        } else {
            reveal(resource?.status === 'loaded');
        }
    }

    function stopSpeakingMeterMonitoring(ctx) {
        const state = speakingState(ctx);
        if (!state) {
            return;
        }
        clearSpeakingInterval(state, 'meterTimer');
        if (state.micSource && typeof state.micSource.disconnect === 'function') {
            try {
                state.micSource.disconnect();
            } catch (_) { /* no-op */ }
        }
        state.micSource = null;
        state.analyser = null;
    }

    function resumeSpeakingAudioContext(context) {
        try {
            if (context && (context.state === 'suspended' || context.state === 'interrupted')) {
                context.resume().catch(function () {});
            }
        } catch (_) { /* no-op */ }
    }

    function createSpeakingAudioContext() {
        try {
            const context = new (root.AudioContext || root.webkitAudioContext)();
            resumeSpeakingAudioContext(context);
            return context;
        } catch (_) {
            return null;
        }
    }

    function closeSpeakingAudioContext(context) {
        try {
            if (context && context.state !== 'closed') {
                context.close().catch(function () {});
            }
        } catch (_) { /* no-op */ }
    }

    function stopSpeakingStream(stream) {
        try {
            stream.getTracks().forEach(function (track) {
                if (track && typeof track.stop === 'function') {
                    track.stop();
                }
            });
        } catch (_) { /* no-op */ }
    }

    function clearSpeakingAutoStart(ctx) {
        clearSpeakingTimeout(speakingState(ctx), 'autoStartTimer');
    }

    function cancelSpeakingCapture(ctx) {
        const state = speakingState(ctx);
        if (!state) {
            return;
        }
        state.captureGeneration += 1;
        (state.transportRequests || []).slice().forEach(function (request) {
            request.abort();
        });
        clearSpeakingAutoStart(ctx);
        clearSpeakingTimeout(state, 'restartTimer');
        clearSpeakingTimeout(state, 'maxStopTimer');
        stopSpeakingMeterMonitoring(ctx);
        const recorder = state.mediaRecorder;
        state.mediaRecorder = null;
        state.windowCapture?.capture.stop();
        state.windowCapture = null;
        state.captureRequest = null;
        if (recorder && recorder.state !== 'inactive') {
            try {
                recorder.stop();
            } catch (_) { /* no-op */ }
        }
        state.audioChunks = [];
        state.practiceAttempt = null;
        state.transcribing = false;
        state.speechDetected = false;
        state.speechStartedAt = 0;
        state.captureStartedAt = null;
        state.stackQuickResponse = null;
        state.silenceStartedAt = 0;
        resetSpeakingMeter(ctx);
    }

    function teardownSpeaking(ctx) {
        const state = speakingState(ctx);
        if (!state) {
            return;
        }
        cancelSpeakingCapture(ctx);
        clearSpeakingAttemptAudioSource(ctx);
        if (state.mediaStream) {
            stopSpeakingStream(state.mediaStream);
            state.mediaStream = null;
        }
        closeSpeakingAudioContext(state.audioContext);
        state.audioContext = null;
        setSpeakingStackHeard(ctx, '');
    }

    function ensureSpeakingSupported() {
        return !!(
            root.navigator
            && root.navigator.mediaDevices
            && typeof root.navigator.mediaDevices.getUserMedia === 'function'
            && typeof root.MediaRecorder === 'function'
        );
    }

    function ensureSpeakingStream(ctx) {
        const state = speakingState(ctx);
        if (!state) {
            return Promise.reject(new Error('missing_state'));
        }
        if (state.mediaStream && state.mediaStream.active !== false) {
            return Promise.resolve(state.mediaStream);
        }
        const devices = root.navigator.mediaDevices;
        const config = getGameConfig(ctx, ctx.run);
        if (!isSpeakingStackRun(ctx, ctx.run) || !config?.closeMic) {
            return devices.getUserMedia({ audio: true });
        }
        const audio = {
            echoCancellation: { ideal: true },
            noiseSuppression: { ideal: true },
            autoGainControl: { ideal: false }
        };
        if (devices.getSupportedConstraints?.().voiceIsolation === true) {
            audio.voiceIsolation = { ideal: true };
        }
        return devices.getUserMedia({ audio });
    }

    function chooseRecordingMimeType() {
        if (!root.MediaRecorder || typeof root.MediaRecorder.isTypeSupported !== 'function') {
            return '';
        }
        const preferred = [
            'audio/webm;codecs=opus',
            'audio/webm',
            'audio/mp4',
            'audio/ogg;codecs=opus'
        ];
        for (let index = 0; index < preferred.length; index += 1) {
            if (root.MediaRecorder.isTypeSupported(preferred[index])) {
                return preferred[index];
            }
        }
        return '';
    }

    function finishSpeakingCapture(ctx, run, recorder, error) {
        const state = speakingState(ctx);
        if (!state || state.mediaRecorder !== recorder || ctx.run !== run || run.ended || run.paused) {
            return;
        }
        state.mediaRecorder = null;
        clearSpeakingTimeout(state, 'maxStopTimer');
        clearSpeakingAutoStart(ctx);
        stopSpeakingMeterMonitoring(ctx);

        const blob = !error && state.audioChunks.length
            ? new Blob(state.audioChunks, { type: recorder.mimeType || 'audio/webm' })
            : null;
        state.audioChunks = [];
        if (blob && blob.size) {
            processSpeakingAttempt(ctx, blob);
            return;
        }

        if (recorder.state !== 'inactive') {
            try {
                recorder.stop();
            } catch (_) { /* no-op */ }
        }
        if (isSpeakingStackRun(ctx, run)) {
            if (!error && run.visibleTargetSince !== null && !ctx.feedbackPlaying) {
                updateSpeakingStackPace(ctx, run, false);
            }
            setSpeakingStatus(ctx, String(gameText(ctx, error ? 'gamesSpeakingStackMicError' : 'gamesSpeakingStackTooQuiet')),
                { state: error ? 'error' : 'idle' });
            queueSpeakingStackCaptureRestart(ctx, getSpeakingStackFeedbackHoldMs(ctx));
            return;
        }
        resetSpeakingMeter(ctx);
        setSpeakingStatus(ctx, String(gameText(ctx, error ? 'gamesSpeakingMicError' : 'gamesSpeakingTooQuiet')), { state: 'error' });
        setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingRetry')), false, 'retry');
    }

    function stopSpeakingCapture(ctx, run, recorder) {
        const state = speakingState(ctx);
        if (!state || state.mediaRecorder !== recorder) {
            return;
        }
        stopSpeakingMeterMonitoring(ctx);
        clearSpeakingTimeout(state, 'maxStopTimer');
        if (recorder.state !== 'inactive') {
            try {
                recorder.stop();
            } catch (error) {
                finishSpeakingCapture(ctx, run, recorder, error);
                return;
            }
        }
        if (state.mediaRecorder === recorder) {
            state.maxStopTimer = root.setTimeout(function () {
                finishSpeakingCapture(ctx, run, recorder, true);
            }, 1000);
        }
    }

    function startSpeakingMeterMonitoring(ctx) {
        const state = speakingState(ctx);
        if (!state || !state.mediaStream) {
            return;
        }

        stopSpeakingMeterMonitoring(ctx);
        try {
            state.audioContext = state.audioContext || createSpeakingAudioContext();
            resumeSpeakingAudioContext(state.audioContext);
            state.analyser = state.audioContext.createAnalyser();
            state.analyser.fftSize = 2048;
            state.micSource = state.audioContext.createMediaStreamSource(state.mediaStream);
            state.micSource.connect(state.analyser);
        } catch (_) {
            state.analyser = null;
            state.micSource = null;
            if (state.windowCapture) {
                fallbackSpeakingStackWindowCapture(ctx, ctx.run, state.windowCapture);
            }
            return;
        }

        const run = ctx.run;
        const gameConfig = getGameConfig(ctx, run) || {};
        if (isSpeakingStackRun(ctx, run)) {
            setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackListening')), { state: 'listening' });
        }
        const dataArray = new Uint8Array(state.analyser.fftSize);
        state.meterTimer = root.setInterval(function () {
            if (!ctx.run || ctx.run !== run || !state.analyser) {
                stopSpeakingMeterMonitoring(ctx);
                return;
            }

            state.analyser.getByteTimeDomainData(dataArray);
            let sumSquares = 0;
            for (let index = 0; index < dataArray.length; index += 1) {
                const normalized = (dataArray[index] - 128) / 128;
                sumSquares += normalized * normalized;
            }
            const rms = Math.sqrt(sumSquares / dataArray.length);
            const now = currentTimestamp();
            updateSpeakingMeter(ctx, rms * 12);

            if (!state.speechDetected && rms >= Number(gameConfig.speechStartThreshold || 0.06)) {
                state.speechDetected = true;
                state.speechStartedAt = now;
                state.silenceStartedAt = 0;
                if (state.windowCapture) {
                    const windowCapture = state.windowCapture;
                    windowCapture.capture.markSpeech();
                    state.maxStopTimer = root.setTimeout(function () {
                        finishSpeakingStackWindowCapture(ctx, run, windowCapture);
                    }, Math.max(1500, toInt(gameConfig.maxRecordingMs) || 6000));
                }
                if (isSpeakingStackRun(ctx, run)) {
                    run.lastSpeechAt = now;
                    if (state.captureStartedAt !== null && run.visibleTargetSince !== null && !ctx.feedbackPlaying) {
                        // Time the learner from the later of microphone and visible prompt readiness.
                        const readyAt = Math.max(state.captureStartedAt, run.visibleTargetSince);
                        state.stackQuickResponse = now - readyAt <= SPEAKING_STACK_QUICK_RESPONSE_MS;
                    }
                }
            } else if (state.speechDetected) {
                if (rms >= Number(gameConfig.silenceThreshold || 0.034)) {
                    state.silenceStartedAt = 0;
                    state.windowCapture?.capture.markSpeech();
                    if (isSpeakingStackRun(ctx, run)) {
                        run.lastSpeechAt = now;
                    }
                } else if (!state.silenceStartedAt) {
                    state.silenceStartedAt = now;
                } else if (state.windowCapture && tryFinishSpeakingStackWindowCapture(ctx, run, state.windowCapture, now)) {
                    return;
                } else if (
                    (now - state.silenceStartedAt) >= Math.max(400, toInt(gameConfig.silenceWindowMs) || 1050)
                    && (now - state.speechStartedAt) >= Math.max(100, toInt(gameConfig.minSpeechMs) || 160)
                ) {
                    if (state.mediaRecorder) {
                        stopSpeakingCapture(ctx, run, state.mediaRecorder);
                    } else if (state.windowCapture) {
                        finishSpeakingStackWindowCapture(ctx, run, state.windowCapture);
                    }
                }
            }
        }, 70);
    }

    function startSpeakingCapture(ctx) {
        const run = ctx.run;
        const state = speakingState(ctx);
        if (!run || !state) {
            return Promise.reject(new Error('missing_state'));
        }
        const stack = isSpeakingStackRun(ctx, run);
        const bridge = stack && !run.rollingCaptureUnavailable ? getSpeakingAttemptBridge(ctx, run) : null;
        const rolling = typeof bridge?.startSpeakingWindowCapture === 'function';
        if (run.blastTargeting || run.blastPlayback || (stack && (ctx.feedbackPlaying || canAutoBlastSpeakingStack(run)))
            || (rolling && (ctx.pageHidden || root.document?.visibilityState === 'hidden'))) {
            return Promise.resolve();
        }
        if (!ensureSpeakingSupported()) {
            return Promise.reject(new Error(String(gameText(ctx, 'gamesSpeakingNotSupported'))));
        }
        if ((state.mediaRecorder && state.mediaRecorder.state !== 'inactive') || state.windowCapture || state.transcribing) {
            return Promise.resolve();
        }
        if (state.captureRequest) {
            return state.captureRequest;
        }

        if (isSpeakingPracticeRun(ctx, run)) {
            clearSpeakingAutoStart(ctx);
            clearSpeakingAttemptAudioSource(ctx);
            state.practiceAttempt = null;
            const listening = String(gameText(ctx, 'gamesSpeakingListening'));
            setSpeakingStatus(ctx, listening);
            setSpeakingRecordButton(ctx, listening, true, 'listening');
        }

        const stillStarting = () => state.captureRequest === captureRequest && ctx.run === run && !run.ended && !run.paused;
        const captureRequest = ensureSpeakingStream(ctx).then(async function (stream) {
            if (state.captureRequest !== captureRequest || ctx.run !== run || run.ended || run.paused) {
                if (state.mediaStream !== stream) {
                    stopSpeakingStream(stream);
                }
                return;
            }
            state.mediaStream = stream;
            state.audioChunks = [];
            state.speechDetected = false;
            state.speechStartedAt = 0;
            state.stackQuickResponse = null;
            state.silenceStartedAt = 0;

            if (rolling) {
                const windowCapture = { capture: null, best: null, latest: null, finishing: false };
                state.audioContext ||= createSpeakingAudioContext();
                let capture;
                try {
                    capture = await bridge.startSpeakingWindowCapture(stream, state.audioContext, {
                        onTranscript: (text, timing) => previewSpeakingStackWindow(ctx, run, windowCapture, text, timing),
                        onError: () => fallbackSpeakingStackWindowCapture(ctx, run, windowCapture)
                    });
                } catch (_) { /* Continue with the normal recorder. */ }
                if (!stillStarting()) {
                    capture?.stop();
                    return;
                }
                if (capture) {
                    windowCapture.capture = capture;
                    state.windowCapture = windowCapture;
                    state.captureStartedAt = currentTimestamp();
                    startSpeakingMeterMonitoring(ctx);
                    return;
                }
                run.rollingCaptureUnavailable = true;
            }

            const mimeType = chooseRecordingMimeType();
            const recorder = mimeType
                ? new root.MediaRecorder(stream, { mimeType: mimeType })
                : new root.MediaRecorder(stream);
            recorder.addEventListener('dataavailable', function (event) {
                if (state.mediaRecorder === recorder && event && event.data && event.data.size > 0) {
                    state.audioChunks.push(event.data);
                }
            });
            recorder.addEventListener('stop', function () {
                finishSpeakingCapture(ctx, run, recorder);
            }, { once: true });
            recorder.addEventListener('error', function (event) {
                finishSpeakingCapture(ctx, run, recorder, event);
            }, { once: true });
            state.mediaRecorder = recorder;
            recorder.start();
            if (state.mediaRecorder !== recorder) {
                return;
            }
            state.captureStartedAt = currentTimestamp();
            startSpeakingMeterMonitoring(ctx);
            clearSpeakingTimeout(state, 'maxStopTimer');
            state.maxStopTimer = root.setTimeout(function () {
                stopSpeakingCapture(ctx, run, recorder);
            }, Math.max(1500, toInt((getGameConfig(ctx, run) || {}).maxRecordingMs) || 8000));
        }).catch(function (error) {
            if (state.captureRequest === captureRequest && ctx.run === run && !run.ended && !run.paused) {
                throw error;
            }
        }).finally(function () {
            if (state.captureRequest === captureRequest) {
                state.captureRequest = null;
            }
        });
        state.captureRequest = captureRequest;
        return captureRequest;
    }

    function buildFetchJsonError(message, response, payload) {
        const error = new Error(String(message || 'request_failed'));
        error.llToolsRequestFailed = true;
        error.llToolsStatus = response && typeof response.status !== 'undefined' ? response.status : 0;
        error.llToolsPayload = payload || null;
        return error;
    }

    function isCurrentSpeakingAttempt(ctx, run, generation) {
        const state = speakingState(ctx);
        return !!(state && run && ctx.run === run && !run.ended && !run.paused && state.captureGeneration === generation);
    }

    function runSpeakingRequest(ctx, run, work, maxTimeoutMs = 120000) {
        const state = speakingState(ctx);
        const generation = state && state.captureGeneration;
        const controller = typeof root.AbortController === 'function' ? new root.AbortController() : null;
        const timeoutMs = Math.min(maxTimeoutMs, clampRequestTimeoutMs(ctx.speakingRequestTimeoutMs, 120000));
        const owner = { abort: null };
        if (state) {
            if (!Array.isArray(state.transportRequests)) state.transportRequests = [];
            state.transportRequests.push(owner);
        }
        return new Promise(function (resolve, reject) {
            let settled = false;
            let timeoutId = 0;
            const finish = function (error, payload) {
                if (settled) return;
                settled = true;
                root.clearTimeout(timeoutId);
                if (state && Array.isArray(state.transportRequests)) {
                    const index = state.transportRequests.indexOf(owner);
                    if (index !== -1) state.transportRequests.splice(index, 1);
                }
                if (error) reject(error);
                else resolve(payload);
            };
            owner.abort = function () {
                if (settled) return;
                const error = buildFetchJsonError('request_cancelled', null, null);
                error.llToolsRequestCancelled = true;
                finish(error);
                if (controller) controller.abort();
            };
            timeoutId = root.setTimeout(function () {
                // Bound body reads and native promises even if they ignore abort.
                finish(buildFetchJsonError('request_timeout', null, null));
                if (controller) controller.abort();
            }, timeoutMs);
            const isPending = function () {
                return !settled && isCurrentSpeakingAttempt(ctx, run, generation);
            };
            Promise.resolve().then(function () {
                if (!isPending()) { owner.abort(); return; }
                return work(controller ? controller.signal : undefined, isPending);
            }).then(function (result) {
                if (!isPending()) { owner.abort(); return; }
                finish(null, result);
            }).catch(function (error) {
                if (!isPending()) { owner.abort(); return; }
                finish(error && error.llToolsRequestFailed ? error : buildFetchJsonError(error && error.message || 'request_failed', null, null));
            });
        });
    }

    function fetchJsonForm(ctx, run, url, formData, options) {
        return runSpeakingRequest(ctx, run, function (signal, isPending) {
            const requestOptions = $.extend({
                method: 'POST', body: formData, credentials: 'same-origin'
            }, (options && typeof options === 'object') ? options : {});
            if (signal) requestOptions.signal = signal;
            return root.fetch(url, requestOptions).then(function (response) {
                if (!isPending()) return;
                return response.json().catch(function () { return {}; }).then(function (payload) {
                    if (!response.ok) {
                        throw buildFetchJsonError(
                            payload && payload.data && payload.data.message
                                || payload && payload.message || response.statusText || 'request_failed',
                            response, payload
                        );
                    }
                    return payload;
                });
            });
        });
    }

    function extractTranscriptFromLocalPayload(payload) {
        const source = (payload && typeof payload === 'object' && payload.data && typeof payload.data === 'object')
            ? payload.data
            : payload;
        const keys = ['predicted_ipa', 'ipa', 'transcript', 'text'];
        for (let index = 0; index < keys.length; index += 1) {
            const value = String(source && source[keys[index]] || '').trim();
            if (value) {
                return value;
            }
        }
        return '';
    }

    function isAudioMatcherProvider(provider) {
        return String(provider || '') === 'audio_matcher';
    }

    function speakingScoreBucket(score, provider) {
        const normalized = clamp(Number(score) || 0, 0, 100);
        const isMatcher = isAudioMatcherProvider(provider);
        const rightThreshold = isMatcher ? 78 : 90;
        const closeThreshold = isMatcher ? 52 : 65;
        if (normalized >= rightThreshold) {
            return 'right';
        }
        if (normalized >= closeThreshold) {
            return 'close';
        }
        return 'wrong';
    }

    function getSpeakingMatcherState(ctx) {
        const state = speakingState(ctx);
        if (!state) {
            return null;
        }
        if (!state.matcher || typeof state.matcher !== 'object') {
            state.matcher = {
                audioContext: null,
                referenceFeatureCache: {},
                referenceFeaturePromises: {}
            };
        }
        return state.matcher;
    }

    function getSpeakingMatcherAudioContext(ctx) {
        const matcher = getSpeakingMatcherState(ctx);
        if (!matcher) {
            return null;
        }

        if (!matcher.audioContext) {
            const AudioContextCtor = root.AudioContext || root.webkitAudioContext;
            if (!AudioContextCtor) {
                return null;
            }
            matcher.audioContext = new AudioContextCtor();
        }

        if (matcher.audioContext && matcher.audioContext.state === 'suspended') {
            matcher.audioContext.resume().catch(function () {});
        }

        return matcher.audioContext;
    }

    function decodeAudioArrayBuffer(ctx, arrayBuffer) {
        const audioContext = getSpeakingMatcherAudioContext(ctx);
        if (!audioContext) {
            return Promise.reject(new Error('audio_context_unavailable'));
        }
        const bufferCopy = arrayBuffer.slice(0);

        try {
            const decoded = audioContext.decodeAudioData(bufferCopy);
            if (decoded && typeof decoded.then === 'function') {
                return decoded;
            }
        } catch (_) {
            // Fall through to callback style.
        }

        return new Promise(function (resolve, reject) {
            try {
                audioContext.decodeAudioData(
                    bufferCopy,
                    function (result) {
                        resolve(result);
                    },
                    function (error) {
                        reject(error || new Error('decode_failed'));
                    }
                );
            } catch (error) {
                reject(error);
            }
        });
    }

    function audioBufferToMonoSamples(audioBuffer) {
        if (!audioBuffer || !audioBuffer.numberOfChannels || !audioBuffer.length) {
            return new Float32Array(0);
        }

        const channels = Math.max(1, toInt(audioBuffer.numberOfChannels));
        const length = toInt(audioBuffer.length);
        if (channels === 1) {
            const source = audioBuffer.getChannelData(0);
            return source ? new Float32Array(source) : new Float32Array(0);
        }

        const mono = new Float32Array(length);
        for (let channelIndex = 0; channelIndex < channels; channelIndex += 1) {
            const channelData = audioBuffer.getChannelData(channelIndex);
            if (!channelData) {
                continue;
            }
            for (let sampleIndex = 0; sampleIndex < length; sampleIndex += 1) {
                mono[sampleIndex] += channelData[sampleIndex];
            }
        }
        for (let sampleIndex = 0; sampleIndex < length; sampleIndex += 1) {
            mono[sampleIndex] /= channels;
        }
        return mono;
    }

    function trimMatcherSilence(samples, sampleRate) {
        if (!(samples instanceof Float32Array) || samples.length <= 0) {
            return new Float32Array(0);
        }

        let peak = 0;
        for (let index = 0; index < samples.length; index += 1) {
            const value = Math.abs(samples[index]);
            if (value > peak) {
                peak = value;
            }
        }
        if (peak <= 0) {
            return new Float32Array(0);
        }

        const threshold = Math.max(0.008, peak * 0.06);
        let start = -1;
        let end = -1;
        for (let index = 0; index < samples.length; index += 1) {
            if (Math.abs(samples[index]) >= threshold) {
                start = index;
                break;
            }
        }
        for (let index = samples.length - 1; index >= 0; index -= 1) {
            if (Math.abs(samples[index]) >= threshold) {
                end = index;
                break;
            }
        }

        if (start < 0 || end < start) {
            return new Float32Array(0);
        }

        const pad = Math.max(0, Math.round(Math.max(8000, sampleRate || 0) * 0.012));
        const from = Math.max(0, start - pad);
        const to = Math.min(samples.length, end + pad + 1);

        return samples.slice(from, to);
    }

    function normalizeSamplesByPeak(samples) {
        if (!(samples instanceof Float32Array) || samples.length <= 0) {
            return new Float32Array(0);
        }

        let peak = 0;
        for (let index = 0; index < samples.length; index += 1) {
            const value = Math.abs(samples[index]);
            if (value > peak) {
                peak = value;
            }
        }
        if (peak <= 0) {
            return new Float32Array(samples.length);
        }

        const normalized = new Float32Array(samples.length);
        for (let index = 0; index < samples.length; index += 1) {
            normalized[index] = samples[index] / peak;
        }
        return normalized;
    }

    function resampleSeries(values, targetLength) {
        const target = Math.max(1, toInt(targetLength));
        const source = Array.isArray(values)
            ? values
            : (values instanceof Float32Array || values instanceof Uint8Array ? Array.from(values) : []);
        if (!source.length) {
            return new Array(target).fill(0);
        }
        if (source.length === target) {
            return source.slice();
        }
        if (source.length === 1) {
            return new Array(target).fill(Number(source[0]) || 0);
        }

        const result = new Array(target);
        const maxSourceIndex = source.length - 1;
        for (let targetIndex = 0; targetIndex < target; targetIndex += 1) {
            const position = (targetIndex / Math.max(1, target - 1)) * maxSourceIndex;
            const left = Math.floor(position);
            const right = Math.min(maxSourceIndex, left + 1);
            const ratio = position - left;
            const leftValue = Number(source[left]) || 0;
            const rightValue = Number(source[right]) || 0;
            result[targetIndex] = leftValue + ((rightValue - leftValue) * ratio);
        }
        return result;
    }

    function normalizeSeriesToUnit(values) {
        const source = Array.isArray(values) ? values : [];
        if (!source.length) {
            return [];
        }
        let min = source[0];
        let max = source[0];
        source.forEach(function (value) {
            const numeric = Number(value) || 0;
            if (numeric < min) {
                min = numeric;
            }
            if (numeric > max) {
                max = numeric;
            }
        });
        const range = max - min;
        if (range <= 1e-6) {
            return source.map(function () {
                return 0;
            });
        }
        return source.map(function (value) {
            return clamp(((Number(value) || 0) - min) / range, 0, 1);
        });
    }

    function cosineSimilarity(left, right) {
        if (!Array.isArray(left) || !Array.isArray(right) || !left.length || !right.length) {
            return 0;
        }
        const length = Math.min(left.length, right.length);
        let dot = 0;
        let leftNorm = 0;
        let rightNorm = 0;
        for (let index = 0; index < length; index += 1) {
            const a = Number(left[index]) || 0;
            const b = Number(right[index]) || 0;
            dot += a * b;
            leftNorm += a * a;
            rightNorm += b * b;
        }
        if (leftNorm <= 0 || rightNorm <= 0) {
            return 0;
        }
        return clamp(dot / (Math.sqrt(leftNorm) * Math.sqrt(rightNorm)), -1, 1);
    }

    function meanAbsoluteDifference(left, right) {
        if (!Array.isArray(left) || !Array.isArray(right) || !left.length || !right.length) {
            return 1;
        }
        const length = Math.min(left.length, right.length);
        let total = 0;
        for (let index = 0; index < length; index += 1) {
            const delta = (Number(left[index]) || 0) - (Number(right[index]) || 0);
            total += Math.abs(delta);
        }
        return total / Math.max(1, length);
    }

    function getMatcherWindow(size) {
        const key = Math.max(1, toInt(size));
        if (matcherWindowCache[key]) {
            return matcherWindowCache[key];
        }

        const windowValues = new Float32Array(key);
        for (let index = 0; index < key; index += 1) {
            windowValues[index] = 0.5 - (0.5 * Math.cos((2 * Math.PI * index) / Math.max(1, key - 1)));
        }
        matcherWindowCache[key] = windowValues;
        return windowValues;
    }

    function buildSpectralProfile(samples, sampleRate, frameSize, hopSize, bandCount) {
        if (!(samples instanceof Float32Array) || samples.length < frameSize) {
            return null;
        }

        const fftSize = Math.max(64, toInt(frameSize));
        const hop = Math.max(32, toInt(hopSize));
        const bands = Math.max(4, toInt(bandCount));
        const windowValues = getMatcherWindow(fftSize);
        const halfBins = Math.floor(fftSize / 2);
        const bandFrames = [];
        const centroidFrames = [];
        const rolloffFrames = [];

        for (let frameStart = 0; frameStart + fftSize <= samples.length; frameStart += hop) {
            const windowed = new Float32Array(fftSize);
            for (let index = 0; index < fftSize; index += 1) {
                windowed[index] = (samples[frameStart + index] || 0) * windowValues[index];
            }

            const magnitudes = new Array(halfBins).fill(0);
            let totalMagnitude = 0;
            for (let bin = 0; bin < halfBins; bin += 1) {
                let real = 0;
                let imag = 0;
                const angularStep = (2 * Math.PI * bin) / fftSize;
                for (let sampleIndex = 0; sampleIndex < fftSize; sampleIndex += 1) {
                    const phase = angularStep * sampleIndex;
                    const sample = windowed[sampleIndex] || 0;
                    real += sample * Math.cos(phase);
                    imag -= sample * Math.sin(phase);
                }
                const magnitude = Math.sqrt((real * real) + (imag * imag));
                magnitudes[bin] = magnitude;
                totalMagnitude += magnitude;
            }

            if (totalMagnitude <= 1e-6) {
                continue;
            }

            const bandEnergies = new Array(bands).fill(0);
            let centroidNumerator = 0;
            let cumulativeMagnitude = 0;
            let rolloffFrequency = 0;
            const rolloffTarget = totalMagnitude * 0.85;
            for (let bin = 0; bin < halfBins; bin += 1) {
                const magnitude = magnitudes[bin];
                const normalizedBin = bin / Math.max(1, halfBins - 1);
                const bandIndex = Math.min(
                    bands - 1,
                    Math.floor(Math.pow(normalizedBin, 0.7) * bands)
                );
                const safeBandIndex = isFinite(bandIndex) ? Math.max(0, bandIndex) : 0;
                bandEnergies[safeBandIndex] += magnitude;
                centroidNumerator += normalizedBin * magnitude;
                cumulativeMagnitude += magnitude;
                if (!rolloffFrequency && cumulativeMagnitude >= rolloffTarget) {
                    rolloffFrequency = normalizedBin;
                }
            }

            const loggedBands = bandEnergies.map(function (value) {
                return Math.log(1 + Math.max(0, value));
            });
            const bandTotal = loggedBands.reduce(function (sum, value) {
                return sum + value;
            }, 0);
            const normalizedBands = bandTotal > 0
                ? loggedBands.map(function (value) {
                    return value / bandTotal;
                })
                : loggedBands.map(function () {
                    return 0;
                });

            bandFrames.push(normalizedBands);
            centroidFrames.push(centroidNumerator / totalMagnitude);
            rolloffFrames.push(rolloffFrequency || 0);
        }

        if (!bandFrames.length) {
            return null;
        }

        const resampledFrameCount = 40;
        const flattenedBands = [];
        for (let bandIndex = 0; bandIndex < bands; bandIndex += 1) {
            const series = bandFrames.map(function (frame) {
                return Number(frame[bandIndex]) || 0;
            });
            const normalizedSeries = normalizeSeriesToUnit(series);
            const resampled = resampleSeries(normalizedSeries, resampledFrameCount);
            for (let sampleIndex = 0; sampleIndex < resampled.length; sampleIndex += 1) {
                flattenedBands.push(Number(resampled[sampleIndex]) || 0);
            }
        }

        return {
            bands: flattenedBands,
            centroid: resampleSeries(normalizeSeriesToUnit(centroidFrames), resampledFrameCount),
            rolloff: resampleSeries(normalizeSeriesToUnit(rolloffFrames), resampledFrameCount),
            rawBandFrames: bandFrames,
            rawCentroidFrames: centroidFrames,
            rawRolloffFrames: rolloffFrames
        };
    }

    function averageFrameVectors(frames, indices) {
        const rows = Array.isArray(frames) ? frames : [];
        const selectedIndices = Array.isArray(indices) ? indices : [];
        if (!rows.length || !selectedIndices.length || !Array.isArray(rows[0])) {
            return [];
        }

        const vectorLength = rows[0].length;
        const sums = new Array(vectorLength).fill(0);
        let count = 0;
        selectedIndices.forEach(function (frameIndex) {
            const row = rows[toInt(frameIndex)];
            if (!Array.isArray(row) || row.length !== vectorLength) {
                return;
            }
            for (let index = 0; index < vectorLength; index += 1) {
                sums[index] += Number(row[index]) || 0;
            }
            count += 1;
        });

        if (!count) {
            return [];
        }

        return sums.map(function (value) {
            return value / count;
        });
    }

    function buildFrameWindowIndices(frameCount, startRatio, endRatio) {
        const totalFrames = Math.max(0, toInt(frameCount));
        if (!totalFrames) {
            return [];
        }

        const start = clamp(startRatio, 0, 1);
        const end = clamp(endRatio, start, 1);
        const from = Math.max(0, Math.floor(totalFrames * start));
        const to = Math.min(totalFrames, Math.ceil(totalFrames * end));
        const indices = [];
        for (let index = from; index < to; index += 1) {
            indices.push(index);
        }
        return indices;
    }

    function sampleSequenceIndices(indices, maxItems) {
        const source = Array.isArray(indices) ? indices.slice() : [];
        const limit = Math.max(1, toInt(maxItems));
        if (source.length <= limit) {
            return source;
        }

        const sampled = [];
        for (let index = 0; index < limit; index += 1) {
            const sourcePosition = Math.round((index / Math.max(1, limit - 1)) * (source.length - 1));
            sampled.push(source[sourcePosition]);
        }
        return sampled;
    }

    function detectNucleusFrames(envelopeFrames, zcrFrames, frameDurationSec) {
        const envelope = normalizeSeriesToUnit(envelopeFrames);
        const zcr = normalizeSeriesToUnit(zcrFrames);
        if (!envelope.length) {
            return [];
        }

        const minGapFrames = Math.max(1, Math.round(0.09 / Math.max(0.004, Number(frameDurationSec) || 0.01)));
        const peaks = [];
        let lastAcceptedIndex = -minGapFrames;

        for (let index = 1; index < envelope.length - 1; index += 1) {
            const energy = Number(envelope[index]) || 0;
            const voicedPenalty = (Number(zcr[index]) || 0) * 0.52;
            const score = energy * (1 - voicedPenalty);
            const isLocalPeak = energy >= (Number(envelope[index - 1]) || 0) && energy >= (Number(envelope[index + 1]) || 0);
            if (!isLocalPeak || energy < 0.22 || score < 0.3) {
                continue;
            }

            if ((index - lastAcceptedIndex) < minGapFrames && peaks.length) {
                if (score > peaks[peaks.length - 1].score) {
                    peaks[peaks.length - 1] = {
                        index: index,
                        score: score
                    };
                    lastAcceptedIndex = index;
                }
                continue;
            }

            peaks.push({
                index: index,
                score: score
            });
            lastAcceptedIndex = index;
        }

        if (!peaks.length) {
            let bestIndex = 0;
            let bestScore = 0;
            envelope.forEach(function (value, index) {
                const score = (Number(value) || 0) * (1 - ((Number(zcr[index]) || 0) * 0.45));
                if (score > bestScore) {
                    bestScore = score;
                    bestIndex = index;
                }
            });
            if (bestScore >= 0.14) {
                return [bestIndex];
            }
            return [];
        }

        return peaks.map(function (peak) {
            return peak.index;
        });
    }

    function buildNucleusSequence(frames, centroidFrames, rolloffFrames, nucleusIndices, maxItems) {
        const rows = Array.isArray(frames) ? frames : [];
        const indices = sampleSequenceIndices(nucleusIndices, maxItems);
        if (!rows.length || !indices.length || !Array.isArray(rows[0])) {
            return [];
        }

        const flattened = [];
        indices.forEach(function (frameIndex) {
            const row = rows[toInt(frameIndex)];
            if (!Array.isArray(row)) {
                return;
            }
            row.forEach(function (value) {
                flattened.push(Number(value) || 0);
            });
            flattened.push(Number((Array.isArray(centroidFrames) ? centroidFrames[frameIndex] : 0)) || 0);
            flattened.push(Number((Array.isArray(rolloffFrames) ? rolloffFrames[frameIndex] : 0)) || 0);
        });

        return flattened;
    }

    function extractMatcherFeatures(samples, sampleRate) {
        const trimmed = trimMatcherSilence(samples, sampleRate);
        if (!(trimmed instanceof Float32Array) || trimmed.length <= 0) {
            return null;
        }
        const normalized = normalizeSamplesByPeak(trimmed);
        const effectiveSampleRate = Math.max(8000, toInt(sampleRate) || 16000);
        const minSamples = Math.max(240, Math.round(effectiveSampleRate * 0.08));
        if (normalized.length < minSamples) {
            return null;
        }

        const frameSize = Math.max(64, Math.round(effectiveSampleRate * 0.012));
        const hopSize = Math.max(32, Math.round(frameSize * 0.5));
        const envelopeFrames = [];
        const zcrFrames = [];
        let cursor = 0;
        while (cursor < normalized.length) {
            const end = Math.min(normalized.length, cursor + frameSize);
            const count = Math.max(1, end - cursor);
            let rmsSum = 0;
            let zeroCrossings = 0;
            let previous = normalized[cursor] || 0;
            for (let index = cursor; index < end; index += 1) {
                const value = normalized[index] || 0;
                rmsSum += value * value;
                if (index > cursor) {
                    const currentSign = value >= 0;
                    const previousSign = previous >= 0;
                    if (currentSign !== previousSign) {
                        zeroCrossings += 1;
                    }
                }
                previous = value;
            }
            envelopeFrames.push(Math.sqrt(rmsSum / count));
            zcrFrames.push(zeroCrossings / count);
            cursor += hopSize;
        }

        const envelope = resampleSeries(normalizeSeriesToUnit(envelopeFrames), 96);
        const zcr = resampleSeries(normalizeSeriesToUnit(zcrFrames), 96);
        const waveform = resampleSeries(Array.from(normalized), 512);
        const spectral = buildSpectralProfile(
            normalized,
            effectiveSampleRate,
            frameSize,
            hopSize,
            8
        );
        const frameDurationSec = hopSize / effectiveSampleRate;
        const nucleusIndices = spectral
            ? detectNucleusFrames(envelopeFrames, zcrFrames, frameDurationSec)
            : [];
        const onsetIndices = spectral ? buildFrameWindowIndices(spectral.rawBandFrames.length, 0, 0.18) : [];
        const codaIndices = spectral ? buildFrameWindowIndices(spectral.rawBandFrames.length, 0.82, 1) : [];
        const absoluteEnergy = normalized.reduce(function (sum, value) {
            return sum + Math.abs(value || 0);
        }, 0) / Math.max(1, normalized.length);

        return {
            durationSec: normalized.length / effectiveSampleRate,
            envelope: envelope,
            zcr: zcr,
            waveform: waveform,
            spectralBands: spectral ? spectral.bands : [],
            spectralCentroid: spectral ? spectral.centroid : [],
            spectralRolloff: spectral ? spectral.rolloff : [],
            nucleusCount: nucleusIndices.length,
            nucleusBandProfile: spectral ? averageFrameVectors(spectral.rawBandFrames, nucleusIndices) : [],
            nucleusSequence: spectral
                ? buildNucleusSequence(
                    spectral.rawBandFrames,
                    spectral.rawCentroidFrames,
                    spectral.rawRolloffFrames,
                    nucleusIndices,
                    4
                )
                : [],
            onsetBandProfile: spectral ? averageFrameVectors(spectral.rawBandFrames, onsetIndices) : [],
            codaBandProfile: spectral ? averageFrameVectors(spectral.rawBandFrames, codaIndices) : [],
            absoluteEnergy: absoluteEnergy
        };
    }

    function matcherSimilarityScore(leftFeatures, rightFeatures) {
        if (!leftFeatures || !rightFeatures) {
            return 0;
        }

        const durationRatio = (leftFeatures.durationSec > 0 && rightFeatures.durationSec > 0)
            ? Math.min(leftFeatures.durationSec, rightFeatures.durationSec) / Math.max(leftFeatures.durationSec, rightFeatures.durationSec)
            : 0;
        const energyRatio = (leftFeatures.absoluteEnergy > 0 && rightFeatures.absoluteEnergy > 0)
            ? Math.min(leftFeatures.absoluteEnergy, rightFeatures.absoluteEnergy) / Math.max(leftFeatures.absoluteEnergy, rightFeatures.absoluteEnergy)
            : 0;
        const envelopeCosine = (cosineSimilarity(leftFeatures.envelope, rightFeatures.envelope) + 1) * 0.5;
        const envelopeMae = 1 - meanAbsoluteDifference(leftFeatures.envelope, rightFeatures.envelope);
        const waveformCosine = (cosineSimilarity(leftFeatures.waveform, rightFeatures.waveform) + 1) * 0.5;
        const waveformMae = 1 - (meanAbsoluteDifference(leftFeatures.waveform, rightFeatures.waveform) * 0.5);
        const zcrCosine = (cosineSimilarity(leftFeatures.zcr, rightFeatures.zcr) + 1) * 0.5;
        const spectralBandCosine = (cosineSimilarity(leftFeatures.spectralBands, rightFeatures.spectralBands) + 1) * 0.5;
        const spectralBandMae = 1 - meanAbsoluteDifference(leftFeatures.spectralBands, rightFeatures.spectralBands);
        const spectralCentroidScore = 1 - meanAbsoluteDifference(leftFeatures.spectralCentroid, rightFeatures.spectralCentroid);
        const spectralRolloffScore = 1 - meanAbsoluteDifference(leftFeatures.spectralRolloff, rightFeatures.spectralRolloff);
        const nucleusCountRatio = (Number(leftFeatures.nucleusCount) > 0 && Number(rightFeatures.nucleusCount) > 0)
            ? Math.min(Number(leftFeatures.nucleusCount), Number(rightFeatures.nucleusCount))
                / Math.max(Number(leftFeatures.nucleusCount), Number(rightFeatures.nucleusCount))
            : 0;
        const nucleusProfileCosine = (cosineSimilarity(leftFeatures.nucleusBandProfile, rightFeatures.nucleusBandProfile) + 1) * 0.5;
        const nucleusProfileMae = 1 - meanAbsoluteDifference(leftFeatures.nucleusBandProfile, rightFeatures.nucleusBandProfile);
        const nucleusSequenceCosine = (cosineSimilarity(leftFeatures.nucleusSequence, rightFeatures.nucleusSequence) + 1) * 0.5;
        const nucleusSequenceMae = 1 - meanAbsoluteDifference(leftFeatures.nucleusSequence, rightFeatures.nucleusSequence);
        const onsetCosine = (cosineSimilarity(leftFeatures.onsetBandProfile, rightFeatures.onsetBandProfile) + 1) * 0.5;
        const onsetMae = 1 - meanAbsoluteDifference(leftFeatures.onsetBandProfile, rightFeatures.onsetBandProfile);
        const codaCosine = (cosineSimilarity(leftFeatures.codaBandProfile, rightFeatures.codaBandProfile) + 1) * 0.5;
        const codaMae = 1 - meanAbsoluteDifference(leftFeatures.codaBandProfile, rightFeatures.codaBandProfile);

        const envelopeScore = clamp((envelopeCosine * 0.6) + (clamp(envelopeMae, 0, 1) * 0.4), 0, 1);
        const waveformScore = clamp((waveformCosine * 0.5) + (clamp(waveformMae, 0, 1) * 0.5), 0, 1);
        const zcrScore = clamp(zcrCosine, 0, 1);
        const spectralBandScore = clamp((spectralBandCosine * 0.62) + (clamp(spectralBandMae, 0, 1) * 0.38), 0, 1);
        const nucleusProfileScore = clamp((nucleusProfileCosine * 0.62) + (clamp(nucleusProfileMae, 0, 1) * 0.38), 0, 1);
        const nucleusSequenceScore = clamp((nucleusSequenceCosine * 0.58) + (clamp(nucleusSequenceMae, 0, 1) * 0.42), 0, 1);
        const onsetScore = clamp((onsetCosine * 0.56) + (clamp(onsetMae, 0, 1) * 0.44), 0, 1);
        const codaScore = clamp((codaCosine * 0.56) + (clamp(codaMae, 0, 1) * 0.44), 0, 1);
        const spectralShapeScore = clamp(
            (spectralBandScore * 0.7)
            + (clamp(spectralCentroidScore, 0, 1) * 0.18)
            + (clamp(spectralRolloffScore, 0, 1) * 0.12),
            0,
            1
        );
        const vowelCoreScore = clamp((nucleusProfileScore * 0.52) + (nucleusSequenceScore * 0.48), 0, 1);
        const edgeScore = clamp((onsetScore * 0.54) + (codaScore * 0.46), 0, 1);

        const baseScore = (
            (envelopeScore * 0.14)
            + (waveformScore * 0.08)
            + (zcrScore * 0.08)
            + (spectralShapeScore * 0.24)
            + (vowelCoreScore * 0.25)
            + (edgeScore * 0.09)
            + (clamp(durationRatio, 0, 1) * 0.07)
            + (clamp(energyRatio, 0, 1) * 0.05)
        ) * 100;

        const durationPenalty = Math.pow(1 - clamp(durationRatio, 0, 1), 1.18) * 42;
        const spectralPenalty = Math.pow(1 - spectralShapeScore, 1.24) * 22;
        const envelopePenalty = Math.pow(1 - envelopeScore, 1.1) * 8;
        const vowelPenalty = Math.pow(1 - vowelCoreScore, 1.18) * 16;
        const edgePenalty = Math.pow(1 - edgeScore, 1.1) * 9;
        const nucleusCountPenalty = Math.pow(1 - clamp(nucleusCountRatio, 0, 1), 1.12) * 28;
        const calibrated = clamp(
            baseScore - durationPenalty - spectralPenalty - envelopePenalty - vowelPenalty - edgePenalty - nucleusCountPenalty,
            0,
            100
        );

        return Math.round(calibrated * 100) / 100;
    }

    function loadSourceArrayBuffer(source, signal, isPending) {
        if (source instanceof Blob) {
            return source.arrayBuffer();
        }
        const url = String(source || '').trim();
        if (!url) {
            return Promise.reject(new Error('missing_audio_source'));
        }
        return root.fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'force-cache',
            signal: signal
        }).then(function (response) {
            if (!isPending()) return;
            if (!response || !response.ok) {
                throw new Error('audio_fetch_failed');
            }
            return response.arrayBuffer();
        });
    }

    function getMatcherFeaturesFromSource(ctx, run, source, cacheKey = '') {
        const matcher = getSpeakingMatcherState(ctx);
        if (!matcher) {
            return Promise.reject(new Error('missing_matcher_state'));
        }

        if (cacheKey && Object.prototype.hasOwnProperty.call(matcher.referenceFeatureCache, cacheKey)) {
            return Promise.resolve(matcher.referenceFeatureCache[cacheKey]);
        }
        if (cacheKey && Object.prototype.hasOwnProperty.call(matcher.referenceFeaturePromises, cacheKey)) {
            return matcher.referenceFeaturePromises[cacheKey];
        }

        const request = runSpeakingRequest(ctx, run, function (signal, isPending) {
            return loadSourceArrayBuffer(source, signal, isPending).then(function (arrayBuffer) {
                if (!isPending()) return;
                return decodeAudioArrayBuffer(ctx, arrayBuffer);
            }).then(function (audioBuffer) {
                if (!isPending()) return;
                const samples = audioBufferToMonoSamples(audioBuffer);
                const features = extractMatcherFeatures(samples, Number(audioBuffer && audioBuffer.sampleRate) || 16000);
                if (!features) throw new Error('audio_too_short');
                return features;
            });
        }, 30000).then(function (features) {
            if (cacheKey) {
                matcher.referenceFeatureCache[cacheKey] = features;
            }
            return features;
        }).finally(function () {
            if (cacheKey && matcher.referenceFeaturePromises[cacheKey] === request) {
                delete matcher.referenceFeaturePromises[cacheKey];
            }
        });

        if (cacheKey) {
            matcher.referenceFeaturePromises[cacheKey] = request;
        }
        return request;
    }

    function getWordSpeakingDisplayData(word, run) {
        const displayTexts = (word && word.speaking_display_texts && typeof word.speaking_display_texts === 'object')
            ? $.extend({}, word.speaking_display_texts)
            : {};
        const targetText = String(
            word && word.speaking_target_text
            || displayTexts.target_text
            || word && word.title
            || ''
        ).trim();
        const targetLabel = String(
            word && word.speaking_target_label
            || displayTexts.target_label
            || ''
        ).trim();
        const targetField = String(
            run && run.targetField
            || word && word.speaking_target_field
            || displayTexts.target_field
            || ''
        ).trim();

        if (!displayTexts.target_text) {
            displayTexts.target_text = targetText;
        }
        if (!displayTexts.target_label) {
            displayTexts.target_label = targetLabel;
        }
        if (!displayTexts.target_field) {
            displayTexts.target_field = targetField;
        }
        if (!displayTexts.title) {
            displayTexts.title = String(word && word.title || '');
        }
        if (!displayTexts.ipa) {
            displayTexts.ipa = String(word && word.recording_ipa || '');
        }

        return {
            targetText: targetText,
            targetLabel: targetLabel,
            targetField: targetField,
            displayTexts: displayTexts
        };
    }

    function normalizeMatcherText(text) {
        return String(text || '')
            .toLowerCase()
            .replace(/[\s'’`ˈˌ.\-_/\\]+/g, '')
            .trim();
    }

    function extractMatcherTextProfile(word, run) {
        const displayData = getWordSpeakingDisplayData(word, run);
        const normalizedText = normalizeMatcherText(displayData.targetText || word && word.title || '');
        const graphemes = segmentGraphemes(normalizedText);
        let vowelCount = 0;
        let priorWasVowel = false;

        graphemes.forEach(function (grapheme) {
            const isVowel = MATCHER_VOWEL_CHAR_PATTERN.test(String(grapheme || ''));
            if (isVowel && !priorWasVowel) {
                vowelCount += 1;
            }
            priorWasVowel = isVowel;
        });

        return {
            normalizedText: normalizedText,
            graphemeCount: graphemes.length,
            vowelCount: vowelCount,
            leadingChar: graphemes.length ? String(graphemes[0] || '') : '',
            trailingChar: graphemes.length ? String(graphemes[graphemes.length - 1] || '') : ''
        };
    }

    function buildMatcherPracticeCandidatePool(run, targetWord, options) {
        const sourceWords = Array.isArray(run && run.words) ? run.words : [];
        const targetId = toInt(targetWord && targetWord.id);
        const opts = (options && typeof options === 'object') ? options : {};
        const limit = Math.max(0, toInt(opts.limit) || MATCHER_COMPETITION_DISTRACTOR_LIMIT);
        if (!targetId || !limit) {
            return targetWord ? [targetWord] : [];
        }

        const targetProfile = extractMatcherTextProfile(targetWord, run);
        const candidates = sourceWords.filter(function (word) {
            return !!word
                && toInt(word.id) !== targetId
                && String(word.speaking_best_correct_audio_url || '').trim() !== '';
        }).map(function (word, index) {
            const profile = extractMatcherTextProfile(word, run);
            const graphemeDelta = Math.abs(profile.graphemeCount - targetProfile.graphemeCount);
            const vowelDelta = Math.abs(profile.vowelCount - targetProfile.vowelCount);
            const sameStart = targetProfile.leadingChar !== '' && profile.leadingChar === targetProfile.leadingChar;
            const sameEnd = targetProfile.trailingChar !== '' && profile.trailingChar === targetProfile.trailingChar;
            const overlap = targetProfile.normalizedText !== '' && profile.normalizedText !== ''
                ? (targetProfile.normalizedText.indexOf(profile.leadingChar) !== -1 ? 1 : 0)
                    + (targetProfile.normalizedText.indexOf(profile.trailingChar) !== -1 ? 1 : 0)
                : 0;

            return {
                word: word,
                index: index,
                hardScore: (graphemeDelta * 1.3) + (vowelDelta * 2.2) - (sameStart ? 0.8 : 0) - (sameEnd ? 0.55 : 0) - (overlap * 0.18)
            };
        });

        if (!candidates.length) {
            return [targetWord];
        }

        const hardCount = Math.min(limit, Math.max(4, Math.ceil(limit * 0.6)));
        const easyCount = Math.max(0, limit - hardCount);
        const hardMatches = candidates
            .slice()
            .sort(function (left, right) {
                if (left.hardScore === right.hardScore) {
                    return left.index - right.index;
                }
                return left.hardScore - right.hardScore;
            })
            .slice(0, hardCount)
            .map(function (row) {
                return row.word;
            });

        const selectedIds = {};
        selectedIds[targetId] = true;
        hardMatches.forEach(function (word) {
            selectedIds[toInt(word && word.id)] = true;
        });

        const easyMatches = candidates
            .slice()
            .sort(function (left, right) {
                if (left.hardScore === right.hardScore) {
                    return left.index - right.index;
                }
                return right.hardScore - left.hardScore;
            })
            .map(function (row) {
                return row.word;
            })
            .filter(function (word) {
                return !selectedIds[toInt(word && word.id)];
            })
            .slice(0, easyCount);

        return [targetWord].concat(hardMatches, easyMatches);
    }

    function applyMatcherCompetitionAdjustments(rankedRows, options) {
        const rows = (Array.isArray(rankedRows) ? rankedRows : []).filter(function (row) {
            return !!row && !!row.word;
        });
        if (!rows.length) {
            return null;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const expectedWordId = toInt(opts.expectedWordId);
        const focusRow = expectedWordId
            ? (rows.find(function (row) {
                return toInt(row.word && row.word.id) === expectedWordId;
            }) || null)
            : rows[0];
        if (!focusRow) {
            return null;
        }

        const competitors = rows.filter(function (row) {
            return toInt(row.word && row.word.id) !== toInt(focusRow.word && focusRow.word.id);
        });
        const sortedCompetitors = competitors
            .slice()
            .sort(function (left, right) {
                return (Number(right.score) || 0) - (Number(left.score) || 0);
            });
        const topCompetitorScore = Number(sortedCompetitors[0] && sortedCompetitors[0].score) || 0;
        const topThree = sortedCompetitors.slice(0, 3);
        const meanTopCompetitorScore = topThree.length
            ? topThree.reduce(function (sum, row) {
                return sum + (Number(row && row.score) || 0);
            }, 0) / topThree.length
            : 0;
        const closeCompetitorCount = sortedCompetitors.filter(function (row) {
            const competitorScore = Number(row && row.score) || 0;
            return competitorScore >= Math.max(34, (Number(focusRow.score) || 0) - 12);
        }).length;
        const margin = (Number(focusRow.score) || 0) - topCompetitorScore;

        let adjustedScore = Number(focusRow.score) || 0;
        if (expectedWordId) {
            if (margin < 0) {
                adjustedScore -= 36 + Math.min(24, Math.abs(margin) * 1.35);
            } else if (margin < 4) {
                adjustedScore -= 20 + ((4 - margin) * 2.8);
            } else if (margin < 9) {
                adjustedScore -= (9 - margin) * 1.65;
            }
        } else {
            if (margin < 2.5) {
                adjustedScore -= 18 + ((2.5 - margin) * 4.2);
            } else if (margin < 6) {
                adjustedScore -= (6 - margin) * 1.8;
            }
        }

        const genericPenalty = Math.max(0, meanTopCompetitorScore - 20) * 0.82;
        const crowdPenalty = Math.max(0, closeCompetitorCount - 1) * 4.6;
        adjustedScore -= genericPenalty + crowdPenalty;

        if (margin > 14 && meanTopCompetitorScore < 26) {
            adjustedScore += Math.min(5, (margin - 14) * 0.28);
        }

        return {
            focusRow: focusRow,
            adjustedScore: clamp(adjustedScore, 0, 100),
            rawScore: clamp(Number(focusRow.score) || 0, 0, 100),
            margin: margin,
            topCompetitorScore: topCompetitorScore,
            meanTopCompetitorScore: meanTopCompetitorScore,
            closeCompetitorCount: closeCompetitorCount,
            matchedWordIsExpected: expectedWordId > 0 ? toInt(rows[0] && rows[0].word && rows[0].word.id) === expectedWordId : true
        };
    }

    function buildAudioMatcherResult(ctx, run, word, score, transcriptText, meta) {
        const resultMeta = (meta && typeof meta === 'object') ? meta : {};
        const roundedScore = Math.round(clamp(Number(score) || 0, 0, 100) * 100) / 100;
        const bucket = speakingScoreBucket(roundedScore, String(run && run.provider || ''));
        const displayData = getWordSpeakingDisplayData(word, run);
        const transcript = String(transcriptText || '').trim();

        return {
            wordset_id: toInt(ctx && ctx.wordsetId),
            word_id: toInt(word && word.id),
            target_field: displayData.targetField,
            target_label: displayData.targetLabel,
            target_text: displayData.targetText,
            normalized_target_text: displayData.targetText,
            normalized_transcript_text: transcript,
            score: roundedScore,
            raw_score: Math.round(clamp(Number(resultMeta.rawScore) || roundedScore, 0, 100) * 100) / 100,
            bucket: bucket,
            competition_margin: Math.round((Number(resultMeta.margin) || 0) * 100) / 100,
            top_competitor_score: Math.round((Number(resultMeta.topCompetitorScore) || 0) * 100) / 100,
            mean_top_competitor_score: Math.round((Number(resultMeta.meanTopCompetitorScore) || 0) * 100) / 100,
            close_competitor_count: toInt(resultMeta.closeCompetitorCount),
            display_texts: displayData.displayTexts,
            best_correct_audio_url: String(word && word.speaking_best_correct_audio_url || ''),
            transcript_text: transcript
        };
    }

    function scoreSpeakingAudioMatcher(ctx, run, blob, candidateWords, options) {
        const words = (Array.isArray(candidateWords) ? candidateWords : []).filter(function (word) {
            return !!word && String(word.speaking_best_correct_audio_url || '').trim() !== '';
        });
        if (!words.length) {
            return Promise.reject(new Error('no_match_candidates'));
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const generation = speakingState(ctx).captureGeneration;
        return getMatcherFeaturesFromSource(ctx, run, blob).then(function (attemptFeatures) {
            if (!isCurrentSpeakingAttempt(ctx, run, generation)) throw new Error('request_cancelled');
            return Promise.all(words.map(function (word) {
                const audioUrl = String(word && word.speaking_best_correct_audio_url || '').trim();
                if (!audioUrl) {
                    return null;
                }

                return getMatcherFeaturesFromSource(ctx, run, audioUrl, audioUrl).then(function (referenceFeatures) {
                    if (!isCurrentSpeakingAttempt(ctx, run, generation)) return null;
                    return {
                        word: word,
                        score: matcherSimilarityScore(referenceFeatures, attemptFeatures)
                    };
                }).catch(function () {
                    return null;
                });
            })).then(function (rows) {
                const ranked = rows.filter(function (row) {
                    return !!row && !!row.word;
                }).sort(function (left, right) {
                    return (Number(right.score) || 0) - (Number(left.score) || 0);
                });
                if (!ranked.length) {
                    throw new Error('no_match_candidates');
                }

                const competition = applyMatcherCompetitionAdjustments(ranked, {
                    expectedWordId: toInt(opts.expectedWordId)
                });
                if (!competition || !competition.focusRow || !competition.focusRow.word) {
                    throw new Error('no_match_candidates');
                }

                const best = competition.focusRow;
                const bestResult = buildAudioMatcherResult(
                    ctx,
                    run,
                    best.word,
                    competition.adjustedScore,
                    (opts.fallbackTranscriptText !== undefined)
                        ? String(opts.fallbackTranscriptText || '')
                        : '',
                    competition
                );
                bestResult.matched = bestResult.bucket !== 'wrong'
                    && (!opts.expectedWordId || !!competition.matchedWordIsExpected);
                return bestResult;
            });
        });
    }

    function resolveSpeakingMicErrorMessage(ctx, error, fallbackKey) {
        const fallback = String(gameText(ctx, fallbackKey || 'gamesSpeakingMicError'));
        const errorName = String(error && error.name || '');
        const browserMicErrors = [
            'NotAllowedError',
            'PermissionDeniedError',
            'NotFoundError',
            'DevicesNotFoundError',
            'NotReadableError',
            'TrackStartError',
            'OverconstrainedError',
            'ConstraintNotSatisfiedError',
            'SecurityError',
            'AbortError'
        ];
        if (browserMicErrors.indexOf(errorName) !== -1) {
            return fallback;
        }

        const rawMessage = String(error && error.message || '').trim();
        if (rawMessage === '' || rawMessage.indexOf('_') !== -1 || rawMessage.length > 140) {
            return fallback;
        }
        return rawMessage;
    }

    function resolveSpeakingServiceErrorMessage(ctx, error, fallbackKey) {
        const fallback = String(gameText(ctx, fallbackKey || 'gamesSpeakingSttError'));
        if (error && error.llToolsRequestFailed) {
            return fallback;
        }

        const rawMessage = String(error && error.message || '').trim();
        if (rawMessage === '' || rawMessage.indexOf('_') !== -1 || rawMessage.length > 140) {
            return fallback;
        }
        return rawMessage;
    }

    function resolveSpeakingMatcherErrorMessage(ctx, error, fallbackMessage) {
        const rawMessage = String(error && error.message || '').trim();
        if (rawMessage !== '' && rawMessage.indexOf('_') === -1 && rawMessage.length <= 140) {
            return rawMessage;
        }
        return String(fallbackMessage || gameText(ctx, 'gamesSpeakingSttError'));
    }

    function transcribeSpeakingBlob(ctx, run, blob) {
        if (!blob || !run) {
            return Promise.reject(new Error('missing_blob'));
        }

        if (usesSpeakingBridge(ctx, run)) {
            const bridge = getSpeakingAttemptBridge(ctx, run);
            if (!bridge || typeof bridge.transcribeSpeakingAttempt !== 'function') {
                return Promise.reject(new Error(String(gameText(ctx, 'gamesSpeakingApiUnavailable'))));
            }
            return runSpeakingRequest(ctx, run, function () {
                return bridge.transcribeSpeakingAttempt(blob, run, ctx);
            }).then(function (payload) {
                const transcript = typeof payload === 'string'
                    ? String(payload).trim()
                    : extractTranscriptFromLocalPayload(payload);
                if (!transcript) {
                    throw new Error(String(gameText(ctx, 'gamesSpeakingSttError')));
                }
                return transcript;
            });
        }

        if (String(run.provider || '') === 'assemblyai' || String(run.provider || '') === 'hosted_api') {
            const formData = new FormData();
            formData.append('action', ctx.transcribeAttemptAction);
            formData.append('nonce', ctx.nonce);
            formData.append('wordset_id', String(ctx.wordsetId));
            formData.append('target_field', String(run.targetField || ''));
            if (run && run.prompt && run.prompt.target && run.prompt.target.id) {
                formData.append('word_id', String(run.prompt.target.id));
            }
            if (run && run.prompt && run.prompt.target && run.prompt.target.title) {
                formData.append('word_title', String(run.prompt.target.title));
            }
            formData.append('audio', blob, 'speaking-attempt.webm');
            return fetchJsonForm(ctx, run, ctx.ajaxUrl, formData).then(function (payload) {
                if (!payload || !payload.success || !payload.data) {
                    throw new Error(String(gameText(ctx, 'gamesSpeakingSttError')));
                }
                return String(payload.data.transcript || payload.data.text || '').trim();
            });
        }

        const localFormData = new FormData();
        localFormData.append('audio', blob, 'speaking-attempt.webm');
        localFormData.append('target_field', String(run.targetField || ''));
        if (run && run.prompt && run.prompt.target && run.prompt.target.id) {
            localFormData.append('word_id', String(run.prompt.target.id));
        }
        if (run && run.prompt && run.prompt.target && run.prompt.target.title) {
            localFormData.append('word_title', String(run.prompt.target.title));
        }
        return fetchJsonForm(ctx, run, String(run.localEndpoint || ''), localFormData, {
            credentials: 'omit',
            mode: 'cors'
        }).then(function (payload) {
            const transcript = extractTranscriptFromLocalPayload(payload);
            if (!transcript) {
                throw new Error(String(gameText(ctx, 'gamesSpeakingSttError')));
            }
            return transcript;
        });
    }

    function scoreSpeakingTranscript(ctx, run, transcript) {
        if (usesSpeakingBridge(ctx, run)) {
            const bridge = getSpeakingAttemptBridge(ctx, run);
            if (!bridge || typeof bridge.scoreSpeakingAttempt !== 'function') {
                return Promise.reject(new Error(String(gameText(ctx, 'gamesSpeakingSttError'))));
            }
            return runSpeakingRequest(ctx, run, function () {
                return bridge.scoreSpeakingAttempt(run, transcript, ctx);
            });
        }

        const formData = new FormData();
        formData.append('action', ctx.scoreAttemptAction);
        formData.append('nonce', ctx.nonce);
        formData.append('wordset_id', String(ctx.wordsetId));
        formData.append('word_id', String(toInt(run && run.prompt && run.prompt.target && run.prompt.target.id)));
        formData.append('target_field', String(run && run.targetField || ''));
        formData.append('transcript', String(transcript || ''));
        return fetchJsonForm(ctx, run, ctx.ajaxUrl, formData).then(function (payload) {
            if (!payload || !payload.success || !payload.data) {
                throw new Error(String(gameText(ctx, 'gamesSpeakingSttError')));
            }
            return payload.data;
        });
    }

    function getSpeakingStackActiveCards(run) {
        return (Array.isArray(run && run.cards) ? run.cards : []).filter(function (card) {
            return !!card && !card.exploding && !card.removedFromStack && toInt(card.word && card.word.id) > 0;
        });
    }

    function isSpeakingStackCleared(run) {
        return run.allWordsQueued && !getSpeakingStackActiveCards(run).length;
    }

    function getSpeakingStackRemainingCount(run) {
        return Math.max(0, toInt(run.totalWordCount) - toInt(run.clearedCount));
    }

    function canAutoBlastSpeakingStack(run) {
        const remaining = getSpeakingStackRemainingCount(run);
        return remaining > 0 && run.blastCharges >= remaining;
    }

    function pickBestSpeakingStackMatch(results) {
        const bucketRank = {
            wrong: 0,
            close: 1,
            right: 2
        };
        let best = null;

        (Array.isArray(results) ? results : []).forEach(function (result) {
            if (!result || typeof result !== 'object') {
                return;
            }

            const nextScore = clamp(Number(result.score) || 0, 0, 100);
            const nextRank = bucketRank[String(result.bucket || 'wrong')] || 0;
            if (!best) {
                best = $.extend({}, result, {
                    score: nextScore
                });
                return;
            }

            const bestScore = clamp(Number(best.score) || 0, 0, 100);
            const bestRank = bucketRank[String(best.bucket || 'wrong')] || 0;
            if (nextScore > bestScore || (nextScore === bestScore && nextRank > bestRank)) {
                best = $.extend({}, result, {
                    score: nextScore
                });
            }
        });

        if (!best) {
            return {
                matched: false,
                word_id: 0,
                score: 0,
                bucket: 'wrong'
            };
        }

        return $.extend({
            matched: String(best.bucket || 'wrong') !== 'wrong'
        }, best);
    }

    function scoreSpeakingStackTranscript(ctx, run, transcript, activeCards) {
        const activeWordIds = Array.from(activeCards.keys());
        if (!activeWordIds.length) {
            return Promise.resolve({
                matched: false,
                word_id: 0,
                score: 0,
                bucket: 'wrong'
            });
        }

        if (usesSpeakingBridge(ctx, run)) {
            const bridge = getSpeakingAttemptBridge(ctx, run);
            if (bridge && typeof bridge.scoreSpeakingMatchAttempt === 'function') {
                return runSpeakingRequest(ctx, run, function () {
                    return bridge.scoreSpeakingMatchAttempt(run, transcript, activeWordIds, ctx);
                });
            }
            if (!bridge || typeof bridge.scoreSpeakingAttempt !== 'function') {
                return Promise.reject(new Error(String(gameText(ctx, 'gamesSpeakingApiUnavailable'))));
            }

            return runSpeakingRequest(ctx, run, function () {
                return Promise.all(Array.from(activeCards.values(), function (card) {
                    const candidateRun = $.extend({}, run, { prompt: { target: card.word } });
                    return Promise.resolve(bridge.scoreSpeakingAttempt(candidateRun, transcript, ctx)).then(function (result) {
                        if (!result || typeof result !== 'object') return null;
                        return $.extend({}, result, { word_id: toInt(result.word_id) || toInt(card.word && card.word.id) });
                    }).catch(function () { return null; });
                })).then(pickBestSpeakingStackMatch);
            });
        }

        const formData = new FormData();
        formData.append('action', ctx.matchAttemptAction);
        formData.append('nonce', ctx.nonce);
        formData.append('wordset_id', String(ctx.wordsetId));
        formData.append('target_field', String(run && run.targetField || ''));
        formData.append('transcript', String(transcript || ''));
        activeWordIds.forEach(function (wordId) {
            formData.append('word_ids[]', String(wordId));
        });

        return fetchJsonForm(ctx, run, ctx.ajaxUrl, formData).then(function (payload) {
            if (!payload || !payload.success || !payload.data) {
                throw new Error(String(gameText(ctx, 'gamesSpeakingSttError')));
            }
            return payload.data;
        });
    }

    function playSpeakingCorrectAudio(ctx) {
        if (!ctx || !ctx.speakingCorrectAudio || !ctx.speakingCorrectAudio.getAttribute('src')) {
            return Promise.resolve(false);
        }
        try {
            ctx.speakingCorrectAudio.currentTime = 0;
        } catch (_) { /* no-op */ }
        const playAttempt = ctx.speakingCorrectAudio.play();
        if (playAttempt && typeof playAttempt.then === 'function') {
            return playAttempt.then(function () {
                return true;
            }).catch(function () {
                return false;
            });
        }
        return Promise.resolve(true);
    }

    function playSpeakingAttemptAudio(ctx) {
        if (!ctx || !ctx.speakingAttemptAudio || !ctx.speakingAttemptAudio.getAttribute('src')) {
            return Promise.resolve(false);
        }
        try {
            ctx.speakingAttemptAudio.currentTime = 0;
        } catch (_) { /* no-op */ }
        const playAttempt = ctx.speakingAttemptAudio.play();
        if (playAttempt && typeof playAttempt.then === 'function') {
            return playAttempt.then(function () {
                return true;
            }).catch(function () {
                return false;
            });
        }
        return Promise.resolve(true);
    }

    function applySpeakingResultUi(ctx, result, transcript) {
        const bucket = String(result && result.bucket || 'wrong');
        const score = clamp(Number(result && result.score) || 0, 0, 100);
        const displayTexts = (result && result.display_texts && typeof result.display_texts === 'object')
            ? result.display_texts
            : {};
        const targetWord = ctx.run?.prompt?.target;
        const targetField = String(result?.target_field || displayTexts.target_field || ctx.run?.targetField || '');
        const title = String(displayTexts.title || targetWord?.title || '');
        const reportedTarget = String(result?.target_text || displayTexts.target_text || '');
        const showOrthography = targetField === 'recording_ipa' || (displayTexts.ipa && reportedTarget === displayTexts.ipa)
            || (!ctx.allowIpa && usesIpaComparison(ctx, result));
        const rawTarget = showOrthography ? title : String(result?.display_target_text || reportedTarget || title);
        // The comparison and scoring paths continue to use the original transcript.
        const targetText = !showOrthography && targetField === 'recording_text' && reportedTarget && !result?.display_target_text
            ? (root.LLZazaki?.display(rawTarget) ?? rawTarget) : gameWordText(targetWord, rawTarget);
        const correctAudioUrl = String(result && result.best_correct_audio_url || '');
        const transcriptText = getSpeakingDisplayTranscript(ctx, result, transcript || result && result.normalized_transcript_text);
        const bucketLabelMap = {
            right: String(gameText(ctx, 'gamesSpeakingResultRight')),
            close: String(gameText(ctx, 'gamesSpeakingResultClose')),
            wrong: String(gameText(ctx, 'gamesSpeakingResultWrong'))
        };

        showSpeakingResult(ctx, true);
        if (ctx.$speakingPromptCard && ctx.$speakingPromptCard.length) {
            ctx.$speakingPromptCard.attr('data-speaking-result', bucket);
        }
        if (ctx.$speakingBucket && ctx.$speakingBucket.length) {
            ctx.$speakingBucket.text(bucketLabelMap[bucket] || bucketLabelMap.wrong);
        }
        if (ctx.$speakingScore && ctx.$speakingScore.length) {
            ctx.$speakingScore.text(formatMessage(gameText(ctx, 'gamesSpeakingScoreLabel'), []) + ' ' + Math.round(score) + '%');
        }
        if (ctx.$speakingBar && ctx.$speakingBar.length) {
            ctx.$speakingBar
                .css('width', score + '%')
                .toggleClass('is-right', bucket === 'right')
                .toggleClass('is-wrong', bucket === 'wrong');
        }
        if (ctx.$speakingTranscript && ctx.$speakingTranscript.length) {
            ctx.$speakingTranscript.html(renderSpeakingComparedText(transcriptText, targetText, score, 'heard'));
        }
        if (ctx.$speakingTargetRow && ctx.$speakingTargetRow.length) {
            ctx.$speakingTargetRow.prop('hidden', targetText === '' && correctAudioUrl === '');
        }
        if (ctx.$speakingTarget && ctx.$speakingTarget.length) {
            ctx.$speakingTarget.html(renderSpeakingComparedText(targetText, transcriptText, score, 'target'));
        }
        setSpeakingReferenceAudioSource(ctx, correctAudioUrl);
        if (ctx.$speakingPlayCorrect && ctx.$speakingPlayCorrect.length) {
            ctx.$speakingPlayCorrect.prop('hidden', correctAudioUrl === '');
        }
        if (ctx.$speakingPlayCorrect && ctx.$speakingPlayCorrect.length) {
            updateAudioButtonUi(ctx.$speakingPlayCorrect, false);
        }
        if (ctx.$speakingPlayAttempt && ctx.$speakingPlayAttempt.length) {
            ctx.$speakingPlayAttempt.prop('hidden', !ctx.speakingAttemptAudio || !ctx.speakingAttemptAudio.getAttribute('src'));
            updateAudioButtonUi(ctx.$speakingPlayAttempt, false);
        }
    }

    function handleSpeakingScoredAttempt(ctx, result, transcript, isCurrentAttempt) {
        const run = ctx.run;
        if (!run || !run.prompt) {
            return;
        }

        const bucket = String(result && result.bucket || 'wrong');
        run.summary[bucket] = (run.summary[bucket] || 0) + 1;
        queueOutcome(ctx, run.prompt, bucket !== 'wrong', bucket === 'close' || !!run.prompt.hadWrongBefore, {
            event_source: 'speaking_practice',
            speaking_game_bucket: bucket,
            speaking_score: clamp(Number(result && result.score) || 0, 0, 100),
            stt_provider: String(run.provider || ''),
            speaking_target_field: String(run.targetField || '')
        });
        if (bucket !== 'right') {
            run.prompt.hadWrongBefore = true;
        }
        applySpeakingResultUi(ctx, result, transcript);
        setSpeakingStatus(ctx, String({
            right: gameText(ctx, 'gamesSpeakingResultRight'),
            close: gameText(ctx, 'gamesSpeakingResultClose'),
            wrong: gameText(ctx, 'gamesSpeakingResultWrong')
        }[bucket] || gameText(ctx, 'gamesSpeakingResultWrong')));
        setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingRetry')), false, 'retry');

        const feedbackPromise = bucket === 'close'
            ? Promise.resolve()
            : playFeedbackSound(ctx, bucket === 'right' ? 'correct' : 'wrong');
        feedbackPromise.finally(function () {
            if (isCurrentAttempt() && String(result && result.best_correct_audio_url || '') !== '') {
                playSpeakingCorrectAudio(ctx);
            }
        });
    }

    function getSpeakingStackFeedbackHoldMs(ctx) {
        const config = getGameConfig(ctx, SPEAKING_STACK_GAME_SLUG);
        return Math.max(120, toInt(config && config.feedbackHoldMs));
    }

    function queueSpeakingStackCaptureRestart(ctx, delayMs, error) {
        const run = ctx && ctx.run;
        const state = speakingState(ctx);
        if (!state) {
            return;
        }

        clearSpeakingTimeout(state, 'restartTimer');
        if (!run || run.ended || run.paused || !isSpeakingStackRun(ctx, run)
            || isSpeakingStackCleared(run) || canAutoBlastSpeakingStack(run)) {
            return;
        }

        state.restartTimer = root.setTimeout(function () {
            if (!ctx.run || ctx.run !== run || run.ended || run.paused) {
                return;
            }
            startSpeakingCapture(ctx).catch(function (captureError) {
                if (ctx.run !== run || run.ended || run.paused) {
                    return;
                }
                setSpeakingStatus(ctx, resolveSpeakingMicErrorMessage(
                    ctx,
                    captureError || error,
                    'gamesSpeakingStackMicError'
                ), { state: 'error' });
            });
        }, Math.max(0, toInt(delayMs) || 0));
    }

    function updateSpeakingStackBlastControl(ctx, run) {
        const available = !!(run && !run.paused && !run.ended && run.blastCharges && !canAutoBlastSpeakingStack(run));
        const targeting = available && run.blastTargeting;
        ctx.$speakingStackBlast
            .prop('hidden', !available)
            .prop('disabled', !!(run && run.blastPlayback))
            .attr('aria-pressed', targeting ? 'true' : 'false');
        if (available) {
            ctx.$speakingStackBlast.attr('aria-label', formatMessage(gameText(ctx, 'gamesSpeakingStackBlastCharges'), [run.blastCharges]));
            ctx.$speakingStackBlastCount.text(run.blastCharges);
        }
        ctx.$canvasWrap.toggleClass('ll-wordset-speaking-stack-aiming', !!targeting);
        ctx.$speakingStackBlastTargets.prop('hidden', !targeting);
        if (!targeting) {
            ctx.$speakingStackBlastTargets.empty();
        }
    }

    function getVisibleSpeakingStackCards(run) {
        return getSpeakingStackActiveCards(run).filter(function (card) {
            return card.y + card.height / 2 > 0 && card.y - card.height / 2 < run.height
                && card.x + card.width / 2 > 0 && card.x - card.width / 2 < run.width;
        });
    }

    function renderSpeakingStackBlastTargets(ctx, run) {
        const layer = ctx.$speakingStackBlastTargets.get(0);
        if (!layer) {
            return;
        }
        const targetAttribute = 'data-ll-wordset-speaking-stack-blast-target';
        const focused = layer.contains(root.document.activeElement) ? root.document.activeElement.getAttribute(targetAttribute) : null;
        const targets = getVisibleSpeakingStackCards(run).map(function (card, index) {
            const target = root.document.createElement('button');
            target.type = 'button';
            target.className = 'll-wordset-speaking-stack-blast-target';
            target.setAttribute(targetAttribute, String(card.word.id));
            target.setAttribute('aria-label', formatMessage(gameText(ctx, 'gamesSpeakingStackBlastTarget'), [index + 1]));
            target.style.left = (card.x - card.width / 2) + 'px';
            target.style.top = (card.y - card.height / 2) + 'px';
            target.style.width = card.width + 'px';
            target.style.height = card.height + 'px';
            return target;
        });
        layer.replaceChildren(...targets);
        if (focused) {
            const target = targets.find(function (button) { return button.getAttribute(targetAttribute) === focused; });
            (target || targets[0] || ctx.$speakingStackBlast.get(0)).focus({ preventScroll: true });
        }
    }

    function resumeSpeakingStackAfterBlast(ctx, run) {
        const now = currentTimestamp();
        run.lastSpeechAt = now;
        run.spawnHoldUntil = Math.max(Number(run.spawnHoldUntil) || 0, now + getSpeakingStackThinkPaddingMs(ctx, run));
        queueSpeakingStackCaptureRestart(ctx, 120);
    }

    function cancelSpeakingStackBlastAim(ctx) {
        const run = ctx.run;
        if (!run || !run.blastTargeting) {
            return false;
        }
        run.blastTargeting = false;
        updateSpeakingStackBlastControl(ctx, run);
        ctx.$speakingStackBlast.get(0).focus({ preventScroll: true });
        setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackReady')));
        resumeSpeakingStackAfterBlast(ctx, run);
        return true;
    }

    function toggleSpeakingStackBlast(ctx) {
        const run = ctx.run;
        if (!run || !isSpeakingStackRun(ctx, run) || run.ended || run.paused || !run.blastCharges
            || run.blastPlayback || canAutoBlastSpeakingStack(run)) {
            return;
        }
        if (cancelSpeakingStackBlastAim(ctx) || !getVisibleSpeakingStackCards(run).length) {
            return;
        }
        run.blastTargeting = true;
        // End the current attempt before choosing a box or playing its reference.
        cancelSpeakingCapture(ctx);
        updateSpeakingStackBlastControl(ctx, run);
        renderSpeakingStackBlastTargets(ctx, run);
        ctx.$speakingStackBlastTargets.children().first().get(0).focus({ preventScroll: true });
        setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackBlastAim')));
    }

    function playSpeakingStackReference(ctx, run, reference) {
        const version = ctx.feedbackQueueVersion;
        return playQueuedAudioSources(ctx, [reference.url], {
            cacheKey: 'speaking-stack-word:' + reference.wordId,
            volume: getPromptAudioVolume(ctx, run),
            pausePrompt: false,
            skipPreload: true,
            waitForPlaybackEnd: true
        }).finally(function () {
            if (ctx.feedbackQueueVersion === version) {
                run.pendingReferenceAudio.delete(reference);
            }
        });
    }

    function clearSpeakingStackCard(ctx, run, card, correctAudioUrl, blasted) {
        const now = currentTimestamp();
        run.clearedCount += 1;
        card.removedFromStack = true;
        card.exploding = true;
        card.explosionStyle = blasted ? 'dramatic' : 'correct';
        card.explosionDuration = blasted ? 320 : 220;
        card.removeAt = now + card.explosionDuration;

        spawnExplosion(run, {
            x: card.x,
            y: card.y,
            radius: Math.max(card.width, card.height) * 0.74,
            primaryColor: blasted ? 'rgba(245, 158, 11, 0.96)' : 'rgba(16, 185, 129, 0.96)',
            secondaryColor: blasted ? 'rgba(255, 239, 156, 0.90)' : 'rgba(103, 232, 249, 0.78)',
            duration: 300,
            style: 'ring'
        });
        if (!correctAudioUrl) {
            return Promise.resolve();
        }
        const reference = { url: correctAudioUrl, wordId: toInt(card.word && card.word.id) };
        run.pendingReferenceAudio.add(reference);
        return playSpeakingStackReference(ctx, run, reference);
    }

    function refreshSpeakingStackAfterClear(ctx, run) {
        relayoutSpeakingStackCards(ctx, run);
        if (!getVisibleSpeakingStackCards(run).length) {
            run.visibleTargetSince = null;
            const now = currentTimestamp();
            const enteringCards = getSpeakingStackActiveCards(run).slice(0, 1);
            if (!enteringCards.length && !run.allWordsQueued) {
                const refillCount = run.hasRefilledClearedStack ? SPEAKING_STACK_MAX_REFILL_CARDS : 2;
                while (enteringCards.length < refillCount && !run.allWordsQueued) {
                    const card = spawnSpeakingStackCard(ctx, run, now);
                    if (!card) {
                        break;
                    }
                    card.x = card.stackTargetX;
                    enteringCards.push(card);
                }
                run.hasRefilledClearedStack = true;
                scheduleNextSpeakingStackSpawn(ctx, run, now);
            }
            // Bring the next prompts into view during feedback when the screen would be empty.
            for (const card of enteringCards) {
                card.y = Math.min(card.stackTargetY, card.height / 2);
                card.entryStartX = card.x;
                card.entryStartY = card.y;
            }
            if (enteringCards.length) {
                run.visibleTargetSince = now;
            }
        }
        setSpeakingStackProgressFromRun(ctx, run);
    }

    function useSpeakingStackBlast(ctx, wordId) {
        const run = ctx.run;
        if (!run || !run.blastTargeting || run.paused || run.ended || !run.blastCharges) {
            return;
        }
        const card = getVisibleSpeakingStackCards(run).find(function (target) {
            return toInt(target.word.id) === wordId;
        });
        if (!card) {
            return;
        }
        run.blastTargeting = false;
        run.pendingReferenceAudio.clear();
        stopFeedbackAudio(ctx);
        playSpeakingStackBlast(ctx, run, card);
        ctx.$pauseButton.get(0)?.focus({ preventScroll: true });
    }

    function autoBlastSpeakingStackCard(ctx, run, now) {
        const card = getVisibleSpeakingStackCards(run)[0]
            || getSpeakingStackActiveCards(run)[0]
            || spawnSpeakingStackCard(ctx, run, now);
        if (!card) {
            return;
        }
        // Unspawned words can count toward the final blasts. Bring them onto the board first.
        if (card.y + card.height / 2 <= 0) {
            card.x = card.stackTargetX;
            card.y = card.stackTargetY;
        }
        teardownSpeaking(ctx);
        playSpeakingStackBlast(ctx, run, card);
    }

    function playSpeakingStackBlast(ctx, run, card) {
        run.blastCharges -= 1;
        setSpeakingStackHeard(ctx, '');
        setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackBlastUsed')), { state: 'playback' });
        const playback = clearSpeakingStackCard(ctx, run, card, String(card.word.speaking_best_correct_audio_url || ''), true);
        refreshSpeakingStackAfterClear(ctx, run);
        run.blastPlayback = playback;
        updateSpeakingStackBlastControl(ctx, run);
        playback.finally(function () {
            if (ctx.run !== run || run.blastPlayback !== playback || run.ended) {
                return;
            }
            run.blastPlayback = null;
            updateSpeakingStackBlastControl(ctx, run);
            resumeSpeakingStackAfterBlast(ctx, run);
        });
    }

    function handleSpeakingStackMatches(ctx, run, activeCards, result, transcript) {
        const hasSpans = Array.isArray(result?.matches);
        const replies = hasSpans ? result.matches : (result?.matched ? [result] : []);
        const corrections = [];
        const stillActive = new Set(getSpeakingStackActiveCards(run));
        const targets = new Map(activeCards);
        let cleared = 0;
        let right = 0;
        for (const reply of replies) {
            const id = Number(reply && reply.word_id);
            const card = targets.get(id);
            const bucket = String(reply && reply.bucket || 'wrong');
            if (!card || !stillActive.has(card) || toInt(card.word.id) !== id
                || reply.matched === false || (bucket !== 'right' && bucket !== 'close')) {
                continue;
            }

            targets.delete(id);
            const correctAudioUrl = String(reply.best_correct_audio_url || card.word.speaking_best_correct_audio_url || '');
            if (correctAudioUrl) {
                run.lastCorrectAudioDurationMs += getLoadedAudioDurationMs(ctx, correctAudioUrl);
            }
            clearSpeakingStackCard(ctx, run, card, correctAudioUrl, false);
            cleared += 1;
            if (bucket === 'right') {
                right += 1;
            } else {
                const target = gameWordText(card.word, String(card.word.title || '').trim());
                const targetField = reply.target_field || run.targetField;
                const fallback = !hasSpans && targetField !== 'recording_ipa' ? transcript : '';
                const heard = getSpeakingDisplayTranscript(ctx, reply, fallback).trim();
                if (heard && target && normalizeSpeakingStackSpelling(heard) !== normalizeSpeakingStackSpelling(target)) {
                    corrections.push({ heard, target });
                }
            }
            queueOutcome(ctx, {
                target: card.word,
                recordingType: 'isolation',
                gameSlug: SPEAKING_STACK_GAME_SLUG
            }, true, bucket === 'close', {
                event_source: 'speaking_stack',
                speaking_game_bucket: bucket,
                speaking_score: clamp(Number(reply.score) || 0, 0, 100),
                stt_provider: String(run.provider || ''),
                speaking_target_field: String(run.targetField || '')
            });
        }

        setSpeakingStackHeard(ctx, getSpeakingDisplayTranscript(ctx, result, transcript), corrections);
        if (cleared) {
            refreshSpeakingStackAfterClear(ctx, run);
            const previousCharges = Math.floor(run.spokenCorrectCount / SPEAKING_STACK_RIGHTS_PER_BLAST);
            run.spokenCorrectCount += right;
            const earned = Math.floor(run.spokenCorrectCount / SPEAKING_STACK_RIGHTS_PER_BLAST) - previousCharges;
            if (earned) {
                run.blastCharges += earned;
                updateSpeakingStackBlastControl(ctx, run);
            }
        }
        setSpeakingStatus(ctx, String(gameText(ctx, right ? 'gamesSpeakingResultRight'
            : cleared ? 'gamesSpeakingResultClose' : 'gamesSpeakingStackNoMatch')),
            { state: cleared ? 'playback' : 'idle' });
        return {cleared, right};
    }

    function processSpeakingStackAttempt(ctx, blob, windowCapture) {
        const run = ctx.run;
        const state = speakingState(ctx);
        if (!run || run.paused || run.ended || (!blob && !windowCapture) || !state) {
            return;
        }

        if (!run.hasStartedFirstTranscriptionAttempt) {
            run.hasStartedFirstTranscriptionAttempt = true;
            syncSpeakingStackCardSpeeds(ctx, run);
        }

        const processingStartedAt = currentTimestamp();
        const transcribeStartedAt = processingStartedAt;
        run.lastCorrectAudioDurationMs = 0;
        if (state.speechDetected) {
            run.lastRecordingDurationMs = Math.max(
                0,
                processingStartedAt - Math.max(0, Number(state.speechStartedAt) || processingStartedAt)
            );
        }
        if (!state.speechDetected) {
            windowCapture?.capture.stop();
            state.windowCapture = null;
            if (run.visibleTargetSince !== null && !ctx.feedbackPlaying) {
                updateSpeakingStackPace(ctx, run, false);
            }
            setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackTooQuiet')));
            queueSpeakingStackCaptureRestart(ctx, getSpeakingStackFeedbackHoldMs(ctx));
            return;
        }

        const attempt = {};
        const activeCards = new Map(getSpeakingStackActiveCards(run).map(function (card) {
            return [toInt(card.word.id), card];
        }));
        state.transcribing = attempt;
        const quickResponse = state.stackQuickResponse;
        let holdFeedback = false;
        let quickRight = false;
        const isCurrentAttempt = function () {
            return ctx.run === run && !run.ended && !run.paused && state.transcribing === attempt;
        };
        const applyResult = function (result, transcript) {
            if (!isCurrentAttempt()) {
                return;
            }
            const outcome = handleSpeakingStackMatches(ctx, run, activeCards, result, transcript);
            holdFeedback = !outcome.cleared;
            quickRight = outcome.right > 0 && quickResponse === true;
            // Keep the recorder and end-of-round checks waiting through the pronunciation clips.
            if (outcome.cleared > 0) {
                return waitForFeedbackQueue(ctx);
            }
        };
        const finishAttempt = function () {
            if (windowCapture && state.windowCapture === windowCapture) {
                windowCapture.capture.stop();
                state.windowCapture = null;
            }
            if (!isCurrentAttempt()) {
                return;
            }
            const completedAt = currentTimestamp();
            const restartDelayMs = holdFeedback ? getSpeakingStackFeedbackHoldMs(ctx) : 120;
            if (quickResponse !== null) {
                updateSpeakingStackPace(ctx, run, quickRight);
            }
            run.lastSpeechAt = completedAt;
            run.spawnHoldUntil = Math.max(
                Number(run.spawnHoldUntil) || 0,
                completedAt + getSpeakingStackThinkPaddingMs(ctx, run)
            );
            state.transcribing = false;
            queueSpeakingStackCaptureRestart(ctx, restartDelayMs);
        };
        const stackProcessingLabel = isAudioMatcherProvider(run.provider)
            ? String(gameText(ctx, 'gamesSpeakingStackMatching'))
            : String(gameText(ctx, 'gamesSpeakingStackProcessing'));
        setSpeakingStatus(ctx, stackProcessingLabel, { state: 'processing' });
        if (isAudioMatcherProvider(run.provider)) {
            const candidateWords = Array.from(activeCards.values(), function (card) {
                return card.word;
            });

            scoreSpeakingAudioMatcher(ctx, run, blob, candidateWords).then(function (result) {
                if (!isCurrentAttempt()) {
                    return;
                }
                run.lastTranscribeDurationMs = Math.max(0, currentTimestamp() - transcribeStartedAt);
                return applyResult(result, String(result && result.transcript_text || ''));
            }).catch(function (error) {
                if (!isCurrentAttempt()) {
                    return;
                }
                holdFeedback = true;
                run.lastTranscribeDurationMs = Math.max(0, currentTimestamp() - transcribeStartedAt);
                setSpeakingStatus(
                    ctx,
                    resolveSpeakingMatcherErrorMessage(
                        ctx,
                        error,
                        String(gameText(ctx, 'gamesSpeakingStackMicError') || gameText(ctx, 'gamesSpeakingSttError'))
                    ),
                    { state: 'error' }
                );
            }).finally(finishAttempt);
            return;
        }

        const readTranscript = windowCapture
            ? () => windowCapture.accepted ? windowCapture.accepted.transcript : windowCapture.capture.finish()
            : () => transcribeSpeakingBlob(ctx, run, blob);
        Promise.resolve().then(readTranscript).then(async function (transcript) {
            if (!isCurrentAttempt()) {
                return null;
            }
            run.lastTranscribeDurationMs = Math.max(0, currentTimestamp() - transcribeStartedAt);

            const transcriptText = String(transcript || '').trim();
            if (!transcriptText && !windowCapture) {
                throw new Error(String(gameText(ctx, 'gamesSpeakingStackTooQuiet')));
            }
            const result = windowCapture?.accepted?.result
                || (transcriptText && await scoreSpeakingStackTranscript(ctx, run, transcriptText, activeCards));
            const best = windowCapture?.best;
            // A longer burst can run past the last window. Retain stronger exact evidence read earlier.
            return best && best.rights > countSpeakingStackRights(result)
                ? applyResult(best.result, best.transcript)
                : applyResult(result, transcriptText);
        }).catch(function (error) {
            if (!isCurrentAttempt()) {
                return;
            }
            if (windowCapture) run.rollingCaptureUnavailable = true;
            holdFeedback = true;
            run.lastTranscribeDurationMs = Math.max(0, currentTimestamp() - transcribeStartedAt);
            setSpeakingStatus(ctx, resolveSpeakingServiceErrorMessage(ctx, error, 'gamesSpeakingSttError'), { state: 'error' });
        }).finally(finishAttempt);
    }

    function processSpeakingAttempt(ctx, blob) {
        const run = ctx.run;
        const state = speakingState(ctx);
        if (!run || !run.prompt || !blob || !state) {
            if (run && isSpeakingStackRun(ctx, run) && blob && state) {
                processSpeakingStackAttempt(ctx, blob);
            }
            return;
        }
        if (isSpeakingStackRun(ctx, run)) {
            processSpeakingStackAttempt(ctx, blob);
            return;
        }
        if (run.paused || run.ended) return;
        resetSpeakingMeter(ctx);
        if (!state.speechDetected) {
            setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingTooQuiet')), { state: 'error' });
            setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingRetry')), false, 'retry');
            return;
        }

        const prompt = run.prompt;
        const attempt = {};
        const isCurrentAttempt = () => ctx.run === run && run.prompt === prompt && !run.ended && !run.paused
            && state.practiceAttempt === attempt;
        state.practiceAttempt = attempt;
        state.transcribing = attempt;
        const matchesAudio = isAudioMatcherProvider(run.provider);
        const speakingProcessingLabel = matchesAudio
            ? String(gameText(ctx, 'gamesSpeakingMatching'))
            : String(gameText(ctx, 'gamesSpeakingProcessing'));
        setSpeakingStatus(ctx, speakingProcessingLabel);
        setSpeakingRecordButton(ctx, speakingProcessingLabel, true, 'processing');
        setSpeakingAttemptAudioSource(ctx, blob);

        Promise.resolve().then(function () {
            if (!isCurrentAttempt()) {
                return;
            }
            if (matchesAudio) {
                const candidates = buildMatcherPracticeCandidatePool(run, prompt.target, {
                    limit: MATCHER_COMPETITION_DISTRACTOR_LIMIT
                });
                return scoreSpeakingAudioMatcher(ctx, run, blob, candidates, {
                    expectedWordId: toInt(prompt.target?.id)
                }).then(result => ({ result, transcript: String(result?.transcript_text || '') }));
            }
            return transcribeSpeakingBlob(ctx, run, blob).then(function (transcript) {
                if (!isCurrentAttempt()) {
                    return;
                }
                if (!String(transcript || '').trim()) {
                    throw new Error(String(gameText(ctx, 'gamesSpeakingTooQuiet')));
                }
                return scoreSpeakingTranscript(ctx, run, transcript).then(result => ({ result, transcript }));
            });
        }).then(function (answer) {
            if (answer && isCurrentAttempt()) {
                handleSpeakingScoredAttempt(ctx, answer.result, answer.transcript, isCurrentAttempt);
            }
        }).catch(function (error) {
            if (!isCurrentAttempt()) {
                return;
            }
            const message = matchesAudio
                ? resolveSpeakingMatcherErrorMessage(ctx, error, String(gameText(ctx, 'gamesSpeakingSttError')))
                : resolveSpeakingServiceErrorMessage(ctx, error, 'gamesSpeakingSttError');
            setSpeakingStatus(ctx, message, { state: 'error' });
            setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingRetry')), false, 'retry');
        }).finally(function () {
            if (state.transcribing === attempt) {
                state.transcribing = false;
            }
        });
    }

    function startSpeakingPracticeCapture(ctx) {
        const run = ctx.run;
        const prompt = run?.prompt;
        if (!prompt || prompt.visualPending || run.ended || run.paused) {
            return;
        }
        startSpeakingCapture(ctx).catch(function (error) {
            if (ctx.run !== run || run.prompt !== prompt || run.ended || run.paused) {
                return;
            }
            setSpeakingStatus(ctx, resolveSpeakingMicErrorMessage(ctx, error, 'gamesSpeakingMicError'), { state: 'error' });
            setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingRetry')), false, 'retry');
        });
    }

    function queueSpeakingPromptAutoStart(ctx) {
        const run = ctx.run;
        const prompt = run?.prompt;
        const state = speakingState(ctx);
        if (!prompt || !state) {
            return;
        }
        clearSpeakingAutoStart(ctx);
        state.autoStartTimer = root.setTimeout(function () {
            state.autoStartTimer = 0;
            if (ctx.run === run && run.prompt === prompt) {
                startSpeakingPracticeCapture(ctx);
            }
        }, Math.max(0, toInt(ctx.speakingPractice && ctx.speakingPractice.autoStartDelayMs) || 280));
    }

    function advanceSpeakingPrompt(ctx, options) {
        const opts = (options && typeof options === 'object') ? options : {};
        const run = ctx.run;
        if (!run || run.ended || (opts.retryCurrent && !run.prompt)) {
            return;
        }

        cancelSpeakingCapture(ctx);
        stopFeedbackAudio(ctx);
        resetSpeakingResultUi(ctx);
        setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingReady')));
        setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingStartButton')), true, 'idle');

        if (!opts.retryCurrent) {
            if (run.prompt && run.prompt.target) {
                run.promptsResolved += 1;
            }
            setSpeakingRoundProgress(ctx, run);
            const nextWord = run.promptDeck.shift();
            if (!nextWord) {
                endSpeakingRun(ctx);
                return;
            }
            run.prompt = {
                target: nextWord,
                promptId: toInt(run.promptIdCounter) + 1,
                recordingType: 'isolation',
                audioUrl: String(nextWord && nextWord.speaking_best_correct_audio_url || ''),
                gameSlug: SPEAKING_PRACTICE_GAME_SLUG,
                hadWrongBefore: false,
                exposureTracked: false
            };
            run.promptIdCounter = run.prompt.promptId;
            rememberRecentSpeakingLaunch(speakingState(ctx), toInt(run.prompt.target && run.prompt.target.id));
            queueExposureOnce(ctx, run.prompt, {
                event_source: 'speaking_practice',
                speaking_target_field: String(run.targetField || '')
            });
        }

        const prompt = run.prompt;
        prompt.visualPending = true;
        renderSpeakingPrompt(ctx, prompt, function (hasImage) {
            prompt.visualPending = false;
            setSpeakingStatus(ctx, String(gameText(ctx, hasImage ? 'gamesSpeakingPromptImage' : 'gamesSpeakingPromptText')));
            setSpeakingRecordButton(ctx, String(gameText(ctx, 'gamesSpeakingStartButton')), false, 'idle');
            if (opts.retryCurrent) {
                startSpeakingPracticeCapture(ctx);
            } else {
                queueSpeakingPromptAutoStart(ctx);
            }
        });
    }

    function endSpeakingRun(ctx) {
        const run = ctx.run;
        if (!run) {
            return;
        }
        run.ended = true;
        teardownSpeaking(ctx);
        flushProgress(ctx);
        showOverlay(
            ctx,
            String(gameText(ctx, 'gamesSpeakingDoneTitle')),
            formatMessage(gameText(ctx, 'gamesSpeakingDoneSummary'), [
                toInt(run.summary.right),
                toInt(run.summary.close),
                toInt(run.summary.wrong)
            ]),
            {
                mode: 'game-over',
                primaryLabel: String(gameText(ctx, 'gamesNewGame'))
            }
        );
    }

    function startSpeakingStackRun(ctx, entry) {
        const keepModalOpen = isRunModalVisible(ctx);
        const selectedWords = selectRoundWords(entry, getEntryRoundGoalCount(ctx, entry));
        const shuffledWords = shuffle(selectedWords).sort(byGamePriority);
        const launchedAt = currentTimestamp();
        const speakingStackConfig = getGameConfig(ctx, SPEAKING_STACK_GAME_SLUG) || {};
        const initialSpawnCount = Math.max(1, toInt(speakingStackConfig.initialSpawnCount) || 3);

        resetGamesSurface(ctx, {
            keepModalOpen: keepModalOpen
        });
        ctx.activeGameSlug = SPEAKING_STACK_GAME_SLUG;
        updateStageGameUi(ctx, entry);
        hideOverlay(ctx);
        ctx.$stage.prop('hidden', false);
        setRunModalOpen(ctx, true);
        activateGameInteractionGuard();

        ctx.run = {
            slug: SPEAKING_STACK_GAME_SLUG,
            words: shuffledWords.slice(),
            wordQueue: shuffledWords.slice(),
            totalWordCount: shuffledWords.length,
            clearedCount: 0,
            quickRightCount: 0,
            visibleTargetSince: null,
            spokenCorrectCount: 0,
            blastCharges: 0,
            blastTargeting: false,
            blastPlayback: null,
            spawnedWordCount: 0,
            hasRefilledClearedStack: false,
            promptDeck: [],
            prompt: null,
            cards: [],
            bullets: [],
            explosions: [],
            decorativeBubbles: [],
            controls: {
                left: false,
                right: false,
                fire: false
            },
            coins: 0,
            lives: 1,
            promptsResolved: 0,
            lastFireAt: 0,
            lastFrameAt: 0,
            shipX: 0,
            shipY: 0,
            width: 720,
            height: 960,
            dpr: 1,
            metrics: null,
            stars: [],
            cardCount: Math.max(3, toInt(speakingStackConfig.cardCount)),
            cardSpeed: Math.max(80, toInt((getGameConfig(ctx, SPEAKING_STACK_GAME_SLUG) || {}).fallSpeed) || 176),
            promptIdCounter: 0,
            promptTimer: 0,
            promptTimerReadyAt: 0,
            promptTimerRemainingMs: 0,
            decorativeBubbleIdCounter: 0,
            speedRampTurns: 0,
            speedRampStartFactor: 1,
            useSameCategoryDistractorsNext: false,
            awaitingPrompt: false,
            nextPreparedPrompt: null,
            nextPromptPromise: null,
            inactiveRounds: 0,
            lastResolvedPromptHadUserActivity: false,
            resumeAction: '',
            pauseReason: '',
            paused: false,
            ended: false,
            rafId: 0,
            provider: String(entry.provider || ''),
            localEndpoint: String(entry.local_endpoint || ''),
            embeddedModel: ((entry.embedded_model && typeof entry.embedded_model === 'object')
                ? $.extend({}, entry.embedded_model)
                : ((entry.offline_stt && typeof entry.offline_stt === 'object') ? $.extend({}, entry.offline_stt) : null)),
            targetField: String(entry.target_field || ''),
            initialSpawnCount: initialSpawnCount,
            lastSpeechAt: launchedAt,
            lastSpawnedAt: 0,
            lastRecordingDurationMs: 0,
            lastTranscribeDurationMs: 0,
            lastCorrectAudioDurationMs: 0,
            pendingReferenceAudio: new Set(),
            finalSpawnedAt: 0,
            allWordsQueued: false,
            nextSpawnAt: launchedAt,
            spawnHoldUntil: launchedAt,
            hasStartedFirstTranscriptionAttempt: false,
            lastPlacementX: null
        };

        syncCanvasSize(ctx);
        ctx.run.shipX = ctx.run.width / 2;
        ctx.run.shipY = ctx.run.metrics.shipY;
        ctx.run.stars = createStageStars(ctx.run);
        for (let spawnIndex = 0; spawnIndex < initialSpawnCount; spawnIndex += 1) {
            if (ctx.run.allWordsQueued) {
                break;
            }
            spawnSpeakingStackCard(ctx, ctx.run, launchedAt);
        }
        scheduleNextSpeakingStackSpawn(ctx, ctx.run, launchedAt, {
            initial: true
        });
        updateHud(ctx);
        updatePauseUi(ctx);
        setTrackerContext(ctx);
        setSpeakingStackProgressFromRun(ctx, ctx.run);
        setSpeakingStatus(ctx, String(gameText(ctx, 'gamesSpeakingStackReady')));
        setSpeakingStackHeard(ctx, '');
        scrollStageIntoView(ctx);
        syncSpeakingStackWakeLock(ctx);
        queueSpeakingStackCaptureRestart(ctx, 40);
        requestRunFrame(ctx, ctx.run);
    }

    function startSpeakingRun(ctx, entry) {
        const keepModalOpen = isRunModalVisible(ctx);
        const speaking = speakingState(ctx);
        const selectedWords = selectRoundWords(entry, getEntryRoundGoalCount(ctx, entry));
        const shuffledWords = shuffle(selectedWords.slice());
        const promptDeck = buildSpeakingPromptDeck(shuffledWords, speaking && speaking.recentLaunchWordIds);
        resetGamesSurface(ctx, {
            keepModalOpen: keepModalOpen
        });
        ctx.activeGameSlug = SPEAKING_PRACTICE_GAME_SLUG;
        updateStageGameUi(ctx, entry);
        hideOverlay(ctx);
        ctx.$stage.prop('hidden', false);
        setRunModalOpen(ctx, true);
        activateGameInteractionGuard();
        ctx.run = {
            slug: SPEAKING_PRACTICE_GAME_SLUG,
            words: shuffledWords.slice(),
            promptDeck: promptDeck,
            prompt: null,
            cards: [],
            bullets: [],
            explosions: [],
            decorativeBubbles: [],
            controls: {
                left: false,
                right: false,
                fire: false
            },
            promptIdCounter: 0,
            promptsResolved: 0,
            coins: 0,
            lives: 1,
            paused: false,
            ended: false,
            provider: String(entry.provider || ''),
            localEndpoint: String(entry.local_endpoint || ''),
            embeddedModel: ((entry.embedded_model && typeof entry.embedded_model === 'object')
                ? $.extend({}, entry.embedded_model)
                : ((entry.offline_stt && typeof entry.offline_stt === 'object') ? $.extend({}, entry.offline_stt) : null)),
            targetField: String(entry.target_field || ''),
            summary: {
                right: 0,
                close: 0,
                wrong: 0
            }
        };
        scrollStageIntoView(ctx);
        advanceSpeakingPrompt(ctx);
    }

    function bindLifecycle(ctx) {
        if (ctx.boundLifecycle) {
            return;
        }

        let interruptedWindowRun = null;
        const suspendSpeakingWindow = function () {
            const run = ctx.run;
            if (run && run !== interruptedWindowRun && !run.paused && !run.ended && !run.rollingCaptureUnavailable
                && isSpeakingStackRun(ctx, run)
                && typeof getSpeakingAttemptBridge(ctx, run)?.startSpeakingWindowCapture === 'function') {
                interruptedWindowRun = run;
                teardownSpeaking(ctx);
            }
        };
        const resumeSpeakingWindow = function () {
            const run = interruptedWindowRun;
            if (!run || ctx.pageHidden || root.document?.visibilityState === 'hidden') return;
            interruptedWindowRun = null;
            if (ctx.run === run && !run.ended && !run.paused) {
                waitForFeedbackQueue(ctx).then(function () {
                    if (ctx.run === run && !ctx.pageHidden && root.document?.visibilityState !== 'hidden') {
                        queueSpeakingStackCaptureRestart(ctx, 120);
                    }
                });
            }
        };

        const resumePreparedPrompt = function () {
            if (ctx.run?.readyWhenVisible && !ctx.run.paused && !ctx.pageHidden
                && root.document?.visibilityState !== 'hidden') startNextPrompt(ctx);
        };

        ctx.onVisibilityChange = function () {
            syncSpeakingStackWakeLock(ctx);
            if (root.document && root.document.visibilityState === 'hidden') {
                suspendSpeakingWindow();
                flushProgress(ctx);
            } else {
                resumePreparedPrompt();
                resumeSpeakingWindow();
            }
        };
        ctx.onPopState = function () {
            if (gameInteractionGuard.suppressNextPopstate) {
                clearGamePopstateSuppression();
                return;
            }

            if (!isGameGuardActive(ctx)) {
                gameInteractionGuard.historyActive = false;
                return;
            }

            if (ctx.preReader) {
                pushGameHistoryState();
                return;
            }

            showCatalog(ctx, { historyAlreadyHandled: true });
        };
        ctx.onPageHide = function () {
            ctx.pageHidden = true;
            clearSpeakingStackWakeLock(ctx);
            suspendSpeakingWindow();
            flushProgress(ctx);
        };
        ctx.onPageShow = function () {
            ctx.pageHidden = false;
            syncSpeakingStackWakeLock(ctx);
            resumePreparedPrompt();
            resumeSpeakingWindow();
        };
        ctx.onResize = function () {
            syncCanvasSize(ctx);
        };
        ctx.onKeyDown = function (event) {
            if (event.key === 'Tab' && isRunModalVisible(ctx)) {
                trapRunTab(ctx, event);
                return;
            }
            if (matchesKey(event, ['backspace'], ['backspace']) && isGameGuardActive(ctx) && !event.defaultPrevented) {
                if (isEditableEventTarget(event.target)) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                if (!ctx.preReader) showCatalog(ctx);
                return;
            }

            if (matchesKey(event, ['escape'], ['escape']) && isRunModalVisible(ctx)) {
                event.preventDefault();
                if (cancelSpeakingStackBlastAim(ctx)) {
                    return;
                }
                showCatalog(ctx);
                return;
            }
            if (!ctx.run || ctx.run.paused || ctx.run.ended || ctx.overlayMode || ctx.$stage.prop('hidden')
                || !isSpaceShooterRun(ctx, ctx.run) || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }
            if (matchesKey(event, ['arrowleft', 'a'], ['arrowleft', 'keya'])) {
                event.preventDefault();
                if (!event.repeat) {
                    markRunActivity(ctx);
                }
                setControlState(ctx, 'left', true);
            } else if (matchesKey(event, ['arrowright', 'd'], ['arrowright', 'keyd'])) {
                event.preventDefault();
                if (!event.repeat) {
                    markRunActivity(ctx);
                }
                setControlState(ctx, 'right', true);
            } else if (matchesKey(event, [' ', 'space', 'spacebar'], ['space'])) {
                if (event.target.closest && event.target.closest('button, a[href]')) {
                    return;
                }
                event.preventDefault();
                if (!event.repeat) {
                    markRunActivity(ctx);
                }
                setControlState(ctx, 'fire', true);
            }
        };
        ctx.onKeyUp = function (event) {
            if (!ctx.run || ctx.run.paused || !isSpaceShooterRun(ctx, ctx.run)) {
                return;
            }
            if (matchesKey(event, ['arrowleft', 'a'], ['arrowleft', 'keya'])) {
                setControlState(ctx, 'left', false);
            } else if (matchesKey(event, ['arrowright', 'd'], ['arrowright', 'keyd'])) {
                setControlState(ctx, 'right', false);
            } else if (matchesKey(event, [' ', 'space', 'spacebar'], ['space'])) {
                setControlState(ctx, 'fire', false);
            }
        };
        ctx.onWheel = function (event) {
            if (!isGameGuardActive(ctx) || !event.ctrlKey) {
                return;
            }

            event.preventDefault();
        };
        ctx.onTouchStart = function (event) {
            if (!isGameGuardActive(ctx) || !event.touches || event.touches.length < 2) {
                resetGameGuardPinchDistance();
                return;
            }

            gameInteractionGuard.pinchDistance = getGameGuardTouchDistance(event.touches);
            if (!gameGuardViewportIsZoomed()) {
                event.preventDefault();
            }
        };
        ctx.onTouchMove = function (event) {
            if (!isGameGuardActive(ctx) || !event.touches || event.touches.length < 2) {
                resetGameGuardPinchDistance();
                return;
            }

            const currentDistance = getGameGuardTouchDistance(event.touches);
            const previousDistance = gameInteractionGuard.pinchDistance;
            gameInteractionGuard.pinchDistance = currentDistance;

            if (!gameGuardViewportIsZoomed()) {
                event.preventDefault();
                return;
            }

            if (previousDistance > 0 && currentDistance > (previousDistance + 4)) {
                event.preventDefault();
            }
        };
        ctx.onTouchEnd = function (event) {
            if (!isGameGuardActive(ctx) || !event.touches || event.touches.length < 2) {
                resetGameGuardPinchDistance();
                return;
            }

            gameInteractionGuard.pinchDistance = getGameGuardTouchDistance(event.touches);
        };
        ctx.onGesture = function (event) {
            if (!isGameGuardActive(ctx)) {
                return;
            }

            if (!gameGuardViewportIsZoomed()) {
                event.preventDefault();
                return;
            }

            if (event.type === 'gesturechange' && typeof event.scale === 'number' && isFinite(event.scale) && event.scale >= 1) {
                event.preventDefault();
            }
        };
        ctx.onDoubleClick = function (event) {
            const target = event && event.target;
            if (!isGameGuardActive(ctx) || !target || typeof target.closest !== 'function' || !target.closest('[data-ll-wordset-game-run-modal]')) {
                return;
            }

            event.preventDefault();
        };

        if (root.document && root.document.addEventListener) {
            root.document.addEventListener('visibilitychange', ctx.onVisibilityChange);
            root.document.addEventListener('wheel', ctx.onWheel, { passive: false, capture: true });
            root.document.addEventListener('touchstart', ctx.onTouchStart, { passive: false, capture: true });
            root.document.addEventListener('touchmove', ctx.onTouchMove, { passive: false, capture: true });
            root.document.addEventListener('touchend', ctx.onTouchEnd, true);
            root.document.addEventListener('touchcancel', ctx.onTouchEnd, true);
            root.document.addEventListener('gesturestart', ctx.onGesture, true);
            root.document.addEventListener('gesturechange', ctx.onGesture, true);
            root.document.addEventListener('gestureend', ctx.onGesture, true);
            root.document.addEventListener('dblclick', ctx.onDoubleClick, true);
        }
        if (root.addEventListener) {
            root.addEventListener('popstate', ctx.onPopState);
            root.addEventListener('pagehide', ctx.onPageHide);
            root.addEventListener('pageshow', ctx.onPageShow);
            root.addEventListener('resize', ctx.onResize);
            root.addEventListener('keydown', ctx.onKeyDown);
            root.addEventListener('keyup', ctx.onKeyUp);
        }
        if (typeof root.ResizeObserver === 'function' && ctx.$canvasWrap.length) {
            const board = ctx.$canvasWrap.get(0);
            ctx.bubbleBoardObserver = new root.ResizeObserver(function () {
                const run = ctx.run;
                if (isBubblePopRun(ctx, run) && board.clientWidth && board.clientHeight
                    && (run.width !== board.clientWidth || run.height !== board.clientHeight)) {
                    syncCanvasSize(ctx);
                }
            });
            ctx.bubbleBoardObserver.observe(board);
        }
        ctx.boundLifecycle = true;
    }

    function unbindLifecycle(ctx) {
        if (!ctx || !ctx.boundLifecycle) {
            return;
        }
        if (root.document && root.document.removeEventListener && ctx.onVisibilityChange) {
            root.document.removeEventListener('visibilitychange', ctx.onVisibilityChange);
            if (ctx.onWheel) {
                root.document.removeEventListener('wheel', ctx.onWheel, true);
            }
            if (ctx.onTouchStart) {
                root.document.removeEventListener('touchstart', ctx.onTouchStart, true);
            }
            if (ctx.onTouchMove) {
                root.document.removeEventListener('touchmove', ctx.onTouchMove, true);
            }
            if (ctx.onTouchEnd) {
                root.document.removeEventListener('touchend', ctx.onTouchEnd, true);
                root.document.removeEventListener('touchcancel', ctx.onTouchEnd, true);
            }
            if (ctx.onGesture) {
                root.document.removeEventListener('gesturestart', ctx.onGesture, true);
                root.document.removeEventListener('gesturechange', ctx.onGesture, true);
                root.document.removeEventListener('gestureend', ctx.onGesture, true);
            }
            if (ctx.onDoubleClick) {
                root.document.removeEventListener('dblclick', ctx.onDoubleClick, true);
            }
        }
        if (root.removeEventListener) {
            if (ctx.onPopState) {
                root.removeEventListener('popstate', ctx.onPopState);
            }
            if (ctx.onPageHide) {
                root.removeEventListener('pagehide', ctx.onPageHide);
            }
            if (ctx.onPageShow) {
                root.removeEventListener('pageshow', ctx.onPageShow);
            }
            if (ctx.onResize) {
                root.removeEventListener('resize', ctx.onResize);
            }
            if (ctx.onKeyDown) {
                root.removeEventListener('keydown', ctx.onKeyDown);
            }
            if (ctx.onKeyUp) {
                root.removeEventListener('keyup', ctx.onKeyUp);
            }
        }
        if (ctx.bubbleBoardObserver) {
            ctx.bubbleBoardObserver.disconnect();
            ctx.bubbleBoardObserver = null;
        }
        ctx.boundLifecycle = false;
    }

    function getPrimaryPressStartEvents() {
        if (root.PointerEvent) {
            return 'pointerdown' + MODULE_NS;
        }
        return 'touchstart' + MODULE_NS + ' mousedown' + MODULE_NS;
    }

    function getPrimaryPressReleaseEvents() {
        if (root.PointerEvent) {
            return 'pointerup' + MODULE_NS + ' pointercancel' + MODULE_NS + ' pointerleave' + MODULE_NS;
        }
        return 'mouseup' + MODULE_NS + ' mouseleave' + MODULE_NS + ' touchend' + MODULE_NS + ' touchcancel' + MODULE_NS;
    }

    function getDocumentPressReleaseEvents() {
        if (root.PointerEvent) {
            return 'pointerup' + MODULE_NS + ' pointercancel' + MODULE_NS;
        }
        return 'mouseup' + MODULE_NS + ' touchend' + MODULE_NS + ' touchcancel' + MODULE_NS;
    }

    function shouldIgnoreSyntheticMouseFromTouch(ctx, event, channel) {
        const eventType = String(event && event.type || '');
        if (!ctx || (eventType !== 'touchstart' && eventType !== 'mousedown')) {
            return false;
        }

        if (!ctx.syntheticMouseTouchGuards || typeof ctx.syntheticMouseTouchGuards !== 'object') {
            ctx.syntheticMouseTouchGuards = {};
        }

        const guardKey = String(channel || 'default');
        const guard = ctx.syntheticMouseTouchGuards[guardKey] || { lastTouchAt: 0 };
        ctx.syntheticMouseTouchGuards[guardKey] = guard;

        if (eventType === 'touchstart') {
            guard.lastTouchAt = currentTimestamp();
            return false;
        }

        return guard.lastTouchAt > 0 && (currentTimestamp() - guard.lastTouchAt) < 450;
    }

    function bindDom(ctx) {
        ctx.$page.off(MODULE_NS);
        if (ctx.directPictureGame) {
            for (const slug of CHILD_PICTURE_GAMES) {
                ctx.$page.on('click' + MODULE_NS, '[data-ll-young-' + slug + ']', function () {
                    launchGame(ctx, slug, true);
                });
            }
        }
        ctx.$page.on('change' + MODULE_NS, '[data-ll-game-lesson]', function () {
            // Navigation keeps the choice shareable and starts with fresh launch and replay state.
            const url = new URL(root.location.href);
            url.hash = '';
            url.searchParams.delete('ll_game');
            url.searchParams.delete('ll_demo');
            if (this.value) url.searchParams.set('ll_game_category', this.value);
            else url.searchParams.delete('ll_game_category');
            // Back may restore this document from memory with its old deck.
            this.selectedIndex = Math.max(0, Array.from(this.options).findIndex(option => option.defaultSelected));
            root.location.assign(url.href);
        });
        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-launch]', function (event) {
            event.preventDefault();
            const slug = normalizeGameSlug($(this).closest('[data-ll-wordset-game-card]').attr('data-game-slug') || '');
            const entry = getPreparedCatalogEntry(ctx, slug);
            if (!entry || !entry.launchable) {
                return;
            }
            launchGame(ctx, slug);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-length-option]', function (event) {
            event.preventDefault();
            setSelectedRoundOption(ctx, $(this).attr('data-word-count') || '', true);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-run-dismiss]', function (event) {
            event.preventDefault();
            showCatalog(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-run-dialog]', function (event) {
            if (event.target !== this) {
                return;
            }
            event.preventDefault();
            showCatalog(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-return]', function (event) {
            event.preventDefault();
            showCatalog(ctx, { overlayMode: ctx.overlayMode });
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-replay]', function (event) {
            event.preventDefault();
            if (ctx.overlayMode === 'paused') {
                resumeRun(ctx);
                return;
            }
            if (ctx.overlayMode === 'bubble-batch-error') {
                pruneGamePreloads(ctx);
                showOverlay(ctx, String(gameText(ctx, 'gamesPreparingRun')), '', { mode: 'loading', primaryLabel: '' });
                startNextPrompt(ctx);
                return;
            }
            const replaySlug = normalizeGameSlug(ctx.activeGameSlug || getDefaultCatalogSlug(ctx));
            const entry = getPreparedCatalogEntry(ctx, replaySlug);
            if (!ctx.directPictureGame && (!ctx.levelGame || ctx.levelGame.slug !== replaySlug) && (!entry || !entry.launchable)) {
                return;
            }
            stopRun(ctx, { flush: true });
            launchGame(ctx, replaySlug, ctx.directPictureGame);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-replay-audio]', function (event) {
            event.preventDefault();
            if (ctx.run && isSpeakingPracticeRun(ctx, ctx.run)) {
                playPromptAudio(ctx, {
                    allowAutoReplay: false,
                    ignoreFeedbackQueue: true
                });
                return;
            }
            if (ctx.run && !ctx.run.paused) {
                markRunActivity(ctx);
            }
            playPromptAudio(ctx, {
                allowAutoReplay: false
            });
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-game-pause-toggle]', function (event) {
            event.preventDefault();
            if (!ctx.run) {
                return;
            }
            if (isSpeakingPracticeRun(ctx, ctx.run)) {
                showCatalog(ctx);
                return;
            }
            if (ctx.run.paused) {
                resumeRun(ctx);
                return;
            }
            pauseRun(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-stack-blast]', function () {
            toggleSpeakingStackBlast(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-stack-blast-target]', function () {
            useSpeakingStackBlast(ctx, toInt(this.getAttribute('data-ll-wordset-speaking-stack-blast-target')));
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-record]', function (event) {
            event.preventDefault();
            if (!ctx.run || !isSpeakingPracticeRun(ctx, ctx.run) || ctx.run.ended) {
                return;
            }
            startSpeakingPracticeCapture(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-retry]', function (event) {
            event.preventDefault();
            if (!ctx.run || !isSpeakingPracticeRun(ctx, ctx.run) || ctx.run.ended) {
                return;
            }
            advanceSpeakingPrompt(ctx, {
                retryCurrent: true
            });
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-next]', function (event) {
            event.preventDefault();
            if (!ctx.run || !isSpeakingPracticeRun(ctx, ctx.run) || ctx.run.ended) {
                return;
            }
            advanceSpeakingPrompt(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-play-attempt]', function (event) {
            event.preventDefault();
            playSpeakingAttemptAudio(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-speaking-play-correct]', function (event) {
            event.preventDefault();
            playSpeakingCorrectAudio(ctx);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-lineup-move]', function (event) {
            event.preventDefault();
            if (!ctx.run || !isLineupRun(ctx, ctx.run) || ctx.run.ended || ctx.run.sequenceLocked) {
                return;
            }
            const direction = String($(this).attr('data-ll-wordset-lineup-move') || '');
            const index = toInt($(this).closest('[data-ll-wordset-lineup-card]').attr('data-lineup-index')) - 1;
            if (moveLineupCard(ctx, index, direction)) {
                markRunActivity(ctx);
            }
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-lineup-audio]', function (event) {
            event.preventDefault();
            const $button = $(this);
            if (!$button.length || !ctx.run || !isLineupRun(ctx, ctx.run) || ctx.run.ended || $button.prop('disabled')) {
                return;
            }
            const word = getLineupCardWordForButton(ctx, $button);
            if (!word) {
                return;
            }
            markRunActivity(ctx);
            playLineupCardAudio(ctx, word, $button);
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-lineup-check]', function (event) {
            event.preventDefault();
            if (!ctx.run || ctx.run.ended) {
                return;
            }
            if (isLineupRun(ctx, ctx.run)) {
                if (ctx.run.sequenceLocked) {
                    return;
                }
                markRunActivity(ctx);
                checkLineupSequence(ctx);
                return;
            }
            if (isUnscrambleRun(ctx, ctx.run) && skipUnscrambleWord(ctx)) {
                markRunActivity(ctx);
            }
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-lineup-next]', function (event) {
            event.preventDefault();
            if (!ctx.run || ctx.run.ended || !ctx.run.sequenceLocked) {
                return;
            }
            if (isLineupRun(ctx, ctx.run)) {
                advanceLineupSequence(ctx);
                return;
            }
            if (isUnscrambleRun(ctx, ctx.run)) {
                advanceUnscrambleWord(ctx);
            }
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-lineup-shuffle]', function (event) {
            event.preventDefault();
            if (!ctx.run || ctx.run.ended || ctx.run.sequenceLocked) {
                return;
            }
            const shuffled = isLineupRun(ctx, ctx.run)
                ? shuffleLineupCards(ctx)
                : (isUnscrambleRun(ctx, ctx.run) ? shuffleUnscrambleTiles(ctx) : false);
            if (shuffled) {
                markRunActivity(ctx);
            }
        });

        ctx.$page.on('click' + MODULE_NS, '[data-ll-wordset-unscramble-skip]', function (event) {
            event.preventDefault();
            if (!ctx.run || !isUnscrambleRun(ctx, ctx.run) || ctx.run.ended || ctx.run.sequenceLocked) {
                return;
            }
            if (skipUnscrambleWord(ctx)) {
                markRunActivity(ctx);
            }
        });

        ctx.$page.on('keydown' + MODULE_NS, UNSCRAMBLE_TILE_SELECTOR, function (event) {
            if (!ctx.run || !isUnscrambleRun(ctx, ctx.run) || ctx.run.ended || ctx.run.sequenceLocked || ctx.unscrambleDrag) {
                return;
            }

            const direction = getUnscrambleKeyboardMoveDirection(
                ctx.run.currentWord ? ctx.run.currentWord.unscramble_direction : 'ltr',
                event
            );
            if (!direction) {
                return;
            }

            const index = toInt($(this).attr('data-lineup-index')) - 1;
            const unitId = toInt($(this).attr('data-unit-id'));
            event.preventDefault();
            event.stopPropagation();

            if (moveUnscrambleTile(ctx, index, direction)) {
                markRunActivity(ctx);
                focusUnscrambleTile(ctx, unitId);
            }
        });

        const pointerControls = getPrimaryPressStartEvents();
        const pointerRelease = getPrimaryPressReleaseEvents();
        const documentPointerRelease = getDocumentPressReleaseEvents();
        const dragMoveEvents = root.PointerEvent
            ? 'pointermove' + UNSCRAMBLE_DRAG_NS
            : 'mousemove' + UNSCRAMBLE_DRAG_NS + ' touchmove' + UNSCRAMBLE_DRAG_NS;
        const dragEndEvents = root.PointerEvent
            ? 'pointerup' + UNSCRAMBLE_DRAG_NS + ' pointercancel' + UNSCRAMBLE_DRAG_NS
            : 'mouseup' + UNSCRAMBLE_DRAG_NS + ' touchend' + UNSCRAMBLE_DRAG_NS + ' touchcancel' + UNSCRAMBLE_DRAG_NS;

        ctx.$page.on(pointerControls, UNSCRAMBLE_TILE_SELECTOR, function (event) {
            if (!ctx.run || !isUnscrambleRun(ctx, ctx.run) || ctx.run.ended || ctx.run.sequenceLocked) {
                return;
            }
            startUnscrambleTileDrag(ctx, event.originalEvent || event, this);
        });

        ctx.$page.on('keydown' + MODULE_NS + ' keyup' + MODULE_NS + ' focusout' + MODULE_NS, '[data-ll-wordset-game-control]', function (event) {
            if (event.type !== 'focusout' && (event.key !== ' ' && event.key !== 'Enter')) {
                return;
            }
            if (event.type !== 'focusout') {
                event.preventDefault();
            }
            const pressed = event.type === 'keydown';
            if (pressed && !event.repeat) {
                markRunActivity(ctx);
            }
            setControlState(ctx, this.getAttribute('data-ll-wordset-game-control'), pressed);
        });

        ctx.$page.on(pointerControls, '[data-ll-wordset-game-control]', function (event) {
            event.preventDefault();
            if (shouldIgnoreSyntheticMouseFromTouch(ctx, event, 'control')) {
                return;
            }
            if (!ctx.run || ctx.run.paused) {
                return;
            }
            markRunActivity(ctx);
            const control = String($(this).attr('data-ll-wordset-game-control') || '');
            setControlState(ctx, control, true);
        });
        ctx.$page.on(pointerRelease, '[data-ll-wordset-game-control]', function (event) {
            event.preventDefault();
            if (!ctx.run || ctx.run.paused) {
                return;
            }
            const control = String($(this).attr('data-ll-wordset-game-control') || '');
            setControlState(ctx, control, false);
        });

        // Listen on the board itself. Some touch browsers expose PointerEvent
        // but only deliver touchstart or a click to the game.
        const canvasPress = pointerControls + (root.PointerEvent ? ' touchstart' + MODULE_NS : '') + ' click' + MODULE_NS;
        ctx.$canvas.off(MODULE_NS).on(canvasPress, function (event) {
            handleCanvasPress(ctx, event);
        });

        $(root.document).off(documentPointerRelease).on(
            documentPointerRelease,
            function () {
                if (!ctx.run) {
                    return;
                }
                setControlState(ctx, 'left', false);
                setControlState(ctx, 'right', false);
                setControlState(ctx, 'fire', false);
            }
        );

        $(root.document).off(UNSCRAMBLE_DRAG_NS);
        $(root.document).on(dragMoveEvents, function (event) {
            updateUnscrambleTileDrag(ctx, event.originalEvent || event);
        });
        $(root.document).on(dragEndEvents, function (event) {
            finishUnscrambleTileDrag(ctx, event.originalEvent || event);
        });
    }

    function buildGameConfig(rawConfig, defaults) {
        const cfg = (rawConfig && typeof rawConfig === 'object') ? rawConfig : {};
        const fallback = (defaults && typeof defaults === 'object') ? defaults : {};
        return {
            slug: normalizeGameSlug(cfg.slug || fallback.slug),
            lives: Math.max(1, toInt(cfg.lives) || toInt(fallback.lives) || 3),
            cardCount: Math.max(2, toInt(cfg.cardCount) || toInt(fallback.cardCount) || 4),
            maxLoadedWords: Math.max(5, toInt(cfg.maxLoadedWords) || toInt(fallback.maxLoadedWords) || 60),
            fireIntervalMs: Math.max(0, toInt(cfg.fireIntervalMs) || toInt(fallback.fireIntervalMs)),
            introRampTurns: Math.max(1, toInt(cfg.introRampTurns) || toInt(fallback.introRampTurns) || 10),
            introRampStartFactor: clamp(Number(cfg.introRampStartFactor) || Number(fallback.introRampStartFactor) || 0.5, 0.25, 0.95),
            audioSafeLineRatio: clamp(Number(cfg.audioSafeLineRatio) || Number(fallback.audioSafeLineRatio) || 0.6, 0.2, 0.8),
            audioSafeLineBufferMs: Math.max(0, toInt(cfg.audioSafeLineBufferMs) || toInt(fallback.audioSafeLineBufferMs) || 180),
            correctCoinReward: Math.max(1, toInt(cfg.correctCoinReward) || toInt(fallback.correctCoinReward) || 1),
            wrongHitCoinPenalty: Math.max(0, toInt(cfg.wrongHitCoinPenalty) || toInt(fallback.wrongHitCoinPenalty)),
            wrongHitLifePenalty: Math.max(1, toInt(cfg.wrongHitLifePenalty) || toInt(fallback.wrongHitLifePenalty) || 1),
            timeoutCoinPenalty: Math.max(0, toInt(cfg.timeoutCoinPenalty) || toInt(fallback.timeoutCoinPenalty) || 1),
            timeoutLifePenalty: Math.max(0, toInt(cfg.timeoutLifePenalty) || toInt(fallback.timeoutLifePenalty) || 1),
            assetPreloadTimeoutMs: Math.max(1500, toInt(cfg.assetPreloadTimeoutMs) || toInt(fallback.assetPreloadTimeoutMs) || ASSET_PRELOAD_TIMEOUT_MS),
            cardEntryRevealMs: Math.max(220, toInt(cfg.cardEntryRevealMs) || toInt(fallback.cardEntryRevealMs) || 560),
            promptAutoReplayGapMs: Math.max(220, toInt(cfg.promptAutoReplayGapMs) || toInt(fallback.promptAutoReplayGapMs) || 420),
            promptAudioVolume: clamp(Number(cfg.promptAudioVolume) || Number(fallback.promptAudioVolume) || 1, 0.05, 1),
            correctHitVolume: clamp(Number(cfg.correctHitVolume) || Number(fallback.correctHitVolume) || 0.28, 0.05, 1),
            wrongHitVolume: clamp(Number(cfg.wrongHitVolume) || Number(fallback.wrongHitVolume) || 0.2, 0.05, 1),
            correctHitAudioSources: normalizeUrlList(cfg.correctHitAudioSources || cfg.correctHitAudioUrl || fallback.correctHitAudioSources || fallback.correctHitAudioUrl),
            wrongHitAudioSources: normalizeUrlList(cfg.wrongHitAudioSources || cfg.wrongHitAudioUrl || fallback.wrongHitAudioSources || fallback.wrongHitAudioUrl)
        };
    }

    function createContext(rootEl, cfg) {
        const $page = $(rootEl);
        const $gamesRoot = $page.find('[data-ll-wordset-games-root]').first();
        if (!$gamesRoot.length) {
            return null;
        }

        const gamesCfg = (cfg.games && typeof cfg.games === 'object') ? cfg.games : {};
        const configuredRoundOptions = normalizeRoundOptionList(gamesCfg.roundOptions, gamesCfg.defaultRoundOption || 50);
        const defaultRoundOption = normalizeRoundOptionValue(gamesCfg.defaultRoundOption || 50) || '50';
        const storedRoundOption = readStoredRoundOption({
            wordsetId: toInt(cfg.wordsetId)
        });
        const selectedRoundOption = configuredRoundOptions.indexOf(storedRoundOption) !== -1
            ? storedRoundOption
            : (configuredRoundOptions.indexOf(defaultRoundOption) !== -1 ? defaultRoundOption : configuredRoundOptions[0]);
        const spaceShooter = (gamesCfg.spaceShooter && typeof gamesCfg.spaceShooter === 'object')
            ? gamesCfg.spaceShooter
            : {};
        const bubblePop = (gamesCfg.bubblePop && typeof gamesCfg.bubblePop === 'object')
            ? gamesCfg.bubblePop
            : {};
        const unscramble = (gamesCfg.unscramble && typeof gamesCfg.unscramble === 'object')
            ? gamesCfg.unscramble
            : {};
        const lineUp = (gamesCfg.lineUp && typeof gamesCfg.lineUp === 'object')
            ? gamesCfg.lineUp
            : {};
        const speakingPractice = (gamesCfg.speakingPractice && typeof gamesCfg.speakingPractice === 'object')
            ? gamesCfg.speakingPractice
            : {};
        const speakingStack = (gamesCfg.speakingStack && typeof gamesCfg.speakingStack === 'object')
            ? gamesCfg.speakingStack
            : {};
        const speakingStackFallSpeed = Math.max(80, toInt(speakingStack.fallSpeed) || 176);
        const speakingStackPreFirstAttemptFallSpeed = Math.min(
            speakingStackFallSpeed,
            Math.max(28, toInt(speakingStack.preFirstAttemptFallSpeed) || 64)
        );
        const runtimeMode = String(cfg.runtimeMode || gamesCfg.runtimeMode || '').trim().toLowerCase();
        const offlineMode = runtimeMode === 'offline';
        const directPictureGame = $gamesRoot.is('[data-ll-young-game-run]');
        const staticCatalog = resolveStaticCatalog(gamesCfg, offlineMode);
        ensureCatalogCardsExist($gamesRoot, gamesCfg, {
            icons: gamesCfg.icons,
            previewImages: gamesCfg.previewImages,
            previewAnimations: gamesCfg.previewAnimations,
            statusText: (cfg.isLoggedIn || cfg.publicGamesNonce || offlineMode)
                ? String((gameTextFromConfig(cfg, 'gamesLoading')))
                : String((gameTextFromConfig(cfg, 'gamesLoginRequired'))),
            buttonText: (cfg.isLoggedIn || cfg.publicGamesNonce || offlineMode)
                ? String((gameTextFromConfig(cfg, 'gamesPlay')))
                : String((gameTextFromConfig(cfg, 'gamesLocked'))),
            countLabel: String((gameTextFromConfig(cfg, 'gamesEligibleWords')))
        });
        const catalogCards = {};
        const catalogOrder = [];
        const $allCards = $gamesRoot.find('[data-ll-wordset-game-card]');
        $allCards.each(function () {
            const $card = $(this);
            const slug = normalizeGameSlug($card.attr('data-game-slug') || '');
            if (!slug || catalogCards[slug]) {
                return;
            }
            catalogOrder.push(slug);
            catalogCards[slug] = readCatalogCard($card, slug);
        });
        const defaultCatalogSlug = catalogCards[DEFAULT_GAME_SLUG]
            ? DEFAULT_GAME_SLUG
            : (catalogOrder[0] || DEFAULT_GAME_SLUG);
        const defaultCard = catalogCards[defaultCatalogSlug] || null;
        const $canvas = $gamesRoot.find('[data-ll-wordset-game-canvas]').first();
        const gameConfigs = {};
        gameConfigs[DEFAULT_GAME_SLUG] = buildGameConfig(spaceShooter, {
            slug: DEFAULT_GAME_SLUG,
            lives: 3,
            cardCount: 4,
            maxLoadedWords: 60,
            fireIntervalMs: 165,
            introRampTurns: 10,
            introRampStartFactor: 0.5,
            audioSafeLineRatio: 0.6,
            audioSafeLineBufferMs: 180,
            correctCoinReward: 1,
            wrongHitCoinPenalty: 0,
            wrongHitLifePenalty: 1,
            timeoutCoinPenalty: 1,
            timeoutLifePenalty: 1,
            assetPreloadTimeoutMs: ASSET_PRELOAD_TIMEOUT_MS,
            cardEntryRevealMs: 560,
            promptAutoReplayGapMs: 420,
            promptAudioVolume: 1,
            correctHitVolume: 0.28,
            wrongHitVolume: 0.2
        });
        gameConfigs[FROG_POND_GAME_SLUG] = { slug: FROG_POND_GAME_SLUG, cardCount: 3 };
        gameConfigs[DRAGON_GAME_SLUG] = { slug: DRAGON_GAME_SLUG, cardCount: 2 };
        gameConfigs[MONSTERS_GAME_SLUG] = { slug: MONSTERS_GAME_SLUG, cardCount: 2, maxLoadedWords: 36 };
        gameConfigs[BUBBLE_POP_GAME_SLUG] = buildGameConfig({ ...bubblePop, cardCount: BUBBLE_POP_CARD_COUNT }, {
            slug: BUBBLE_POP_GAME_SLUG,
            lives: 3,
            maxLoadedWords: 60,
            introRampTurns: 10,
            introRampStartFactor: 0.5,
            audioSafeLineRatio: 0.58,
            audioSafeLineBufferMs: 180,
            correctCoinReward: 1,
            wrongHitCoinPenalty: 0,
            wrongHitLifePenalty: 1,
            timeoutCoinPenalty: 1,
            timeoutLifePenalty: 1,
            assetPreloadTimeoutMs: ASSET_PRELOAD_TIMEOUT_MS,
            cardEntryRevealMs: 520,
            promptAutoReplayGapMs: 420,
            promptAudioVolume: 1,
            correctHitVolume: 0.28,
            wrongHitVolume: 0.2
        });
        gameConfigs[BUBBLE_POP_GAME_SLUG].bonusLifeAudioSources = normalizeUrlList(bubblePop.bonusLifeAudioSources);
        gameConfigs[LINEUP_GAME_SLUG] = {
            slug: LINEUP_GAME_SLUG,
            minimumSequenceLength: Math.max(2, toInt(lineUp.minimumSequenceLength) || 3),
            maxLoadedSequences: Math.max(1, toInt(lineUp.maxLoadedSequences) || 60),
            shuffleRetries: Math.max(1, toInt(lineUp.shuffleRetries) || 6)
        };
        gameConfigs[UNSCRAMBLE_GAME_SLUG] = {
            slug: UNSCRAMBLE_GAME_SLUG,
            casingLocale: String(unscramble.casingLocale || ''),
            minTileCount: Math.max(2, toInt(unscramble.minTileCount) || 3),
            maxTileCount: Math.max(2, toInt(unscramble.maxTileCount) || 18),
            maxUnitCount: Math.max(2, toInt(unscramble.maxUnitCount) || 14),
            maxLoadedWords: Math.max(1, toInt(unscramble.maxLoadedWords) || 60),
            shuffleRetries: Math.max(1, toInt(unscramble.shuffleRetries) || 6)
        };
        gameConfigs[SPEAKING_PRACTICE_GAME_SLUG] = $.extend({}, buildGameConfig(speakingPractice, {
            slug: SPEAKING_PRACTICE_GAME_SLUG,
            lives: 1,
            cardCount: 1,
            maxLoadedWords: 60,
            correctCoinReward: 0,
            wrongHitLifePenalty: 0,
            timeoutCoinPenalty: 0,
            timeoutLifePenalty: 0,
            promptAudioVolume: 1,
            correctHitVolume: 0.28,
            wrongHitVolume: 0.2,
            correctHitAudioSources: spaceShooter.correctHitAudioSources || [],
            wrongHitAudioSources: spaceShooter.wrongHitAudioSources || []
        }), {
            autoStartDelayMs: Math.max(0, toInt(speakingPractice.autoStartDelayMs) || 280),
            maxRecordingMs: Math.max(1500, toInt(speakingPractice.maxRecordingMs) || 8000),
            silenceWindowMs: Math.max(400, toInt(speakingPractice.silenceWindowMs) || 1050),
            silenceThreshold: clamp(Number(speakingPractice.silenceThreshold) || 0.034, 0.005, 0.2),
            speechStartThreshold: clamp(Number(speakingPractice.speechStartThreshold) || 0.06, 0.005, 0.3),
            minSpeechMs: Math.max(100, toInt(speakingPractice.minSpeechMs) || 160),
            apiCheckTimeoutMs: Math.max(500, toInt(speakingPractice.apiCheckTimeoutMs) || 1500)
        });
        gameConfigs[SPEAKING_STACK_GAME_SLUG] = $.extend({}, buildGameConfig(speakingStack, {
            slug: SPEAKING_STACK_GAME_SLUG,
            lives: 1,
            cardCount: 3,
            maxLoadedWords: 60,
            correctCoinReward: 0,
            wrongHitLifePenalty: 0,
            timeoutCoinPenalty: 0,
            timeoutLifePenalty: 0,
            promptAudioVolume: 1,
            correctHitVolume: 0.28,
            wrongHitVolume: 0.2,
            correctHitAudioSources: spaceShooter.correctHitAudioSources || [],
            wrongHitAudioSources: spaceShooter.wrongHitAudioSources || []
        }), {
            initialSpawnCount: Math.max(1, toInt(speakingStack.initialSpawnCount) || 3),
            initialSpawnDelayMs: Math.max(3500, toInt(speakingStack.initialSpawnDelayMs) || 5200),
            spawnGapMs: Math.max(4000, toInt(speakingStack.spawnGapMs) || 4500),
            fallSpeed: speakingStackFallSpeed,
            preFirstAttemptFallSpeed: speakingStackPreFirstAttemptFallSpeed,
            stackGapPx: Math.max(0, toInt(speakingStack.stackGapPx) || 12),
            groundPaddingPx: Math.max(12, toInt(speakingStack.groundPaddingPx) || 34),
            topDangerPaddingPx: Math.max(0, toInt(speakingStack.topDangerPaddingPx) || 14),
            finalSilenceMs: Math.max(1000, toInt(speakingStack.finalSilenceMs) || 10000),
            matchThresholdScore: clamp(Number(speakingStack.matchThresholdScore) || 65, 1, 100),
            maxRecordingMs: Math.max(1500, toInt(speakingStack.maxRecordingMs) || 6000),
            silenceWindowMs: Math.max(400, toInt(speakingStack.silenceWindowMs) || 820),
            silenceThreshold: clamp(Number(speakingStack.silenceThreshold) || 0.03, 0.005, 0.2),
            speechStartThreshold: clamp(Number(speakingStack.speechStartThreshold) || 0.055, 0.005, 0.3),
            minSpeechMs: Math.max(100, toInt(speakingStack.minSpeechMs) || 120),
            feedbackHoldMs: clamp(toInt(speakingStack.feedbackHoldMs) || 120, 120, 5000),
            apiCheckTimeoutMs: Math.max(500, toInt(speakingStack.apiCheckTimeoutMs) || 1500),
            thinkPaddingStartMs: Math.max(900, toInt(speakingStack.thinkPaddingStartMs) || 1900),
            thinkPaddingEndMs: Math.max(700, toInt(speakingStack.thinkPaddingEndMs) || 1200)
        });

        return {
            rootEl: rootEl,
            $page: $page,
            $gamesRoot: $gamesRoot,
            lessonCategoryId: gamesCfg.lessonCategoryId ?? null,
            directPictureGame: directPictureGame,
            preReader: gamesCfg.preReader === true,
            allowIpa: gamesCfg.allowIpa !== false,
            pictorialDirectGame: directPictureGame && $gamesRoot.attr('data-ll-young-game-run') !== 'text',
            $runModal: $gamesRoot.find('[data-ll-wordset-game-run-modal]').first(),
            $runModalDialog: $gamesRoot.find('[data-ll-wordset-game-run-dialog]').first(),
            $catalogBackLink: $page.find('[data-ll-wordset-games-back]').first(),
            $catalogBackLabel: $page.find('[data-ll-wordset-games-back-label]').first(),
            $pageTitle: $page.find('[data-ll-wordset-games-page-title]').first(),
            $catalog: $gamesRoot.find('[data-ll-wordset-games-catalog]').first(),
            $speakingNotice: $gamesRoot.find('[data-ll-wordset-games-speaking-notice]').first(),
            $speakingNoticeText: $gamesRoot.find('[data-ll-wordset-games-speaking-notice-text]').first(),
            $speakingNoticeLink: $gamesRoot.find('[data-ll-wordset-games-speaking-notice-link]').first(),
            catalogCards: catalogCards,
            catalogOrder: catalogOrder,
            catalogBackDefaultLabel: String($page.find('[data-ll-wordset-games-back-label]').first().text() || ''),
            catalogPageDefaultTitle: String($page.find('[data-ll-wordset-games-page-title]').first().text() || ''),
            defaultCatalogSlug: defaultCatalogSlug,
            catalogEntries: {},
            activeGameSlug: '',
            frogPond: gamesCfg.frogPond,
            wordRush: gamesCfg.wordRush,
            inGameLearning: gamesCfg.inGameLearning === true,
            dragonHatchery: gamesCfg.dragonHatchery,
            hungryMonsters: gamesCfg.hungryMonsters,
            closePictureGame: null,
            $card: defaultCard ? defaultCard.$card : $(),
            $cardStatus: defaultCard ? defaultCard.$status : $(),
            $cardCount: defaultCard ? defaultCard.$count : $(),
            $launchButton: defaultCard ? defaultCard.$launchButton : $(),
            $roundOptions: $gamesRoot.find('[data-ll-wordset-game-length-option]'),
            $stage: $gamesRoot.find('[data-ll-wordset-game-stage]').first(),
            $hud: $gamesRoot.find('.ll-wordset-game-stage__hud').first(),
            $canvasWrap: $gamesRoot.find('.ll-wordset-game-stage__canvas-wrap').first(),
            $controlsWrap: $gamesRoot.find('[data-ll-wordset-game-controls]').first(),
            $canvas: $canvas,
            canvas: $canvas.get(0) || null,
            canvasContext: null,
            $speakingStage: $gamesRoot.find('[data-ll-wordset-speaking-stage]').first(),
            $speakingRound: $gamesRoot.find('[data-ll-wordset-speaking-round]').first(),
            $speakingStatus: $gamesRoot.find('[data-ll-wordset-speaking-status]').first(),
            $speakingRecorderMessage: $gamesRoot.find('[data-ll-wordset-speaking-recorder-message]').first(),
            $speakingPromptCard: $gamesRoot.find('[data-ll-wordset-speaking-prompt-card]').first(),
            $speakingImageWrap: $gamesRoot.find('[data-ll-wordset-speaking-image-wrap]').first(),
            $speakingImage: $gamesRoot.find('[data-ll-wordset-speaking-image]').first(),
            $speakingTextWrap: $gamesRoot.find('[data-ll-wordset-speaking-text-wrap]').first(),
            $speakingText: $gamesRoot.find('[data-ll-wordset-speaking-text]').first(),
            $speakingMeter: $gamesRoot.find('[data-ll-wordset-speaking-meter]').first(),
            $speakingMeterBars: $gamesRoot.find('.ll-wordset-speaking-stage__meter-bar'),
            $speakingActions: $gamesRoot.find('[data-ll-wordset-speaking-actions]').first(),
            $speakingRecord: $gamesRoot.find('[data-ll-wordset-speaking-record]').first(),
            $speakingResult: $gamesRoot.find('[data-ll-wordset-speaking-result]').first(),
            $speakingBucket: $gamesRoot.find('[data-ll-wordset-speaking-bucket]').first(),
            $speakingScore: $gamesRoot.find('[data-ll-wordset-speaking-score]').first(),
            $speakingBar: $gamesRoot.find('[data-ll-wordset-speaking-bar]').first(),
            $speakingTranscript: $gamesRoot.find('[data-ll-wordset-speaking-transcript]').first(),
            $speakingTargetRow: $gamesRoot.find('[data-ll-wordset-speaking-target-row]').first(),
            $speakingTarget: $gamesRoot.find('[data-ll-wordset-speaking-target]').first(),
            $speakingPlayAttempt: $gamesRoot.find('[data-ll-wordset-speaking-play-attempt]').first(),
            $speakingPlayCorrect: $gamesRoot.find('[data-ll-wordset-speaking-play-correct]').first(),
            $speakingRetry: $gamesRoot.find('[data-ll-wordset-speaking-retry]').first(),
            $speakingNext: $gamesRoot.find('[data-ll-wordset-speaking-next]').first(),
            $speakingStackStage: $gamesRoot.find('[data-ll-wordset-speaking-stack-stage]').first(),
            $speakingStackProgress: $gamesRoot.find('[data-ll-wordset-speaking-stack-progress]').first(),
            $speakingStackStatus: $gamesRoot.find('[data-ll-wordset-speaking-stack-status]').first(),
            $speakingStackRecorder: $gamesRoot.find('[data-ll-wordset-speaking-stack-recorder]').first(),
            $speakingStackRecorderMessage: $gamesRoot.find('[data-ll-wordset-speaking-stack-recorder-message]').first(),
            $speakingStackBlast: $gamesRoot.find('[data-ll-wordset-speaking-stack-blast]').first(),
            $speakingStackBlastCount: $gamesRoot.find('[data-ll-wordset-speaking-stack-blast-count]').first(),
            $speakingStackBlastTargets: $gamesRoot.find('[data-ll-wordset-speaking-stack-blast-targets]').first(),
            $speakingStackHeardRow: $gamesRoot.find('[data-ll-wordset-speaking-stack-heard-row]').first(),
            $speakingStackHeard: $gamesRoot.find('[data-ll-wordset-speaking-stack-heard]').first(),
            $speakingStackCorrection: $gamesRoot.find('[data-ll-wordset-speaking-stack-correction]').first(),
            $speakingStackCorrectSpelling: $gamesRoot.find('[data-ll-wordset-speaking-stack-correct-spelling]').first(),
            $speakingStackMeter: $gamesRoot.find('[data-ll-wordset-speaking-stack-meter]').first(),
            $speakingStackMeterBars: $gamesRoot.find('.ll-wordset-speaking-stack-stage__meter-bar'),
            $lineupStage: $gamesRoot.find('[data-ll-wordset-lineup-stage]').first(),
            $lineupProgress: $gamesRoot.find('[data-ll-wordset-lineup-progress]').first(),
            $lineupCategory: $gamesRoot.find('[data-ll-wordset-lineup-category]').first(),
            $lineupInstruction: $gamesRoot.find('[data-ll-wordset-lineup-instruction]').first(),
            $lineupPrompt: $gamesRoot.find('[data-ll-wordset-lineup-prompt]').first(),
            $lineupPromptLabel: $gamesRoot.find('[data-ll-wordset-lineup-prompt-label]').first(),
            $lineupPromptImageWrap: $gamesRoot.find('[data-ll-wordset-lineup-prompt-image-wrap]').first(),
            $lineupPromptImage: $gamesRoot.find('[data-ll-wordset-lineup-prompt-image]').first(),
            $lineupPromptTextWrap: $gamesRoot.find('[data-ll-wordset-lineup-prompt-text-wrap]').first(),
            $lineupPromptText: $gamesRoot.find('[data-ll-wordset-lineup-prompt-text]').first(),
            $lineupStatus: $gamesRoot.find('[data-ll-wordset-lineup-status]').first(),
            $lineupCards: $gamesRoot.find('[data-ll-wordset-lineup-cards]').first(),
            $lineupShuffle: $gamesRoot.find('[data-ll-wordset-lineup-shuffle]').first(),
            $lineupSkip: $gamesRoot.find('[data-ll-wordset-unscramble-skip]').first(),
            $lineupCheck: $gamesRoot.find('[data-ll-wordset-lineup-check]').first(),
            $lineupNext: $gamesRoot.find('[data-ll-wordset-lineup-next]').first(),
            speakingAttemptAudio: $gamesRoot.find('[data-ll-wordset-speaking-attempt-audio]').get(0) || null,
            speakingCorrectAudio: $gamesRoot.find('[data-ll-wordset-speaking-correct-audio]').get(0) || null,
            $overlay: $gamesRoot.find('[data-ll-wordset-game-overlay]').first(),
            $overlayCard: $gamesRoot.find('[data-ll-wordset-game-overlay-card]').first(),
            $overlayLoading: $gamesRoot.find('[data-ll-wordset-game-loading]').first(),
            $overlayLoadingText: $gamesRoot.find('[data-ll-wordset-game-loading-text]').first(),
            $overlayTitle: $gamesRoot.find('[data-ll-wordset-game-overlay-title]').first(),
            $overlaySummary: $gamesRoot.find('[data-ll-wordset-game-overlay-summary]').first(),
            $overlayPrimary: $gamesRoot.find('[data-ll-wordset-game-replay]').first(),
            $overlaySecondary: $gamesRoot.find('[data-ll-wordset-game-return]').first(),
            $coins: $gamesRoot.find('[data-ll-wordset-game-coins]').first(),
            $lives: $gamesRoot.find('[data-ll-wordset-game-lives]').first(),
            $controls: $gamesRoot.find('[data-ll-wordset-game-control]'),
            $replayAudioButton: $gamesRoot.find('[data-ll-wordset-game-replay-audio]').first(),
            $pauseButton: $gamesRoot.find('[data-ll-wordset-game-pause-toggle]').first(),
            $pauseIcon: $gamesRoot.find('[data-ll-wordset-game-pause-icon]').first(),
            ajaxUrl: String(cfg.ajaxUrl || ''),
            nonce: String(cfg.nonce || ''),
            publicGamesNonce: String(cfg.publicGamesNonce || ''),
            isLoggedIn: !!cfg.isLoggedIn || offlineMode,
            progressStorageScope: String(cfg.progressStorageScope || cfg.progress_storage_scope || ''),
            learnUrl: String(gamesCfg.learnUrl || ''),
            wordsetId: toInt(cfg.wordsetId),
            visibleCategoryIds: uniqueIntList(cfg.visibleCategoryIds || []),
            i18n: (cfg.i18n && typeof cfg.i18n === 'object') ? cfg.i18n : {},
            bootstrapAction: String(gamesCfg.bootstrapAction || ''),
            launchAction: String(gamesCfg.launchAction || ''),
            transcribeAttemptAction: String(gamesCfg.transcribeAttemptAction || ''),
            scoreAttemptAction: String(gamesCfg.scoreAttemptAction || ''),
            matchAttemptAction: String(gamesCfg.matchAttemptAction || ''),
            catalogRequestTimeoutMs: clampRequestTimeoutMs(gamesCfg.catalogRequestTimeoutMs, 30000),
            launchRequestTimeoutMs: clampRequestTimeoutMs(gamesCfg.launchRequestTimeoutMs, 30000),
            speakingRequestTimeoutMs: clampRequestTimeoutMs(gamesCfg.speakingRequestTimeoutMs, 120000),
            minimumWordCount: Math.max(1, toInt(gamesCfg.minimumWordCount) || 5),
            roundOptions: configuredRoundOptions,
            defaultRoundOption: defaultRoundOption,
            selectedRoundOption: selectedRoundOption,
            canManageSettings: !!gamesCfg.canManageSettings,
            catalogIcons: gamesCfg.icons,
            catalogPreviewImages: gamesCfg.previewImages,
            catalogPreviewAnimations: gamesCfg.previewAnimations,
            speakingSettingsUrl: String(gamesCfg.speakingSettingsUrl || (((cfg.links || {}).settings) || '') || ''),
            speakingHiddenNotice: normalizeSpeakingNotice(gamesCfg.speakingHiddenNotice || null),
            runtimeMode: runtimeMode,
            offlineMode: offlineMode,
            browserSpeakingOnly: !offlineMode && gamesCfg.browserSpeakingOnly === true,
            browserSpeakingEntries: {},
            browserSpeakingBridge: null,
            staticCatalog: staticCatalog,
            offlineBridge: (cfg.offlineBridge && typeof cfg.offlineBridge === 'object')
                ? cfg.offlineBridge
                : ((gamesCfg.offlineBridge && typeof gamesCfg.offlineBridge === 'object') ? gamesCfg.offlineBridge : null),
            catalogEntry: null,
            imageCache: Object.create(null),
            audioPreloadCache: Object.create(null),
            promptAudio: null,
            feedbackAudio: null,
            lineupCardAudio: null,
            lineupCardAudioButton: null,
            feedbackQueue: Promise.resolve(),
            feedbackQueueVersion: 0,
            feedbackPlaying: false,
            feedbackAudioSourceCache: {},
            transientAudioInstances: [],
            promptPlaybackRequestId: 0,
            promptAudioTimer: 0,
            bootstrapRequest: null,
            catalogGeneration: 0,
            launchEntryCache: {},
            pendingLaunch: null,
            returningToWordset: false,
            run: null,
            pageHidden: false,
            speakingStackWakeLock: null,
            speakingStackWakeLockRequest: null,
            overlayMode: '',
            boundLifecycle: false,
            gameConfigs: gameConfigs,
            spaceShooter: gameConfigs[DEFAULT_GAME_SLUG],
            bubblePop: gameConfigs[BUBBLE_POP_GAME_SLUG],
            unscramble: gameConfigs[UNSCRAMBLE_GAME_SLUG],
            lineUp: gameConfigs[LINEUP_GAME_SLUG],
            speakingPractice: gameConfigs[SPEAKING_PRACTICE_GAME_SLUG],
            speakingStack: gameConfigs[SPEAKING_STACK_GAME_SLUG],
            speaking: {
                availabilityChecks: {},
                mediaStream: null,
                mediaRecorder: null,
                windowCapture: null,
                audioChunks: [],
                audioContext: null,
                analyser: null,
                micSource: null,
                meterTimer: 0,
                speechDetected: false,
                speechStartedAt: 0,
                captureStartedAt: null,
                stackQuickResponse: null,
                silenceStartedAt: 0,
                maxStopTimer: 0,
                autoStartTimer: 0,
                restartTimer: 0,
                captureRequest: null,
                attemptAudioUrl: '',
                practiceAttempt: null,
                captureGeneration: 0,
                recentLaunchWordIds: [],
                transcribing: false
            }
        };
    }

    api.refreshOfflineCatalog = function () {
        const ctx = api.__ctx;
        if (ctx && ctx.offlineMode && !ctx.run) bootstrapCatalog(ctx);
    };

    // Flight has its own reviewed lesson deck. Only a completed sequence
    // enters the shared Learn queue, never the ordinary gates or a solo tap.
    api.recordFlightLearning = function (wordsetId, lessonId, word) {
        const ctx = api.__ctx;
        if (!ctx?.isLoggedIn || ctx.offlineMode || ctx.wordsetId !== toInt(wordsetId)
            || !lessonId || toInt(word?.category_id) !== toInt(lessonId)
            || (ctx.lessonCategoryId && toInt(ctx.lessonCategoryId) !== toInt(lessonId))) return;
        gameLearningOptions(ctx, 'flight')?.learned(word);
    };

    // Word Rush can have several spoken targets pending. The game owns their
    // individual attempts. Use the same study queue and cache invalidation as
    // public picture games, with no outcome for an unanswered target.
    api.createWordRushProgress = function ({ wordsetId } = {}) {
        const ctx = api.__ctx;
        const tracker = getTracker();
        if (!ctx?.isLoggedIn || ctx.offlineMode || !ctx.wordsetId || ctx.wordsetId !== toInt(wordsetId)
            || !tracker?.canSyncNow?.()) return null;

        let closed = false;
        const current = () => !closed && ctx === api.__ctx && tracker === getTracker();
        const prompt = word => ({ target: word, gameSlug: 'word-rush', recordingType: 'isolation' });
        const flush = () => current()
            ? tracker.flush({ immediate: true, waitForInFlight: true })
            : Promise.resolve({ stale_context: true });
        return {
            expose(word) {
                return current() ? queueExposureOnce(ctx, prompt(word), { event_source: 'word_rush' }) : null;
            },
            outcome(word, correct, hadWrongBefore) {
                return current() ? queueOutcome(ctx, prompt(word), correct, correct && hadWrongBefore, {
                    event_source: 'word_rush', ...(!correct && { wrong_hit: true })
                }) : null;
            },
            // A final flush can resolve while another batch is still queued.
            // Keep the results indicator in sync until the player leaves.
            watchPending(update) {
                const event = 'lltools:offline-sync-state-changed';
                const check = () => update(tracker.hasPendingWordsetSync(ctx.wordsetId, { includeDeferred: true }));
                $(document).on(event, check);
                check();
                return () => $(document).off(event, check);
            },
            flush,
            destroy() {
                const pending = flush();
                closed = true;
                return pending;
            }
        };
    };

    api.init = function (rootEl, cfg) {
        if (!rootEl) {
            return null;
        }

        if (api.__ctx) {
            api.__ctx.previewObserver?.disconnect();
            resetGamesSurface(api.__ctx);
            unbindLifecycle(api.__ctx);
        }

        const ctx = createContext(rootEl, cfg || {});
        if (!ctx) {
            return null;
        }

        api.__ctx = ctx;
        observeCatalogMotion(ctx);
        updateProgressGlobals(ctx);
        bindAudioElementButtonUi(ctx.speakingAttemptAudio, ctx.$speakingPlayAttempt);
        bindAudioElementButtonUi(ctx.speakingCorrectAudio, ctx.$speakingPlayCorrect);
        bindLifecycle(ctx);
        bindDom(ctx);
        updateRoundOptionUi(ctx);
        toggleRunModalPageLock(false);
        setGameGuardPageClass(false);
        syncCanvasSize(ctx);
        updateStageGameUi(ctx, '');

        const handoff = new URLSearchParams(root.location.hash.slice(1));
        if (ctx.directPictureGame) {
            const shortcut = handoff.get('ll_game');
            if (CHILD_PICTURE_GAMES.includes(shortcut) && ctx.$page.find('[data-ll-young-' + shortcut + ']').length) {
                root.history.replaceState(root.history.state, '', root.location.pathname + root.location.search);
                launchGame(ctx, shortcut, true);
            }
            return ctx;
        }
        renderAllCatalogCards(ctx, null, !!(ctx.isLoggedIn || ctx.publicGamesNonce || ctx.offlineMode));

        const slug = ctx.lessonCategoryId == null ? handoff.get('ll_level_game') : null;
        if (slug === SPEAKING_PRACTICE_GAME_SLUG) {
            const back = wordsetExitLink(ctx, 'game-over');
            if (back && !ctx.offlineMode) {
                root.location.replace(back.href);
                return ctx;
            }
            root.history.replaceState(root.history.state, '', root.location.pathname + root.location.search);
        }
        if (['bubble-pop', 'space-shooter', UNSCRAMBLE_GAME_SLUG, LINEUP_GAME_SLUG, SPEAKING_STACK_GAME_SLUG].includes(slug)) {
            ctx.levelGame = { slug: slug, level: toInt(handoff.get('level')), nonce: handoff.get('nonce'), token: handoff.get('token') };
            launchGame(ctx, slug);
        } else if (ctx.isLoggedIn || ctx.publicGamesNonce || ctx.offlineMode || ctx.staticCatalog) {
            bootstrapCatalog(ctx);
            const url = new URL(root.location.href);
            const legacyRush = url.searchParams.get('ll_demo') === WORD_RUSH_GAME_SLUG && !handoff.has('ll_level_game');
            const pictureSlug = url.searchParams.get('ll_game') || handoff.get('ll_game')
                || (legacyRush ? WORD_RUSH_GAME_SLUG : '');
            if (((pictureSlug === FROG_POND_GAME_SLUG && ctx.frogPond)
                || (pictureSlug === DRAGON_GAME_SLUG && ctx.dragonHatchery)
                || (pictureSlug === WORD_RUSH_GAME_SLUG && canPlayCatalogCard(ctx, pictureSlug))
                || (pictureSlug === MONSTERS_GAME_SLUG && ctx.hungryMonsters)) && ctx.catalogCards[pictureSlug]) {
                url.searchParams.delete('ll_game');
                url.searchParams.delete('ll_demo');
                if (handoff.get('ll_game') === pictureSlug) {
                    handoff.delete('ll_game');
                    url.hash = handoff.toString();
                }
                root.history.replaceState(root.history.state, '', url.href);
                if (pictureSlug === WORD_RUSH_GAME_SLUG && ctx.wordRush?.requireStarter) {
                    ctx.pendingCourseGame = pictureSlug;
                } else {
                    launchGame(ctx, pictureSlug, true);
                }
            } else if (handoff.get('ll_game') === 'bubble-pop' && ctx.catalogCards['bubble-pop']) {
                root.history.replaceState(root.history.state, '', root.location.pathname + root.location.search);
                launchGame(ctx, 'bubble-pop', true);
            }
        } else {
            renderAllCatalogCards(ctx, null, false);
        }

        return ctx;
    };

    api.useBrowserSpeakingCatalog = function (ctx, entries, bridge, stackOptions, replacePrevious) {
        const bridgeMethods = ['isSpeakingReady', 'transcribeSpeakingAttempt', 'scoreSpeakingAttempt', 'scoreSpeakingMatchAttempt'];
        if (!ctx || api.__ctx !== ctx || !ctx.browserSpeakingOnly || !ctx.$catalog.length
            || !bridge || bridgeMethods.some(function (method) { return typeof bridge[method] !== 'function'; })) {
            return false;
        }

        const slugs = [SPEAKING_PRACTICE_GAME_SLUG, SPEAKING_STACK_GAME_SLUG];
        const prepared = {};
        for (const slug of slugs) {
            const entry = entries && entries[slug];
            if (!entry || entry.provider !== 'embedded_model' || entry.hidden) {
                continue;
            }
            const localEntry = buildPreparedEntry(ctx, slug, entry);
            if (!localEntry || !localEntry.launchable || !entryHasLaunchPayload(localEntry)) {
                continue;
            }
            prepared[slug] = localEntry;
        }
        if (!Object.keys(prepared).length && !replacePrevious) return false;

        if (stackOptions) {
            const stack = ctx.gameConfigs[SPEAKING_STACK_GAME_SLUG];
            stack.closeMic = stackOptions.closeMic === true;
            [
                ['speechStartThreshold', 0.005, 0.3],
                ['silenceThreshold', 0.005, 0.2],
                ['feedbackHoldMs', 120, 5000]
            ].forEach(function ([key, min, max]) {
                if (Number.isFinite(stackOptions[key])) {
                    stack[key] = clamp(stackOptions[key], min, max);
                }
            });
        }

        ctx.browserSpeakingBridge = bridge;
        if (replacePrevious) {
            for (const slug of Object.keys(ctx.browserSpeakingEntries || {})) {
                delete ctx.catalogEntries[slug];
                if (!prepared[slug] && ctx.catalogCards[slug]) ctx.catalogCards[slug].$card.prop('hidden', true);
            }
        }
        ctx.browserSpeakingEntries = prepared;
        setCatalogEntries(ctx, ctx.catalogEntries);
        Object.keys(prepared).forEach(function (slug) {
            const entry = prepared[slug];
            let card = ctx.catalogCards[slug];
            if (!card) {
                const $card = $(buildCatalogCardMarkup(slug, entry, {
                    icons: ctx.catalogIcons,
                    previewImages: ctx.catalogPreviewImages,
                    previewAnimations: ctx.catalogPreviewAnimations,
                    countLabel: gameText(ctx, 'gamesEligibleWords')
                })).appendTo(ctx.$catalog);
                card = ctx.catalogCards[slug] = readCatalogCard($card, slug);
                ctx.catalogOrder.push(slug);
            }

            if (!card.$launchButton.length) {
                const $button = $('<button type="button" class="ll-wordset-game-card__launch" data-ll-wordset-game-launch></button>');
                const $loginLink = card.$card.find('.ll-wordset-game-card__launch--login').first();
                if ($loginLink.length) {
                    $loginLink.replaceWith($button);
                } else {
                    card.$card.find('.ll-wordset-game-card__actions').first().append($button);
                }
                card.$launchButton = $button;
            }
            card.title = String(entry.title || card.title);
            card.$card.find('.ll-wordset-game-card__title').first().text(card.title);
            card.$card.find('.ll-wordset-game-card__description').first().text(String(entry.description || ''));
            renderCatalogCard(ctx, slug, entry, false);
        });
        observeCatalogMotion(ctx);
        renderSpeakingNotice(ctx, ctx.catalogEntries, false);
        return true;
    };

    api.__debug = {
        getContext: function () {
            const ctx = api.__ctx;
            if (!ctx) {
                return null;
            }
            const activeEntry = ctx.catalogEntries[getDefaultCatalogSlug(ctx)] || ctx.catalogEntry || null;
            return {
                hasCatalogEntry: !!activeEntry,
                launchable: !!(activeEntry && activeEntry.launchable),
                availableWordCount: activeEntry ? toInt(activeEntry.available_word_count) : 0,
                launchWordCount: activeEntry ? toInt(activeEntry.launch_word_count) : 0,
                launchWordCap: activeEntry ? toInt(activeEntry.launch_word_cap) : 0,
                selectedRoundOption: getSelectedRoundOption(ctx),
                stageHidden: !!ctx.$stage.prop('hidden'),
                gameRunning: !!ctx.run,
                catalogEntries: Object.keys(ctx.catalogEntries || {})
            };
        },
        getRunState: function () {
            const ctx = api.__ctx;
            const run = ctx && ctx.run;
            if (!run) {
                return null;
            }
            const cards = Array.isArray(run.cards) ? run.cards : [];
            return {
                slug: normalizeGameSlug(run.slug),
                coins: run.coins,
                lives: run.lives,
                promptsResolved: run.promptsResolved,
                totalRounds: getRunTotalRounds(run),
                inactiveRounds: Math.max(0, toInt(run.inactiveRounds)),
                paused: !!run.paused,
                pauseReason: String(run.pauseReason || ''),
                resumeAction: String(run.resumeAction || ''),
                awaitingPrompt: !!(run.awaitingPrompt || run.prompt?.waitingForAudio),
                currentPromptHadUserActivity: !!(run.prompt && run.prompt.hadUserActivity),
                lastResolvedPromptHadUserActivity: !!run.lastResolvedPromptHadUserActivity,
                cardSpeed: Math.round(Number(run.cardSpeed) || 0),
                promptCardSpeed: Math.round(Number(run.prompt && run.prompt.cardSpeed ? run.prompt.cardSpeed : run.cardSpeed) || 0),
                promptAudioDurationMs: Math.round(Number(run.prompt && run.prompt.audioDurationMs) || 0),
                promptAutoReplayDelayMs: Math.round(Number(run.prompt && run.prompt.autoReplayDelayMs) || 0),
                promptAutoReplayBaseDelayMs: Math.round(Number(run.prompt && run.prompt.autoReplayBaseDelayMs) || 0),
                promptSafeLineCrossDelayMs: Math.round(Number(run.prompt && run.prompt.safeLineCrossDelayMs) || 0),
                promptAutoReplaySafeLineGated: !!(run.prompt && run.prompt.autoReplaySafeLineGated),
                promptDistractorMode: run.prompt ? String(run.prompt.distractorMode || '') : '',
                currentSequenceIndex: toInt(run.currentSequenceIndex),
                currentSequenceCategoryId: toInt(run.currentSequence && run.currentSequence.category_id),
                currentSequenceDirection: String(run.currentSequence && run.currentSequence.direction || ''),
                lineupOrderWordIds: Array.isArray(run.currentOrder)
                    ? run.currentOrder.map(function (word) { return toInt(word && word.id); })
                    : [],
                lineupSequenceWordIds: Array.isArray(run.currentSequence && run.currentSequence.words)
                    ? run.currentSequence.words.map(function (word) { return toInt(word && word.id); })
                    : [],
                lineupSequenceLocked: !!run.sequenceLocked,
                cardWordIds: cards.map(function (card) { return toInt(card.word && card.word.id); }),
                targetWordId: run.prompt && run.prompt.target ? toInt(run.prompt.target.id) : 0,
                promptId: activePromptId(run),
                promptRecordingType: run.prompt ? String(run.prompt.recordingType || '') : '',
                metricCardWidth: Math.round(Number(run.metrics && run.metrics.cardWidth) || 0),
                metricCardHeight: Math.round(Number(run.metrics && run.metrics.cardHeight) || 0),
                activeCardCount: cards.filter(function (card) {
                    return isActivePromptCard(run, card) && !card.exploding;
                }).length,
                sameCategoryDistractorCount: run.prompt && run.prompt.target
                    ? cards.filter(function (card) {
                        return isActivePromptCard(run, card)
                            && !card.exploding
                            && !card.isTarget
                            && wordsShareCategory(card.word, run.prompt.target);
                    }).length
                    : 0,
                decorativeBubbleCount: Array.isArray(run.decorativeBubbles) ? run.decorativeBubbles.length : 0,
                cardSnapshot: cards.map(function (card) {
                    return {
                        wordId: toInt(card.word && card.word.id),
                        promptId: toInt(card.promptId),
                        categoryId: toInt(card.word && card.word.category_id),
                        stackSlotIndex: getSpeakingStackIndex(card.stackSlotIndex),
                        stackTargetX: Math.round(Number(card.stackTargetX) || 0),
                        stackTargetY: Math.round(Number(card.stackTargetY) || 0),
                        x: Math.round(Number(card.x) || 0),
                        y: Math.round(Number(card.y) || 0),
                        speed: Math.round((Number(card.speed) || 0) * 100) / 100,
                        width: Math.round(Number(card.width) || 0),
                        height: Math.round(Number(card.height) || 0),
                        exploding: !!card.exploding,
                        removedFromStack: !!card.removedFromStack,
                        resolvedFalling: !!card.resolvedFalling,
                        isTarget: !!card.isTarget
                    };
                }),
                decorativeBubbleSnapshot: (Array.isArray(run.decorativeBubbles) ? run.decorativeBubbles : []).map(function (bubble) {
                    return {
                        id: toInt(bubble && bubble.id),
                        x: Math.round(Number(bubble && bubble.x) || 0),
                        y: Math.round(Number(bubble && bubble.y) || 0),
                        radius: Math.round((Number(bubble && bubble.radius) || 0) * 100) / 100,
                        exploding: !!(bubble && bubble.exploding)
                    };
                })
            };
        },
        launch: function (slug) {
            if (!api.__ctx) {
                return;
            }
            const requestedSlug = normalizeGameSlug(slug || getDefaultCatalogSlug(api.__ctx));
            const entry = getPreparedCatalogEntry(api.__ctx, requestedSlug);
            if (entry && entry.launchable) {
                launchGame(api.__ctx, requestedSlug);
            }
        },
        togglePause: function () {
            if (!api.__ctx || !api.__ctx.run) {
                return false;
            }
            if (api.__ctx.run.paused) {
                resumeRun(api.__ctx);
                return true;
            }
            pauseRun(api.__ctx);
            return true;
        },
        resolvePrompt: function (type) {
            const ctx = api.__ctx;
            const run = ctx && ctx.run;
            if (!run || !run.prompt) {
                return false;
            }
            if (type === 'timeout') {
                handlePromptTimeout(ctx);
                return true;
            }
            const targetCard = findTargetCard(run);
            if (type === 'correct' && targetCard) {
                markRunActivity(ctx);
                handleCorrectHit(ctx, targetCard);
                return true;
            }
            if (type === 'wrong') {
                markRunActivity(ctx);
                for (let index = 0; index < run.cards.length; index += 1) {
                    const card = run.cards[index];
                    if (!card.isTarget && !card.exploding && !card.resolvedFalling && isActivePromptCard(run, card)) {
                        handleWrongHit(ctx, card);
                        return true;
                    }
                }
            }
            return false;
        },
        flushProgress: function () {
            if (api.__ctx) {
                return flushProgress(api.__ctx);
            }
            return null;
        }
    };
})(window, window.jQuery);
