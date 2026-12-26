(function (root) {
    'use strict';
    const { Util, State } = root.LLFlashcards;
    const OptionConflicts = root.LLToolsOptionConflicts || null;
    let genderFitResizeBound = false;
    const MINIMUM_QUIZ_OPTIONS = 2;
    const MINIMUM_OPTIONS_ERROR_CODE = 'LL_MINIMUM_OPTIONS_VIOLATION';

    function normalizePromptType(promptType) {
        return String(promptType || '').trim().toLowerCase() || 'audio';
    }

    function promptTypeHasText(promptType) {
        if (Util && typeof Util.promptTypeHasText === 'function') {
            return !!Util.promptTypeHasText(promptType);
        }
        const normalized = normalizePromptType(promptType);
        return normalized === 'text_translation'
            || normalized === 'text_title'
            || normalized === 'audio_text_translation'
            || normalized === 'audio_text_title'
            || normalized === 'image_text_translation'
            || normalized === 'image_text_title';
    }

    function promptTypeHasAudio(promptType) {
        if (Util && typeof Util.promptTypeHasAudio === 'function') {
            return !!Util.promptTypeHasAudio(promptType);
        }
        const normalized = normalizePromptType(promptType);
        return normalized === 'audio'
            || normalized === 'audio_text_translation'
            || normalized === 'audio_text_title'
            || normalized === 'image_audio';
    }

    function promptTypeHasImage(promptType) {
        if (Util && typeof Util.promptTypeHasImage === 'function') {
            return !!Util.promptTypeHasImage(promptType);
        }
        const normalized = normalizePromptType(promptType);
        return normalized === 'image'
            || normalized === 'image_audio'
            || normalized === 'image_text_translation'
            || normalized === 'image_text_title';
    }

    function optionTypeHasImage(optionType) {
        if (Util && typeof Util.optionTypeHasImage === 'function') {
            return !!Util.optionTypeHasImage(optionType);
        }
        const normalized = String(optionType || '').trim().toLowerCase();
        return normalized === 'image' || normalized === 'image_text_translation';
    }

    function getMessage(key, fallback) {
        return (Util && typeof Util.getMessage === 'function')
            ? Util.getMessage(key, fallback)
            : String(fallback || '').trim();
    }

    function normalizeStarMode(mode) {
        const val = (mode || '').toString();
        return (val === 'only' || val === 'normal' || val === 'weighted') ? val : 'normal';
    }

    function parseBooleanFlag(raw) {
        if (typeof raw === 'boolean') return raw;
        if (typeof raw === 'number') return raw > 0;
        if (typeof raw === 'string') {
            const normalized = raw.trim().toLowerCase();
            if (normalized === '1' || normalized === 'true' || normalized === 'yes' || normalized === 'on') return true;
            if (normalized === '0' || normalized === 'false' || normalized === 'no' || normalized === 'off' || normalized === '') return false;
        }
        return !!raw;
    }

    function normalizeCategoryLookupKey(value) {
        return String(value || '').trim().toLowerCase();
    }

    function findCategoryConfigFallback(name) {
        const target = normalizeCategoryLookupKey(name);
        const categories = (root.llToolsFlashcardsData && Array.isArray(root.llToolsFlashcardsData.categories))
            ? root.llToolsFlashcardsData.categories
            : [];
        if (!target) {
            return null;
        }

        for (let idx = 0; idx < categories.length; idx += 1) {
            const category = categories[idx];
            if (!category || typeof category !== 'object') {
                continue;
            }

            const categoryName = normalizeCategoryLookupKey(category.name);
            const categorySlug = normalizeCategoryLookupKey(category.slug);
            if ((categorySlug && categorySlug === target) || (categoryName && categoryName === target)) {
                return category;
            }
        }

        return null;
    }

    function getRawCategoryConfig(name) {
        const base = {
            prompt_type: 'audio',
            option_type: State.DEFAULT_DISPLAY_MODE,
            learning_supported: true,
            self_check_supported: true,
        };
        if (!name) return base;
        const found = (Util && typeof Util.getCategoryConfig === 'function')
            ? (Util.getCategoryConfig(name) || findCategoryConfigFallback(name))
            : findCategoryConfigFallback(name);
        return Object.assign({}, base, found || {});
    }

    function applyLearningCategoryConfig(rawConfig, learning = State && parseBooleanFlag(State.isLearningMode)) {
        const cfg = Object.assign({}, rawConfig || {});
        if (!learning) {
            return cfg;
        }

        const rawLearningPromptType = String(cfg.learning_prompt_type || '').trim();
        const rawLearningOptionType = String(cfg.learning_option_type || '').trim();
        const shouldUseSignImageLearning = parseBooleanFlag(cfg.sign_language_mode);
        const promptOverride = rawLearningPromptType ? normalizePromptType(rawLearningPromptType) : (shouldUseSignImageLearning ? 'image' : '');
        const optionOverride = rawLearningOptionType ? rawLearningOptionType.toLowerCase() : (shouldUseSignImageLearning ? 'image' : '');
        if (!promptOverride && !optionOverride) {
            return cfg;
        }

        if (promptOverride) {
            cfg.prompt_type = promptOverride;
        }
        if (optionOverride) {
            cfg.option_type = optionOverride;
            cfg.mode = optionOverride;
        }
        cfg.learning_supported = !(promptTypeHasImage(cfg.prompt_type) && (cfg.option_type === 'text_title' || cfg.option_type === 'text_translation'));
        return cfg;
    }

    function getCategoryConfig(name) {
        return applyLearningCategoryConfig(getRawCategoryConfig(name));
    }

    function isPreReaderQuizSupported(cfg) {
        return (promptTypeHasAudio(cfg.prompt_type) || promptTypeHasImage(cfg.prompt_type))
            && (optionTypeHasImage(cfg.option_type) || ['audio', 'text_audio'].includes(cfg.option_type));
    }

    function isPracticeSupportedForCategories(categoryNames) {
        if (!isModeAllowed('practice')) return false;
        if (!Util.isPreReader?.()) return true;
        const names = Array.isArray(categoryNames) && categoryNames.length ? categoryNames : State.categoryNames;
        return !Array.isArray(names) || names.every(name => isPreReaderQuizSupported(getRawCategoryConfig(name)));
    }

    function stripGenderVariation(value) {
        return (value === null || value === undefined)
            ? ''
            : String(value).replace(/[\uFE0E\uFE0F]/g, '');
    }

    function formatGenderDisplayLabel(value) {
        const cleaned = stripGenderVariation(value).trim();
        if (cleaned === '♂' || cleaned === '♀') {
            return cleaned + '\uFE0E';
        }
        return cleaned || String(value || '');
    }

    function getGenderOptions() {
        const data = root.llToolsFlashcardsData || {};
        const raw = Array.isArray(data.genderOptions) ? data.genderOptions : [];
        const options = [];
        const seen = {};
        raw.forEach(function (opt) {
            const val = stripGenderVariation((opt === null || opt === undefined) ? '' : String(opt)).trim();
            if (!val) return;
            const key = val.toLowerCase();
            if (seen[key]) return;
            seen[key] = true;
            options.push(val);
        });
        return options;
    }

    function isGenderModeEnabled() {
        const data = root.llToolsFlashcardsData || {};
        return !!data.genderEnabled && getGenderOptions().length >= 2;
    }

    function normalizeGenderValue(value, options) {
        const opts = Array.isArray(options) ? options : getGenderOptions();
        const base = stripGenderVariation((value === null || value === undefined) ? '' : String(value)).trim();
        if (!base) return '';
        const lowered = base.toLowerCase();
        for (let i = 0; i < opts.length; i++) {
            const opt = stripGenderVariation((opts[i] === null || opts[i] === undefined) ? '' : String(opts[i])).trim();
            if (!opt) continue;
            if (opt.toLowerCase() === lowered) return opt;
        }

        let desiredRole = '';
        const aliases = getGenderRoleAliases();
        const roleNames = Object.keys(aliases);
        for (let i = 0; i < roleNames.length; i++) {
            const role = roleNames[i];
            const variants = aliases[role] || [];
            for (let j = 0; j < variants.length; j++) {
                if (normalizeGenderLookupKey(variants[j]) === lowered) {
                    desiredRole = role;
                    break;
                }
            }
            if (desiredRole) break;
        }

        if (desiredRole) {
            for (let i = 0; i < opts.length; i++) {
                const opt = stripGenderVariation((opts[i] === null || opts[i] === undefined) ? '' : String(opts[i])).trim();
                if (!opt) continue;
                const inferred = inferGenderRoleFromValue(opt, i);
                if (inferred === desiredRole) {
                    return opt;
                }
            }
        }

        return '';
    }

    function normalizeGenderLookupKey(value) {
        const cleaned = stripGenderVariation((value === null || value === undefined) ? '' : String(value)).trim();
        return cleaned ? cleaned.toLowerCase() : '';
    }

    function escapeHtml(raw) {
        return String(raw === null || raw === undefined ? '' : raw)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getGenderRoleAliases() {
        return {
            masculine: ['masculine', 'masc', 'male', 'm', '♂'],
            feminine: ['feminine', 'fem', 'female', 'f', '♀']
        };
    }

    function normalizeGenderRole(role) {
        const cleaned = String(role || '').trim().toLowerCase();
        if (cleaned === 'masculine' || cleaned === 'feminine') return cleaned;
        return 'other';
    }

    function inferGenderRoleFromValue(value, index) {
        const key = normalizeGenderLookupKey(value);
        if (key) {
            const aliases = getGenderRoleAliases();
            const roleNames = Object.keys(aliases);
            for (let i = 0; i < roleNames.length; i++) {
                const role = roleNames[i];
                const variants = aliases[role] || [];
                for (let j = 0; j < variants.length; j++) {
                    if (normalizeGenderLookupKey(variants[j]) === key) {
                        return role;
                    }
                }
            }
        }
        if (index === 0) return 'masculine';
        if (index === 1) return 'feminine';
        return 'other';
    }

    function getGenderVisualConfig() {
        const data = root.llToolsFlashcardsData || {};
        const raw = data.genderVisualConfig;
        return (raw && typeof raw === 'object') ? raw : {};
    }

    function findGenderVisualOption(configOptions, value) {
        const options = Array.isArray(configOptions) ? configOptions : [];
        const needle = normalizeGenderLookupKey(value);
        if (!needle) return null;
        for (let i = 0; i < options.length; i++) {
            const entry = options[i];
            if (!entry || typeof entry !== 'object') continue;
            const keys = [entry.normalized, entry.value, entry.label];
            for (let j = 0; j < keys.length; j++) {
                if (normalizeGenderLookupKey(keys[j]) === needle) {
                    return entry;
                }
            }
        }
        return null;
    }

    function hexToRgb(hex) {
        let cleaned = String(hex || '').trim().replace(/^#/, '');
        if (cleaned.length === 3) {
            cleaned = cleaned[0] + cleaned[0] + cleaned[1] + cleaned[1] + cleaned[2] + cleaned[2];
        }
        if (!/^[a-f0-9]{6}$/i.test(cleaned)) {
            return [107, 114, 128];
        }
        return [
            parseInt(cleaned.slice(0, 2), 16),
            parseInt(cleaned.slice(2, 4), 16),
            parseInt(cleaned.slice(4, 6), 16)
        ];
    }

    function buildGenderStyleString(color) {
        const fallback = '#6B7280';
        const normalized = /^#[a-f0-9]{3,6}$/i.test(String(color || '').trim())
            ? String(color || '').trim().toUpperCase()
            : fallback;
        const rgb = hexToRgb(normalized);
        const bg = 'rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',0.14)';
        const border = 'rgba(' + rgb[0] + ',' + rgb[1] + ',' + rgb[2] + ',0.38)';
        return '--ll-gender-accent:' + normalized + ';--ll-gender-bg:' + bg + ';--ll-gender-border:' + border + ';';
    }

    function applyGenderStyleVariables($el, styleText) {
        if (!$el || !$el.length || !$el[0] || !$el[0].style) return;
        const node = $el[0];
        const props = ['--ll-gender-accent', '--ll-gender-bg', '--ll-gender-border'];
        props.forEach(function (prop) {
            try { node.style.removeProperty(prop); } catch (_) { /* no-op */ }
        });

        const raw = String(styleText || '').trim();
        if (!raw) return;
        raw.split(';').forEach(function (chunk) {
            const trimmed = String(chunk || '').trim();
            if (!trimmed) return;
            const idx = trimmed.indexOf(':');
            if (idx < 1) return;
            const prop = trimmed.slice(0, idx).trim();
            const value = trimmed.slice(idx + 1).trim();
            if (!prop || !value || prop.indexOf('--ll-gender-') !== 0) return;
            try { node.style.setProperty(prop, value); } catch (_) { /* no-op */ }
        });
    }

    function getGenderVisualForOption(value, index, options) {
        const genderOptions = Array.isArray(options) ? options : getGenderOptions();
        const normalizedValue = normalizeGenderValue(value, genderOptions) || stripGenderVariation(String(value || '')).trim();
        const displayLabel = formatGenderDisplayLabel(normalizedValue || value || '');

        const visualConfig = getGenderVisualConfig();
        const configOptions = Array.isArray(visualConfig.options) ? visualConfig.options : [];
        let optionVisual = findGenderVisualOption(configOptions, normalizedValue) || findGenderVisualOption(configOptions, value);
        if (!optionVisual && index >= 0 && index < configOptions.length) {
            optionVisual = configOptions[index];
        }

        const defaultColors = { masculine: '#1D4D99', feminine: '#EC4899', other: '#6B7280' };
        const colors = Object.assign({}, defaultColors, (visualConfig.colors && typeof visualConfig.colors === 'object') ? visualConfig.colors : {});
        const role = normalizeGenderRole((optionVisual && optionVisual.role) || inferGenderRoleFromValue(normalizedValue || value, index));

        let color = String((optionVisual && optionVisual.color) || colors[role] || colors.other || defaultColors.other).trim();
        if (!/^#[a-f0-9]{3,6}$/i.test(color)) {
            color = colors[role] || colors.other || defaultColors.other;
        }
        let style = String((optionVisual && optionVisual.style) || '').trim();
        if (!style) {
            style = buildGenderStyleString(color);
        }

        let symbol = (optionVisual && optionVisual.symbol && typeof optionVisual.symbol === 'object')
            ? optionVisual.symbol
            : null;
        if (!symbol && (role === 'masculine' || role === 'feminine')) {
            const symbols = (visualConfig.symbols && typeof visualConfig.symbols === 'object') ? visualConfig.symbols : {};
            if (symbols[role] && typeof symbols[role] === 'object') {
                symbol = symbols[role];
            }
        }

        let symbolType = symbol && symbol.type === 'svg' ? 'svg' : 'text';
        let symbolValue = String((symbol && symbol.value) || '').trim();
        if (symbolType === 'svg') {
            const lower = symbolValue.toLowerCase();
            if (!(lower.indexOf('<svg') !== -1 && lower.indexOf('</svg>') !== -1)) {
                symbolType = 'text';
                symbolValue = displayLabel || '?';
            }
        }
        if (symbolType !== 'svg') {
            symbolValue = formatGenderDisplayLabel(symbolValue || displayLabel || '?');
        }

        return {
            value: normalizedValue,
            label: displayLabel,
            role: role,
            color: color,
            style: style,
            symbol: {
                type: symbolType,
                value: symbolValue
            }
        };
    }

    function buildGenderSymbolMarkup(visual, fallbackLabel) {
        const meta = (visual && visual.symbol && typeof visual.symbol === 'object') ? visual.symbol : {};
        const symbolType = meta.type === 'svg' ? 'svg' : 'text';
        const symbolValue = String(meta.value || '').trim();
        if (symbolType === 'svg') {
            const lowered = symbolValue.toLowerCase();
            if (lowered.indexOf('<svg') !== -1 && lowered.indexOf('</svg>') !== -1) {
                return '<span class="ll-gender-symbol ll-gender-symbol--svg" aria-hidden="true">' + symbolValue + '</span>';
            }
        }
        const text = formatGenderDisplayLabel(symbolValue || fallbackLabel || '?');
        return '<span class="ll-gender-symbol ll-gender-symbol--text" aria-hidden="true">' + escapeHtml(text) + '</span>';
    }

    function shouldShowGenderOptionLabel(visual) {
        const labelKey = normalizeGenderLookupKey(visual && visual.label);
        if (!labelKey) return false;
        const symbol = (visual && visual.symbol && typeof visual.symbol === 'object') ? visual.symbol : {};
        const symbolType = symbol.type === 'svg' ? 'svg' : 'text';
        if (symbolType === 'svg' && (labelKey === '♂' || labelKey === '♀')) {
            return false;
        }
        if (symbolType === 'text') {
            const symbolKey = normalizeGenderLookupKey(symbol.value || '');
            if (symbolKey && symbolKey === labelKey) {
                return false;
            }
        }
        return true;
    }

    function applyGenderVisualToOptionCard($card, visual) {
        if (!$card || !$card.length) return;
        const role = normalizeGenderRole(visual && visual.role);
        $card.removeClass('ll-gender-option--masculine ll-gender-option--feminine ll-gender-option--other');
        $card.addClass('ll-gender-option--' + role).attr('data-ll-gender-role', role);
        applyGenderStyleVariables($card, visual && visual.style ? visual.style : '');

        const displayLabel = String((visual && visual.label) || '').trim();
        const symbolHtml = buildGenderSymbolMarkup(visual, displayLabel);
        const showTextLabel = shouldShowGenderOptionLabel(visual);
        const labelHtml = showTextLabel
            ? '<span class="ll-gender-option-label" aria-hidden="true">' + escapeHtml(displayLabel) + '</span>'
            : '';
        const $label = $card.find('.quiz-text').first();
        if ($label.length) {
            $label.html('<span class="ll-gender-option-inner">' + symbolHtml + labelHtml + '</span>');
        }
    }

    function applyGenderUnknownOptionCard($card, label) {
        if (!$card || !$card.length) return;
        const displayLabel = String(label || '').trim();
        const $label = $card.find('.quiz-text').first();
        if (!$label.length) return;
        $label.html(
            '<span class="ll-gender-option-inner ll-gender-option-inner--unknown">'
            + '<span class="ll-gender-option-label" aria-hidden="true">' + escapeHtml(displayLabel) + '</span>'
            + '</span>'
        );
    }

    function resetGenderOptionTextSizing($card) {
        if (!$card || !$card.length) return;
        $card.each(function () {
            const $label = root.jQuery(this).find('.quiz-text').first();
            if (!$label.length || !$label[0] || !$label[0].style) return;
            try { $label[0].style.removeProperty('font-size'); } catch (_) { /* no-op */ }
            try { $label[0].style.removeProperty('line-height'); } catch (_) { /* no-op */ }
            try { $label[0].style.removeProperty('white-space'); } catch (_) { /* no-op */ }
            try { $label[0].style.removeProperty('--ll-answer-option-line-height-ratio'); } catch (_) { /* no-op */ }
        });
    }

    function normalizeGenderSvgViewport(svgEl) {
        if (!svgEl) return { x: 0, y: 0, width: 24, height: 24 };
        const box = svgEl.viewBox && svgEl.viewBox.baseVal
            ? svgEl.viewBox.baseVal
            : null;
        if (box && box.width > 0 && box.height > 0) {
            return {
                x: Number(box.x) || 0,
                y: Number(box.y) || 0,
                width: Number(box.width) || 24,
                height: Number(box.height) || 24
            };
        }
        const width = parseFloat(svgEl.getAttribute('width')) || svgEl.clientWidth || 24;
        const height = parseFloat(svgEl.getAttribute('height')) || svgEl.clientHeight || width || 24;
        return { x: 0, y: 0, width: width, height: height };
    }

    function normalizeGenderSvgSymbol(svgEl) {
        if (!svgEl || typeof svgEl.querySelectorAll !== 'function') return;

        let wrapper = null;
        const children = Array.from(svgEl.children || []);
        if (children.length === 1 && String(children[0].getAttribute('data-ll-gender-normalize-root') || '') === '1') {
            wrapper = children[0];
        } else {
            wrapper = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            wrapper.setAttribute('data-ll-gender-normalize-root', '1');
            while (svgEl.firstChild) {
                wrapper.appendChild(svgEl.firstChild);
            }
            svgEl.appendChild(wrapper);
        }

        try { wrapper.removeAttribute('transform'); } catch (_) { /* no-op */ }

        let bounds = null;
        try {
            bounds = wrapper.getBBox();
        } catch (_) {
            bounds = null;
        }

        if (!bounds || !(bounds.width > 0) || !(bounds.height > 0)) {
            return;
        }

        const viewport = normalizeGenderSvgViewport(svgEl);
        const inset = Math.min(viewport.width, viewport.height) * 0.08;
        const targetWidth = Math.max(1, viewport.width - (inset * 2));
        const targetHeight = Math.max(1, viewport.height - (inset * 2));
        const scale = Math.min(targetWidth / bounds.width, targetHeight / bounds.height);
        if (!(scale > 0)) {
            return;
        }

        const targetX = viewport.x + inset;
        const targetY = viewport.y + inset;
        const translateX = targetX + ((targetWidth - (bounds.width * scale)) / 2) - (bounds.x * scale);
        const translateY = targetY + ((targetHeight - (bounds.height * scale)) / 2) - (bounds.y * scale);

        try {
            wrapper.setAttribute('transform', 'translate(' + translateX + ' ' + translateY + ') scale(' + scale + ')');
            svgEl.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        } catch (_) { /* no-op */ }
    }

    function normalizeGenderOptionSvgSymbols($cards) {
        const $ = root.jQuery;
        if (!$) return;
        const $scope = ($cards && typeof $cards.find === 'function') ? $cards : $('#ll-tools-flashcard .ll-gender-option');
        $scope.find('.ll-gender-symbol--svg svg').each(function () {
            normalizeGenderSvgSymbol(this);
        });
    }

    function getGenderCardMeasureElement(cardEl) {
        if (!cardEl || typeof cardEl.querySelector !== 'function') return null;
        return cardEl.querySelector('.ll-gender-option-inner') || cardEl.querySelector('.quiz-text');
    }

    function getGenderCardAvailableSize(cardEl) {
        if (!cardEl || typeof cardEl.querySelector !== 'function') return 0;
        const textEl = cardEl.querySelector('.quiz-text');
        if (!textEl) return { width: 0, height: 0 };
        const horizontalSafetyInset = 28;
        const verticalSafetyInset = 8;
        return {
            width: Math.max(0, Math.floor(textEl.clientWidth || 0) - horizontalSafetyInset),
            height: Math.max(0, Math.floor(textEl.clientHeight || 0) - verticalSafetyInset)
        };
    }

    function getGenderCardFitRatio(cardEl) {
        const measureEl = getGenderCardMeasureElement(cardEl);
        const availableSize = getGenderCardAvailableSize(cardEl);
        if (!measureEl || !availableSize.width || !availableSize.height) return 1;
        const bounds = (measureEl.getBoundingClientRect && measureEl.getBoundingClientRect()) || null;
        const measuredWidth = Math.max(
            Math.ceil(measureEl.scrollWidth || 0),
            Math.ceil((bounds && bounds.width) || 0)
        );
        const measuredHeight = Math.max(
            Math.ceil(measureEl.scrollHeight || 0),
            Math.ceil((bounds && bounds.height) || 0)
        );
        if (!measuredWidth || !measuredHeight) return 1;
        const widthRatio = availableSize.width / measuredWidth;
        const heightRatio = availableSize.height / measuredHeight;
        return Math.min(1, widthRatio, heightRatio);
    }

    function cardGenderContentOverflows(cardEl) {
        return getGenderCardFitRatio(cardEl) < 0.995;
    }

    function fitGenderOptionTextScale() {
        const $ = root.jQuery;
        if (!$) return;
        const $allCards = $('#ll-tools-flashcard .ll-gender-option');
        if (!$allCards.length) return;
        const MIN_SCALE = 0.24;
        const MAX_PASSES = 6;

        const applyScale = function (scale) {
            const normalized = Math.max(MIN_SCALE, Math.min(1, scale));
            const value = normalized.toFixed(3).replace(/\.?0+$/, '');
            $allCards.each(function () {
                if (this && this.style) {
                    this.style.setProperty('--ll-gender-option-scale', value);
                }
            });
            return normalized;
        };

        let scale = applyScale(1);
        $allCards.each(function () {
            scale = Math.min(scale, getGenderCardFitRatio(this));
        });
        scale = applyScale(scale);
        for (let pass = 0; pass < MAX_PASSES; pass++) {
            let tightestRatio = 1;
            let hasOverflow = false;
            $allCards.each(function () {
                tightestRatio = Math.min(tightestRatio, getGenderCardFitRatio(this));
                if (cardGenderContentOverflows(this)) {
                    hasOverflow = true;
                }
            });
            if (!hasOverflow || scale <= MIN_SCALE) break;
            const nextScale = Math.max(MIN_SCALE, scale * Math.min(1, tightestRatio));
            if (Math.abs(nextScale - scale) < 0.001) {
                break;
            }
            scale = applyScale(nextScale);
        }
    }

    function fitGenderLayoutToViewport() {
        const $ = root.jQuery;
        if (!$) return;
        const $content = $('#ll-tools-flashcard-content.ll-gender-options-mode');
        const $container = $('#ll-tools-flashcard.ll-gender-options-layout');
        if (!$content.length || !$container.length) return;
        const contentEl = $content[0];
        const containerEl = $container[0];
        if (!contentEl || !containerEl || !contentEl.style || !containerEl.style) return;


        const MIN_LAYOUT_SCALE = 0.5;
        const SCALE_STEP = 0.04;
        const MAX_PASSES = 16;

        const applyLayoutScale = function (scale) {
            const normalized = Math.max(MIN_LAYOUT_SCALE, Math.min(1, scale));
            const value = normalized.toFixed(3).replace(/\.?0+$/, '');
            contentEl.style.setProperty('--ll-gender-layout-scale', value);
            containerEl.style.setProperty('--ll-gender-layout-scale', value);
            return normalized;
        };

        let layoutScale = applyLayoutScale(1);
        fitGenderOptionTextScale();

        for (let pass = 0; pass < MAX_PASSES; pass++) {
            const allowedHeight = Math.max(0, contentEl.clientHeight || 0);
            const usedHeight = Math.max(contentEl.scrollHeight || 0, containerEl.scrollHeight || 0);
            const widthLimit = Math.max(0, (contentEl.clientWidth || 0) - 1);
            const horizontalOverflow = (containerEl.scrollWidth || 0) > widthLimit;
            const verticalOverflow = usedHeight > (allowedHeight + 1);

            if (!horizontalOverflow && !verticalOverflow) break;
            if (layoutScale <= MIN_LAYOUT_SCALE) break;
            layoutScale = applyLayoutScale(layoutScale - SCALE_STEP);
            fitGenderOptionTextScale();
        }

        if (contentEl.classList && typeof contentEl.classList.toggle === 'function') {
            contentEl.classList.toggle('ll-gender-layout-compact', layoutScale < 0.999);
        }
    }

    function scheduleGenderOptionTextScaleFit() {
        if (typeof root.requestAnimationFrame === 'function') {
            root.requestAnimationFrame(function () {
                fitGenderLayoutToViewport();
                root.requestAnimationFrame(fitGenderLayoutToViewport);
            });
            return;
        }
        setTimeout(fitGenderLayoutToViewport, 0);
        setTimeout(fitGenderLayoutToViewport, 120);
    }

    function ensureGenderOptionFitResizeHandler() {
        if (genderFitResizeBound || !root || typeof root.addEventListener !== 'function') return;
        root.addEventListener('resize', function () {
            if (!State || !State.isGenderMode) return;
            scheduleGenderOptionTextScaleFit();
        }, { passive: true });
        genderFitResizeBound = true;
    }

    function getGenderAssetRequirements(categoryName) {
        const cfg = getRawCategoryConfig(categoryName);
        const opt = cfg.option_type || cfg.mode || State.DEFAULT_DISPLAY_MODE;
        const promptType = cfg.prompt_type || 'audio';
        const requiresAudio = promptTypeHasAudio(promptType) || opt === 'audio' || opt === 'text_audio';
        const requiresImage = promptTypeHasImage(promptType) || optionTypeHasImage(opt);
        return { requiresAudio, requiresImage };
    }

    function isGenderEligibleWord(word, options, categoryName) {
        if (!word || !options || !options.length) return false;
        const posRaw = word.part_of_speech;
        const pos = Array.isArray(posRaw) ? posRaw : (posRaw ? [posRaw] : []);
        const isNoun = pos.some(function (p) { return String(p).toLowerCase() === 'noun'; });
        if (!isNoun) return false;

        const genderLabel = normalizeGenderValue(word.grammatical_gender, options);
        if (!genderLabel) return false;

        const requirements = getGenderAssetRequirements(categoryName || getTargetCategoryName(word));
        const hasImage = !!(word.image || word.has_image);
        const hasAudio = !!(word.audio || word.has_audio);
        if (requirements.requiresImage && !hasImage) return false;
        if (requirements.requiresAudio && !hasAudio) return false;

        word.__gender_label = genderLabel;
        return true;
    }

    function getGenderWordsByCategory() {
        const source = State.wordsByCategory || {};
        const options = getGenderOptions();
        const out = {};
        Object.keys(source).forEach(function (name) {
            const list = Array.isArray(source[name]) ? source[name] : [];
            out[name] = list.filter(function (word) { return isGenderEligibleWord(word, options, name); });
        });
        return out;
    }

    function getActiveWordsByCategory() {
        if (State && State.isGenderMode && isGenderModeEnabled()) {
            return getGenderWordsByCategory();
        }
        return State.wordsByCategory || {};
    }

    function getOptionWordsByCategory() {
        const source = root.optionWordsByCategory;
        if (source && typeof source === 'object') {
            return source;
        }
        return getActiveWordsByCategory();
    }

    function getCategoryDisplayMode(name) {
        if (!name) return State.DEFAULT_DISPLAY_MODE;
        const cfg = getCategoryConfig(name);
        const opt = cfg.option_type || cfg.mode || State.DEFAULT_DISPLAY_MODE;
        if (opt === 'text_title' || opt === 'text_translation') return 'text';
        return opt;
    }
    function getCurrentDisplayMode() {
        if (State && State.isGenderMode && isGenderModeEnabled()) {
            return 'text';
        }
        return getCategoryDisplayMode(State.currentCategoryName);
    }
    function getCategoryPromptType(name) {
        const cfg = getCategoryConfig(name);
        return cfg.prompt_type || 'audio';
    }

    function weightedChoice(items, weightFn) {
        if (!Array.isArray(items) || !items.length) return null;
        let total = 0;
        const weights = items.map(function (item) {
            const w = Math.max(0, weightFn(item) || 0);
            total += w;
            return w;
        });
        if (total <= 0) return items[Math.floor(Math.random() * items.length)];
        let r = Math.random() * total;
        for (let i = 0; i < items.length; i++) {
            r -= weights[i];
            if (r <= 0) return items[i];
        }
        return items[items.length - 1];
    }

    function getStarredLookup() {
        const prefs = root.llToolsStudyPrefs || {};
        const ids = Array.isArray(prefs.starredWordIds) ? prefs.starredWordIds : [];
        const map = {};
        ids.forEach(function (id) {
            const n = parseInt(id, 10);
            if (n > 0) { map[n] = true; }
        });
        return map;
    }

    function getStarMode() {
        if (State && State.starModeOverride) {
            return normalizeStarMode(State.starModeOverride);
        }
        const prefs = root.llToolsStudyPrefs || {};
        const modeFromPrefs = prefs.starMode || prefs.star_mode;
        const modeFromFlash = (root.llToolsFlashcardsData && (root.llToolsFlashcardsData.starMode || root.llToolsFlashcardsData.star_mode)) || null;
        const mode = modeFromPrefs || modeFromFlash || 'normal';
        return normalizeStarMode(mode);
    }

    function getStarPlayCounts() {
        State.starPlayCounts = State.starPlayCounts || {};
        return State.starPlayCounts;
    }

    function canPlayWord(wordId, starredLookup, starMode) {
        if (!wordId) return false;
        const counts = getStarPlayCounts();
        const maxUses = (starMode === 'weighted' && starredLookup[wordId]) ? 2 : 1;
        const plays = counts[wordId] || 0;
        return plays < maxUses;
    }

    function recordPlay(wordId, starredLookup, starMode) {
        if (!wordId) return;
        const counts = getStarPlayCounts();
        const maxUses = (starMode === 'weighted' && starredLookup[wordId]) ? 2 : 1;
        counts[wordId] = (counts[wordId] || 0) + 1;
        if (counts[wordId] >= maxUses && !State.usedWordIDs.includes(wordId)) {
            State.usedWordIDs.push(wordId);
        }
    }

    function pruneCompletedCategories() {
        if (!Array.isArray(State.categoryNames)) return;
        State.completedCategories = State.completedCategories || {};
        const completed = State.completedCategories || {};
        State.categoryNames = State.categoryNames.filter(function (name) {
            return !completed[name];
        });
    }

    function shouldCompleteCategoryBeforeSwitch() {
        if (!State) return false;
        if (State.isLearningMode || State.isListeningMode) return false;
        return true;
    }

    function getAvailableUnusedWords(name, starredLookup, starMode) {
        const list = getActiveWordsByCategory()[name] || [];
        if (!Array.isArray(list) || !list.length) return [];
        const counts = getStarPlayCounts();
        const filtered = list.filter(function (w) {
            const usedCount = counts[w.id] || 0;
            const alreadyUsed = State.usedWordIDs.includes(w.id);
            const maxUses = (starMode === 'weighted' && starredLookup[w.id]) ? 2 : 1;
            const plays = Math.max(usedCount, alreadyUsed ? 1 : 0);
            if (plays >= maxUses) return false;
            if (starMode === 'only' && !starredLookup[w.id]) return false;
            return true;
        });
        if (filtered.length) return filtered;

        return [];
    }

    function getTargetCategoryName(word) {
        if (!word) return State.currentCategoryName;
        if (word.__categoryName) return word.__categoryName;
        if (Array.isArray(word.all_categories) && Array.isArray(State.categoryNames)) {
            const match = State.categoryNames.find(function (name) {
                return word.all_categories.includes(name);
            });
            if (match) return match;
        }
        return State.currentCategoryName;
    }

    function getWordsetCacheKey() {
        const data = root.llToolsFlashcardsData || {};
        const ws = (typeof data.wordset !== 'undefined') ? data.wordset : '';
        const fallback = (typeof data.wordsetFallback === 'undefined') ? true : !!data.wordsetFallback;
        const sessionRaw = Array.isArray(data.sessionWordIds)
            ? data.sessionWordIds
            : (Array.isArray(data.session_word_ids) ? data.session_word_ids : []);
        const sessionKey = sessionRaw
            .map(function (id) { return parseInt(id, 10) || 0; })
            .filter(function (id) { return id > 0; })
            .sort(function (a, b) { return a - b; })
            .join(',');
        return String(ws || '') + '|' + (fallback ? '1' : '0') + '|' + (sessionKey || 'all');
    }

    function getCategoryCacheKey(categoryName) {
        return getWordsetCacheKey() + '::' + String(categoryName || '');
    }

    function isCategoryLoaded(categoryName) {
        const name = String(categoryName || '').trim();
        if (!name) {
            return false;
        }
        const loader = root.FlashcardLoader;
        if (loader && typeof loader.isCategoryLoaded === 'function') {
            return !!loader.isCategoryLoaded(name);
        }
        const rows = State.wordsByCategory && State.wordsByCategory[name];
        if (Array.isArray(rows) && rows.length > 0) {
            return true;
        }
        const loaded = loader && Array.isArray(loader.loadedCategories) ? loader.loadedCategories : [];
        const cacheKey = getCategoryCacheKey(name);
        return loaded.indexOf(cacheKey) !== -1 || loaded.indexOf(name) !== -1;
    }

    function queuePendingCategoryLoad(categoryName) {
        const name = String(categoryName || '').trim();
        if (!name) {
            return false;
        }

        const practiceMode = root.LLFlashcards &&
            root.LLFlashcards.Modes &&
            root.LLFlashcards.Modes.Practice;
        if (practiceMode && typeof practiceMode.queueCategoryLoad === 'function') {
            practiceMode.queueCategoryLoad(name);
            return true;
        }

        const loader = root.FlashcardLoader;
        if (loader && typeof loader.loadResourcesForCategory === 'function') {
            loader.loadResourcesForCategory(name, null, { earlyCallback: true });
            return true;
        }

        return false;
    }
    function categoryRequiresAudio(nameOrConfig) {
        const cfg = typeof nameOrConfig === 'object' ? (nameOrConfig || {}) : getCategoryConfig(nameOrConfig);
        const opt = cfg.option_type || cfg.mode;
        return promptTypeHasAudio(cfg.prompt_type) || opt === 'audio' || opt === 'text_audio';
    }

    function normalizeTextForComparison(text) {
        const base = (text === null || text === undefined) ? '' : String(text).trim();
        if (base === '') return '';
        const prepared = base.replace(/[I\u0130]/g, function (ch) { return ch === 'I' ? '\u0131' : 'i'; });
        let lowered = prepared;
        try { lowered = prepared.toLocaleLowerCase('tr'); } catch (_) { lowered = prepared.toLowerCase(); }
        return lowered.replace(/\u0307/g, '');
    }

    function normalizeRecordingTypeKey(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    function getNormalizedWordTitle(word) {
        if (!word || typeof word !== 'object') return '';
        return normalizeTextForComparison(word.title);
    }

    function getNormalizedWordTranslation(word) {
        if (!word || typeof word !== 'object') return '';
        return normalizeTextForComparison(word.translation);
    }

    function getNormalizedRecordingTextForType(word, recordingType) {
        const typeKey = normalizeRecordingTypeKey(recordingType);
        if (!word || typeof word !== 'object' || !typeKey) {
            return '';
        }

        const textMap = (word.recording_texts_by_type && typeof word.recording_texts_by_type === 'object')
            ? word.recording_texts_by_type
            : null;
        if (textMap) {
            const mapKeys = Object.keys(textMap);
            for (let i = 0; i < mapKeys.length; i += 1) {
                if (normalizeRecordingTypeKey(mapKeys[i]) !== typeKey) {
                    continue;
                }
                return normalizeTextForComparison(textMap[mapKeys[i]]);
            }
        }

        const audioFiles = Array.isArray(word.audio_files) ? word.audio_files : [];
        for (let i = 0; i < audioFiles.length; i += 1) {
            const entry = audioFiles[i] || {};
            if (normalizeRecordingTypeKey(entry.recording_type) !== typeKey) {
                continue;
            }
            const key = normalizeTextForComparison(entry.recording_text || '');
            if (key !== '') {
                return key;
            }
        }

        return '';
    }

    function getRecordingTranslationForType(word, recordingType) {
        const typeKey = normalizeRecordingTypeKey(recordingType);
        if (!word || typeof word !== 'object' || !typeKey) {
            return '';
        }

        if (Util && typeof Util.getRecordingTranslationForType === 'function') {
            return String(Util.getRecordingTranslationForType(word, typeKey) || '').trim();
        }

        const translationMap = (word.recording_translations_by_type && typeof word.recording_translations_by_type === 'object')
            ? word.recording_translations_by_type
            : null;
        if (translationMap) {
            const mapKeys = Object.keys(translationMap);
            for (let i = 0; i < mapKeys.length; i += 1) {
                if (normalizeRecordingTypeKey(mapKeys[i]) !== typeKey) {
                    continue;
                }
                const mappedValue = String(translationMap[mapKeys[i]] || '').trim();
                if (mappedValue) {
                    return mappedValue;
                }
            }
        }

        const audioFiles = Array.isArray(word.audio_files) ? word.audio_files : [];
        for (let i = 0; i < audioFiles.length; i += 1) {
            const entry = audioFiles[i] || {};
            if (normalizeRecordingTypeKey(entry.recording_type) !== typeKey) {
                continue;
            }
            const translatedValue = String(entry.recording_translation || '').trim();
            if (translatedValue) {
                return translatedValue;
            }
        }

        return '';
    }

    function getOptionLabelText(word, optionType, promptType, promptRecordingType) {
        if (!word || typeof word !== 'object') {
            return '';
        }

        if (Util && typeof Util.getEffectiveOptionLabel === 'function') {
            return String(Util.getEffectiveOptionLabel(word, optionType, promptType, {
                promptRecordingType: promptRecordingType
            }) || '').trim();
        }

        const normalizedOptionType = String(optionType || '').trim().toLowerCase();
        const usesTranslationLabel = (Util && typeof Util.optionTypeUsesTranslationLabel === 'function')
            ? Util.optionTypeUsesTranslationLabel(normalizedOptionType)
            : (normalizedOptionType === 'image_text_translation' || normalizedOptionType === 'text_translation' || normalizedOptionType === 'text_audio');
        // Keep fallback rendering and duplicate filtering aligned with the shared utility.
        if (usesTranslationLabel) {
            const translation = String(word.translation || '').trim();
            if (translation) {
                return translation;
            }
        }

        const activeRecordingType = normalizeRecordingTypeKey(
            promptRecordingType
                || word.__activeOptionRecordingType
                || word.__promptRecordingType
                || word.__practiceRecordingType
        );
        if (
            promptTypeHasAudio(promptType)
            && usesTranslationLabel
            && activeRecordingType
        ) {
            const recordingTranslation = getRecordingTranslationForType(word, activeRecordingType);
            if (recordingTranslation) {
                return recordingTranslation;
            }
        }

        const label = String(word.label || '').trim();
        if (label) {
            return label;
        }

        return String(word.title || '').trim();
    }

    function getNormalizedOptionText(word, optionType, promptType, promptRecordingType) {
        return normalizeTextForComparison(getOptionLabelText(word, optionType, promptType, promptRecordingType));
    }

    function prepareWordForOptionRendering(word, optionType, promptType, promptRecordingType) {
        if (!word || typeof word !== 'object') {
            return word;
        }

        word.__activeOptionRecordingType = promptRecordingType || '';

        const labelText = getOptionLabelText(word, optionType, promptType, promptRecordingType);
        if (labelText) {
            word.__resolvedOptionLabel = labelText;
        } else if (Object.prototype.hasOwnProperty.call(word, '__resolvedOptionLabel')) {
            delete word.__resolvedOptionLabel;
        }

        return word;
    }

    function getPromptRecordingTypeBlockedIds(word, recordingType) {
        const typeKey = normalizeRecordingTypeKey(recordingType);
        const map = (word && typeof word === 'object' && word.option_blocked_ids_by_recording_type && typeof word.option_blocked_ids_by_recording_type === 'object')
            ? word.option_blocked_ids_by_recording_type
            : null;
        if (!typeKey || !map) {
            return [];
        }

        const keys = Object.keys(map);
        for (let i = 0; i < keys.length; i += 1) {
            if (normalizeRecordingTypeKey(keys[i]) !== typeKey) {
                continue;
            }
            return Array.isArray(map[keys[i]]) ? map[keys[i]] : [];
        }

        return [];
    }

    function normalizeIdList(raw) {
        const out = [];
        const seen = {};
        (Array.isArray(raw) ? raw : []).forEach(function (value) {
            const id = normalizeWordId(value);
            if (!id || seen[id]) return;
            seen[id] = true;
            out.push(id);
        });
        return out;
    }

    function normalizeSpecificWrongTextList(raw, excludeText) {
        const out = [];
        const seen = {};
        const excludeKey = normalizeTextForComparison(excludeText || '');
        (Array.isArray(raw) ? raw : []).forEach(function (value) {
            const text = (value === null || value === undefined) ? '' : String(value).trim();
            if (!text) return;
            const key = normalizeTextForComparison(text);
            if (!key || key === excludeKey || seen[key]) return;
            seen[key] = true;
            out.push(text);
        });
        return out;
    }

    function getWordSpecificWrongAnswerIds(word) {
        if (!word || typeof word !== 'object') return [];
        return normalizeIdList(word.specific_wrong_answer_ids);
    }

    function getWordSpecificWrongAnswerTexts(word) {
        if (!word || typeof word !== 'object') return [];
        const exclude = (typeof word.title === 'string') ? word.title : '';
        return normalizeSpecificWrongTextList(word.specific_wrong_answer_texts, exclude);
    }

    function getWordSpecificWrongAnswerOwnerIds(word) {
        if (!word || typeof word !== 'object') return [];
        return normalizeIdList(word.specific_wrong_answer_owner_ids);
    }

    function getWordPromptCardSupportRoles(word) {
        if (!word || typeof word !== 'object') return [];
        const roles = word.prompt_card_support_roles;
        if (!Array.isArray(roles)) return [];
        return roles.map(function (role) {
            return String(role || '').trim();
        }).filter(Boolean);
    }

    function isPromptCardPromptImageSupport(word) {
        if (!word || typeof word !== 'object') return false;
        if (Object.prototype.hasOwnProperty.call(word, 'is_prompt_card_prompt_image_support')) {
            if (parseBooleanFlag(word.is_prompt_card_prompt_image_support)) return true;
        }
        const roles = getWordPromptCardSupportRoles(word);
        return roles.indexOf('prompt') !== -1
            && roles.indexOf('correct') === -1;
    }

    function isWordBlockedFromPromptRounds(word) {
        if (!word || typeof word !== 'object') return false;
        if (Object.prototype.hasOwnProperty.call(word, 'is_specific_wrong_answer_only')) {
            if (parseBooleanFlag(word.is_specific_wrong_answer_only)) return true;
        }
        if (Object.prototype.hasOwnProperty.call(word, 'is_prompt_card_support_only')) {
            if (parseBooleanFlag(word.is_prompt_card_support_only)) return true;
        }
        return getWordSpecificWrongAnswerOwnerIds(word).length > 0
            && getWordSpecificWrongAnswerIds(word).length === 0
            && getWordSpecificWrongAnswerTexts(word).length === 0;
    }

    function isWordAllowedAsWrongAnswerForTarget(word, targetWord) {
        if (isPromptCardPromptImageSupport(word)) return false;
        const ownerIds = getWordSpecificWrongAnswerOwnerIds(word);
        if (!ownerIds.length) return true;
        const targetId = normalizeWordId(targetWord && targetWord.id);
        if (!targetId) return false;
        return ownerIds.indexOf(targetId) !== -1;
    }

    function appendWordMapToLookup(lookup, source) {
        const map = source && typeof source === 'object' ? source : {};
        Object.keys(map).forEach(function (categoryName) {
            const list = Array.isArray(map[categoryName]) ? map[categoryName] : [];
            list.forEach(function (word) {
                const id = normalizeWordId(word && word.id);
                if (!id || lookup[id]) return;
                lookup[id] = word;
            });
        });
    }

    function buildWordLookupById(replayOptions) {
        const lookup = {};
        if (replayOptions) appendWordMapToLookup(lookup, { replay: replayOptions });
        appendWordMapToLookup(lookup, State.wordsByCategory || {});
        appendWordMapToLookup(lookup, getOptionWordsByCategory());
        appendWordMapToLookup(lookup, root.wordsByCategory || {});
        appendWordMapToLookup(lookup, root.optionWordsByCategory || {});
        return lookup;
    }

    function findWordById(wordId, lookup) {
        const id = normalizeWordId(wordId);
        if (!id) return null;
        const map = lookup && typeof lookup === 'object' ? lookup : buildWordLookupById();
        return map[id] || null;
    }

    function isTextPromptType(promptType) {
        return promptTypeHasText(promptType);
    }

    function isPlainTextOptionType(optionType) {
        if (Util && typeof Util.isPlainTextOptionType === 'function') {
            return !!Util.isPlainTextOptionType(optionType);
        }
        return optionType === 'text' || optionType === 'text_title' || optionType === 'text_translation';
    }

    function syncPromptTextFontSize(promptType, optionType) {
        const $ = root.jQuery;
        if (!$ || !isTextPromptType(promptType) || !isPlainTextOptionType(optionType)) return;

        const $promptText = $('#ll-tools-prompt .ll-prompt-text').first();
        if (!$promptText.length) return;

        let matchedFontSize = 0;
        $('#ll-tools-flashcard .flashcard-container.text-based .quiz-text').each(function () {
            const inlineSize = parseFloat(this && this.style ? this.style.fontSize : '') || 0;
            const computedSize = parseFloat((window.getComputedStyle && window.getComputedStyle(this).fontSize) || '') || 0;
            const fontSize = inlineSize || computedSize;
            if (fontSize > matchedFontSize) matchedFontSize = fontSize;
        });

        if (matchedFontSize > 0) {
            $promptText.css('font-size', matchedFontSize + 'px');
        }
    }

    function getPromptTextValue(word, promptType) {
        if (!word || typeof word !== 'object') return '';
        const promptLabel = isTextPromptType(promptType) && typeof word.prompt_label === 'string' ? word.prompt_label.trim() : '';
        const label = (typeof word.label === 'string') ? word.label.trim() : '';
        const value = promptLabel || label || (typeof word.title === 'string' ? word.title.trim() : '');
        if (promptLabel && Util?.getPromptTextType?.(promptType) === 'text_translation') return value;
        return OptionConflicts?.displayWordText ? OptionConflicts.displayWordText(word, value) : value;
    }

    function normalizeWordId(value) {
        const id = parseInt(value, 10);
        return id > 0 ? id : 0;
    }

    function getPracticeReplayCategoryOrder(preferredCategoryName, includeCachedCategories) {
        const out = [];
        const seen = {};
        const sourceLists = [
            preferredCategoryName ? [preferredCategoryName] : [],
            Array.isArray(State.categoryNames) ? State.categoryNames : [],
            Array.isArray(State.initialCategoryNames) ? State.initialCategoryNames : []
        ];
        if (includeCachedCategories) sourceLists.push(Object.keys(getActiveWordsByCategory()));

        sourceLists.forEach(function (list) {
            (Array.isArray(list) ? list : []).forEach(function (name) {
                const key = String(name || '').trim();
                if (!key || seen[key]) return;
                seen[key] = true;
                out.push(key);
            });
        });

        return out;
    }

    function getSeenPracticeWordIdSet() {
        const seenIds = new Set();
        const results = (State.quizResults && State.quizResults.wordAttempts && typeof State.quizResults.wordAttempts === 'object')
            ? State.quizResults.wordAttempts
            : {};

        Object.keys(results).forEach(function (key) {
            const info = results[key] || {};
            const seen = Math.max(0, parseInt(info.seen, 10) || 0);
            const id = normalizeWordId(key);
            if (id && seen > 0) {
                seenIds.add(id);
            }
        });

        (Array.isArray(State.usedWordIDs) ? State.usedWordIDs : []).forEach(function (value) {
            const id = normalizeWordId(value);
            if (id) {
                seenIds.add(id);
            }
        });

        return seenIds;
    }

    // Ordinary Practice stays in its lesson. While a clean replay is owed,
    // use the learner's selected targets across lessons to space it out.
    function selectSpacedPracticeTarget(misses, options) {
        const lastId = String(State.lastWordShownId || '');
        const starMode = getStarMode();
        const stars = getStarredLookup();
        const data = root.llToolsFlashcardsData || {};
        const logicalIds = data.logicalSessionWordIds || data.logical_session_word_ids;
        const directIds = data.sessionWordIds || data.session_word_ids;
        const hasLogicalIds = Array.isArray(logicalIds) && logicalIds.length > 0;
        const sessionIds = normalizeWordIdSet(hasLogicalIds ? logicalIds : directIds);
        const chunkScopedIds = !hasLogicalIds && parseBooleanFlag(data.boundedSelectionPlan || data.bounded_selection_plan);
        const categories = getPracticeReplayCategoryOrder();
        const seen = getSeenPracticeWordIdSet();
        function canUse(word) {
            if (!word || isWordBlockedFromPromptRounds(word)) return false;
            if (starMode === 'only' && !stars[word.id]) return false;
            // Older bounded launches expose only the current chunk's IDs. Their
            // already answered targets still belong to this logical session.
            if (chunkScopedIds && seen.has(normalizeWordId(word.id))) return true;
            return !sessionIds.size || [word.id, word.answer_word_id, word.progress_word_id].some(id => sessionIds.has(normalizeWordId(id)));
        }
        function removeMiss(miss) {
            const queue = State.categoryRepetitionQueues[miss.categoryName];
            queue.splice(queue.indexOf(miss.entry), 1);
            delete State.practiceForcedReplays[miss.entry.wordData.id];
        }
        function replay(miss) {
            removeMiss(miss);
            return commitSelectedTarget(miss.entry.wordData, miss.categoryName, { isForcedReplay: true, starredLookup: stars, starMode });
        }
        const playableMisses = misses.filter(miss => {
            if (categories.includes(miss.categoryName) && canUse(miss.entry.wordData)) return true;
            removeMiss(miss);
            return false;
        });
        if (!playableMisses.length) return;

        const due = playableMisses.find(({entry}) => String(entry.wordData.id) !== lastId && entry.interveningWordIds.length >= entry.replayGap);
        if (due) return replay(due);

        const waiting = playableMisses[0];
        const excluded = new Set(waiting.entry.interveningWordIds);
        playableMisses.forEach(({entry}) => excluded.add(String(entry.wordData.id)));
        excluded.add(lastId);
        const plays = getStarPlayCounts();
        let bestRank = Infinity;
        let candidates = [];
        const rows = getActiveWordsByCategory();
        categories.forEach(categoryName => {
            (rows[categoryName] || []).forEach(word => {
                if (!canUse(word) || excluded.has(String(word.id))) return;
                const covered = seen.has(normalizeWordId(word.id)) || plays[word.id] > 0;
                // Prefer fresh targets, then lessons other than the one with the miss.
                const rank = (covered ? 2 : 0) + (categoryName === waiting.categoryName ? 1 : 0);
                if (rank > bestRank) return;
                if (rank < bestRank) {
                    bestRank = rank;
                    candidates = [];
                }
                candidates.push({ word, categoryName });
            });
        });
        if (bestRank >= 2 && (options.hasLogicalSessionContinuation ||
            categories.some(name => !State.completedCategories?.[name] && !isCategoryLoaded(name)))) {
            // Let handleNoTarget hydrate fresh selected targets before reusing covered ones.
            return null;
        }
        if (candidates.length) {
            const picked = candidates[Math.floor(Math.random() * candidates.length)];
            return commitSelectedTarget(picked.word, picked.categoryName, { starredLookup: stars, starMode });
        }
        // A small pool can run out of distinct intervening words. Release an
        // owed replay without alternating the only available filler indefinitely.
        const next = playableMisses.find(({entry}) => String(entry.wordData.id) !== lastId);
        return next ? replay(next) : null;
    }

    function findPracticeBridgeWord(excludedWordId, preferredCategoryName) {
        const excludedId = normalizeWordId(excludedWordId);
        const seenWordIds = getSeenPracticeWordIdSet();
        if (!seenWordIds.size) {
            return null;
        }

        const activeWords = getActiveWordsByCategory();
        const categoryOrder = getPracticeReplayCategoryOrder(preferredCategoryName, true);

        for (let i = 0; i < categoryOrder.length; i += 1) {
            const categoryName = categoryOrder[i];
            const list = Array.isArray(activeWords[categoryName]) ? activeWords[categoryName] : [];
            const candidates = list.filter(function (word) {
                const wordId = normalizeWordId(word && word.id);
                if (!wordId || wordId === excludedId) return false;
                if (!seenWordIds.has(wordId)) return false;
                if (isWordBlockedFromPromptRounds(word)) return false;
                return true;
            });

            if (!candidates.length) {
                continue;
            }

            return {
                word: candidates[Math.floor(Math.random() * candidates.length)],
                categoryName: categoryName
            };
        }

        return null;
    }

    function hasPracticeBridgeWordAvailable(excludedWordId, preferredCategoryName) {
        return !!findPracticeBridgeWord(excludedWordId, preferredCategoryName);
    }

    function hasOutstandingPracticeReplay() {
        const queues = (State && State.categoryRepetitionQueues && typeof State.categoryRepetitionQueues === 'object')
            ? State.categoryRepetitionQueues
            : {};
        const categoryNames = Object.keys(queues);
        for (let i = 0; i < categoryNames.length; i += 1) {
            const list = queues[categoryNames[i]];
            if (Array.isArray(list) && list.length) {
                return true;
            }
        }

        const forced = (State && State.practiceForcedReplays && typeof State.practiceForcedReplays === 'object')
            ? State.practiceForcedReplays
            : {};
        const forcedIds = Object.keys(forced);
        for (let i = 0; i < forcedIds.length; i += 1) {
            if ((parseInt(forced[forcedIds[i]], 10) || 0) > 0) {
                return true;
            }
        }

        return false;
    }

    function commitSelectedTarget(target, categoryName, options) {
        if (!target || !categoryName) {
            return target || null;
        }

        const opts = (options && typeof options === 'object') ? options : {};
        const starredLookup = opts.starredLookup || getStarredLookup();
        const starMode = opts.starMode || getStarMode();
        const isForcedReplay = !!opts.isForcedReplay;

        if (!opts.didRecordPlay) {
            recordPlay(target.id, starredLookup, starMode);
        }

        try { target.__categoryName = categoryName; } catch (_) { /* no-op */ }
        try {
            if (isForcedReplay) {
                target.__practiceForcedReplay = true;
            } else {
                delete target.__practiceForcedReplay;
            }
        } catch (_) { /* no-op */ }
        State.lastWordShownId = target.id;

        if (State.currentCategoryName !== categoryName) {
            State.currentCategoryName = categoryName;
            State.currentCategoryRoundCount = 0;
            root.FlashcardLoader.preloadNextCategories && root.FlashcardLoader.preloadNextCategories();
            root.LLFlashcards.Dom.updateCategoryNameDisplay(State.currentCategoryName);
        }
        State.currentCategory = getActiveWordsByCategory()[categoryName];
        State.categoryRoundCount[categoryName] = (State.categoryRoundCount[categoryName] || 0) + 1;
        State.currentCategoryRoundCount++;
        return target;
    }

    function normalizeWordIdSet(raw) {
        const out = new Set();
        (Array.isArray(raw) ? raw : []).forEach(function (value) {
            const id = normalizeWordId(value);
            if (id) {
                out.add(id);
            }
        });
        return out;
    }

    function extractMaskedImageAttachmentId(rawUrl) {
        if (!rawUrl || typeof rawUrl !== 'string') return 0;
        const url = rawUrl.trim();
        if (!url) return 0;

        const directMatch = url.match(/[?&]lltools-img=(\d+)/);
        if (directMatch && directMatch[1]) {
            return normalizeWordId(directMatch[1]);
        }

        if (typeof URL === 'function') {
            try {
                const baseHref = (root.location && root.location.href) ? root.location.href : 'http://localhost/';
                const parsed = new URL(url, baseHref);
                return normalizeWordId(parsed.searchParams.get('lltools-img'));
            } catch (_) {
                return 0;
            }
        }
        return 0;
    }

    function getWordImageIdentity(word) {
        if (OptionConflicts && typeof OptionConflicts.getWordImageIdentity === 'function') {
            return OptionConflicts.getWordImageIdentity(word);
        }
        if (!word || typeof word !== 'object') return '';
        const explicitAttachmentId = normalizeWordId(word.answer_image_attachment_id || word.option_image_attachment_id);
        if (explicitAttachmentId > 0) {
            return 'attachment:' + String(explicitAttachmentId);
        }

        const raw = String(word.answer_image || word.option_image || word.image || '').trim();
        if (!raw) return '';

        const attachmentId = extractMaskedImageAttachmentId(raw);
        if (attachmentId > 0) {
            return 'attachment:' + String(attachmentId);
        }

        return 'url:' + raw.split('#')[0];
    }

    function wordHasBlockedId(word, otherId) {
        if (OptionConflicts && typeof OptionConflicts.wordHasBlockedId === 'function') {
            return OptionConflicts.wordHasBlockedId(word, otherId);
        }
        if (!word || !otherId || !Array.isArray(word.option_blocked_ids)) return false;
        return word.option_blocked_ids.some(function (id) {
            return normalizeWordId(id) === otherId;
        });
    }

    function wordHasPromptRecordingTypeBlockedId(word, otherId, recordingType) {
        if (!word || !otherId) return false;

        return getPromptRecordingTypeBlockedIds(word, recordingType).some(function (id) {
            return normalizeWordId(id) === otherId;
        });
    }

    function wordsConflictForOptions(leftWord, rightWord, context) {
        if (Util.isPreReader?.() && sameAnswerImage(leftWord, rightWord)) return true;
        if (OptionConflicts && typeof OptionConflicts.wordsConflictForOptions === 'function') {
            return OptionConflicts.wordsConflictForOptions(leftWord, rightWord, context);
        }
        const leftId = normalizeWordId(leftWord && leftWord.id);
        const rightId = normalizeWordId(rightWord && rightWord.id);
        if (!leftId || !rightId || leftId === rightId) return false;

        if (wordHasBlockedId(leftWord, rightId) || wordHasBlockedId(rightWord, leftId)) {
            return true;
        }

        const leftTitle = getNormalizedWordTitle(leftWord);
        const rightTitle = getNormalizedWordTitle(rightWord);
        if (leftTitle && leftTitle === rightTitle) {
            return true;
        }

        const leftTranslation = getNormalizedWordTranslation(leftWord);
        const rightTranslation = getNormalizedWordTranslation(rightWord);
        if (leftTranslation && leftTranslation === rightTranslation) {
            return true;
        }

        const promptRecordingType = normalizeRecordingTypeKey(context && context.promptRecordingType);
        if (promptRecordingType) {
            if (
                wordHasPromptRecordingTypeBlockedId(leftWord, rightId, promptRecordingType)
                || wordHasPromptRecordingTypeBlockedId(rightWord, leftId, promptRecordingType)
            ) {
                return true;
            }

            const leftPromptText = getNormalizedRecordingTextForType(leftWord, promptRecordingType);
            const rightPromptText = getNormalizedRecordingTextForType(rightWord, promptRecordingType);
            if (leftPromptText && leftPromptText === rightPromptText) {
                return true;
            }
        }

        const leftImage = getWordImageIdentity(leftWord);
        const rightImage = getWordImageIdentity(rightWord);
        return !!leftImage && leftImage === rightImage;
    }

    function sameAnswerImage(left, right) {
        const image = Util.getAnswerImageUrl?.(left) || left?.image;
        return !!image && image === (Util.getAnswerImageUrl?.(right) || right?.image);
    }

    function isModeAllowed(mode) {
        const allowed = (root.llToolsFlashcardsData || {}).availableModes;
        return !Array.isArray(allowed) || allowed.indexOf(mode) !== -1;
    }

    function isListeningSupportedForCategories(categoryNames) {
        if (!isModeAllowed('listening')) return false;
        const names = Array.isArray(categoryNames) && categoryNames.length ? categoryNames : State.categoryNames;
        if (!Array.isArray(names) || !names.length) return false;
        return names.some(function (name) {
            const cfg = getCategoryConfig(name);
            if (Object.prototype.hasOwnProperty.call(cfg, 'listening_supported')) {
                return parseBooleanFlag(cfg.listening_supported);
            }
            // Older offline packs have no availability flag. Inspect only the
            // already loaded rows; do not fetch categories to build a menu.
            const words = (State.wordsByCategory || root.wordsByCategory || {})[name];
            if (Array.isArray(words) && words.length) {
                return words.some(function (word) {
                    return !!(word && (String(word.audio || word.prompt_audio || '').trim()
                        || (Array.isArray(word.audio_files) && word.audio_files.some(function (file) {
                            return !!String((file && (file.url || file.audio)) || '').trim();
                        }))));
                });
            }
            return false;
        });
    }

    function isLearningSupportedForCategories(categoryNames) {
        if (!isModeAllowed('learning')) return false;
        try {
            const names = Array.isArray(categoryNames) && categoryNames.length ? categoryNames : State.categoryNames;
            if (!Array.isArray(names) || !names.length) return true;
            return names.every(function (name) {
                if (!Util.isPreReader?.()) return getCategoryConfig(name).learning_supported !== false;
                const raw = getRawCategoryConfig(name);
                const cfg = applyLearningCategoryConfig(raw, true);
                return raw.learning_supported !== false && cfg.learning_supported !== false && isPreReaderQuizSupported(cfg);
            });
        } catch (_) {
            return true;
        }
    }

    function isSelfCheckTarget(word) {
        return !!word && !isWordBlockedFromPromptRounds(word) && !Util?.isPromptCard?.(word)
            && !!root.LLToolsSelfCheckShared?.getReviewedIsolationReference?.(word);
    }

    function isSelfCheckSupportedForCategories(categoryNames, { requireLoadedTarget = false } = {}) {
        if (!isModeAllowed('self-check')) return false;
        const names = Array.isArray(categoryNames) && categoryNames.length ? categoryNames : State.categoryNames;
        if (!Array.isArray(names) || !names.length) return !requireLoadedTarget;
        if (names.some(name => getCategoryConfig(name).self_check_supported === false)) return false;
        // Launch checks precede loading. At results, only offer a playable follow-up
        // from this lesson, without requesting more categories or using the option pool.
        return !requireLoadedTarget || names.some(name => State.wordsByCategory?.[name]?.some(isSelfCheckTarget));
    }

    function isGenderSupportedForCategories(categoryNames) {
        if (!isModeAllowed('gender')) return false;
        if (!isGenderModeEnabled()) return false;
        try {
            const names = Array.isArray(categoryNames) && categoryNames.length ? categoryNames : State.categoryNames;
            if (!Array.isArray(names) || !names.length) return false;
            const minCount = parseInt((root.llToolsFlashcardsData && root.llToolsFlashcardsData.genderMinCount) || '', 10) || 2;
            return names.some(function (name) {
                const cfg = getCategoryConfig(name);
                if (Object.prototype.hasOwnProperty.call(cfg, 'gender_supported')) {
                    return parseBooleanFlag(cfg.gender_supported);
                }
                const list = getGenderWordsByCategory()[name] || [];
                return list.length >= minCount;
            });
        } catch (_) {
            return false;
        }
    }

    function getPromptAudioUrl(word) {
        if (Util && typeof Util.getPromptAudioUrl === 'function') {
            return Util.getPromptAudioUrl(word);
        }
        return String((word && (word.__runtimePromptAudio || word.prompt_audio || word.audio)) || '').trim();
    }

    function renderPrompt(targetWord, cfg) {
        const promptConfig = cfg || getCategoryConfig(State.currentCategoryName);
        const categoryName = getTargetCategoryName(targetWord) || State.currentCategoryName;
        const rawConfig = (State && State.isGenderMode && isGenderModeEnabled())
            ? getRawCategoryConfig(categoryName)
            : promptConfig;
        const promptType = promptConfig.prompt_type || 'audio';
        const optionType = rawConfig.option_type || rawConfig.mode || State.DEFAULT_DISPLAY_MODE;
        const isGender = (State && State.isGenderMode && isGenderModeEnabled());
        const isTextOption = (optionType === 'text' || optionType === 'text_title' || optionType === 'text_translation' || optionType === 'text_audio');
        const isTextPrompt = isTextPromptType(promptType);
        const requirements = getGenderAssetRequirements(categoryName || State.currentCategoryName);
        const showImage = promptTypeHasImage(promptType) || (isGender && optionTypeHasImage(optionType));
        const showText = !Util.isPreReader?.() && (isTextPrompt || (isGender && isTextOption));
        const hideAudioControls = (Util && typeof Util.isTextToTextQuizPresentation === 'function')
            ? !!Util.isTextToTextQuizPresentation(promptType, optionType)
            : (promptTypeHasText(promptType) && !promptTypeHasImage(promptType) && isPlainTextOptionType(optionType));
        const showAudio = isGender && requirements.requiresAudio && !promptTypeHasAudio(promptType) && !hideAudioControls;
        const cardsApi = root.LLFlashcards && root.LLFlashcards.Cards ? root.LLFlashcards.Cards : null;
        const $ = root.jQuery;
        if (!$) return;
        if (cardsApi && typeof cardsApi.applyAnswerOptionContainerCssVars === 'function') {
            cardsApi.applyAnswerOptionContainerCssVars();
        }
        let $prompt = $('#ll-tools-prompt');
        if (!$prompt.length) {
            $prompt = $('<div>', { id: 'll-tools-prompt', class: 'll-tools-prompt', style: 'display:none;' });
            $('#ll-tools-flashcard-content').prepend($prompt);
        }
        const patchPromptWithinStarRow = function ($content, hidePrompt) {
            const $starRow = $prompt.children('.ll-prompt-star-row').first();
            if (!$starRow.length) return false;
            $starRow.children().not('.ll-quiz-star-inline.image-inline, .ll-quiz-star-spacer').remove();
            if ($content && $content.length) {
                const $inline = $starRow.children('.ll-quiz-star-inline.image-inline').first();
                if ($inline.length) {
                    $inline.after($content);
                } else {
                    $starRow.prepend($content);
                }
                if (!$starRow.children('.ll-quiz-star-spacer').length) {
                    $starRow.append($('<div>', { class: 'll-quiz-star-spacer' }));
                }
                $prompt.show();
            } else if (hidePrompt) {
                $prompt.hide();
            }
            return true;
        };
        if (!targetWord) {
            if (!patchPromptWithinStarRow(null, true)) {
                $prompt.hide().empty();
            }
            return;
        }
        const labelText = showText ? getPromptTextValue(targetWord, promptType) : '';
        const promptAudioUrl = getPromptAudioUrl(targetWord);
        const promptImageUrl = (Util && typeof Util.getPromptImageUrl === 'function')
            ? Util.getPromptImageUrl(targetWord)
            : String((targetWord && targetWord.image) || '').trim();
        const hasImage = showImage && !!promptImageUrl;
        const hasText = showText && !!labelText;
        const hasAudio = showAudio && !!promptAudioUrl;
        if (!hasImage && !hasText && !hasAudio) {
            if (!patchPromptWithinStarRow(null, true)) {
                $prompt.hide().empty();
            }
            return;
        }
        const $stack = $('<div>', { class: 'll-prompt-stack' });
        if (hasImage) {
            const $wrap = $('<div>', { class: 'll-prompt-image-wrap' });
            $('<img>', { src: promptImageUrl, alt: '', 'aria-hidden': 'true' }).appendTo($wrap);
            $stack.append($wrap);
        }
        if (hasText) {
            const $promptText = $('<div>', {
                class: 'll-prompt-text',
                text: labelText,
                dir: 'auto'
            });
            if (!hasImage) {
                $promptText.addClass('ll-prompt-text--standalone');
            }
            if (cardsApi && typeof cardsApi.applyAnswerOptionTextStyle === 'function') {
                cardsApi.applyAnswerOptionTextStyle($promptText, labelText);
            }
            $promptText.appendTo($stack);
        }
        if (hasAudio) {
            const $btn = $('<button>', {
                type: 'button',
                class: 'll-prompt-audio-button',
                'aria-label': getMessage('playWordAudio')
            });
            const $ui = $('<span>', { class: 'll-repeat-audio-ui' });
            const $iconWrap = $('<span>', { class: 'll-repeat-icon-wrap', 'aria-hidden': 'true' });
            $('<span>', { class: 'll-audio-play-icon', 'aria-hidden': 'true' })
                .append('<svg xmlns="http://www.w3.org/2000/svg" viewBox="7 6 11 12" focusable="false" aria-hidden="true"><path d="M9.2 6.5c-.8-.5-1.8.1-1.8 1v9c0 .9 1 1.5 1.8 1l8.3-4.5c.8-.4.8-1.6 0-2L9.2 6.5z" fill="currentColor"/></svg>')
                .appendTo($iconWrap);
            const $viz = $('<div>', { class: 'll-audio-mini-visualizer', 'aria-hidden': 'true' });
            for (let i = 0; i < 6; i++) {
                $('<span>', { class: 'bar', 'data-bar': i + 1 }).appendTo($viz);
            }
            $ui.append($iconWrap, $viz);
            $btn.append($ui);
            $btn.on('click', function (e) {
                e.stopPropagation();
                if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.playPromptAudio === 'function') {
                    root.LLFlashcards.Cards.playPromptAudio(targetWord, $btn);
                }
            });
            $stack.append($btn);
        }
        if (patchPromptWithinStarRow($stack, false)) {
            return;
        }
        $prompt.show().empty().append($stack);
    }

    function selectTargetWord(candidateCategory, candidateCategoryName) {
        if (!candidateCategory || !candidateCategory.length) {
            if (candidateCategoryName && !isCategoryLoaded(candidateCategoryName)) {
                State.completedCategories = State.completedCategories || {};
                State.completedCategories[candidateCategoryName] = false;
                queuePendingCategoryLoad(candidateCategoryName);
                return null;
            }
            State.completedCategories = State.completedCategories || {};
            State.completedCategories[candidateCategoryName] = true;
            return null;
        }
        const isPromptEligibleWord = function (word) {
            return State.isSelfCheckMode ? isSelfCheckTarget(word) : !!word && !isWordBlockedFromPromptRounds(word);
        };
        let target = null;
        let didRecordPlay = false;
        let isForcedReplayTarget = false;
        const queue = State.categoryRepetitionQueues[candidateCategoryName];
        const starredLookup = getStarredLookup();
        const starMode = getStarMode();
        const stayInCategory = shouldCompleteCategoryBeforeSwitch();

        // First, try to find a word from the repetition queue that's ready to reappear
        // and ISN'T the same as the last word shown
        if (queue && queue.length) {
            for (let i = 0; i < queue.length; i++) {
                const queuedItem = queue[i];
                const queuedWord = queuedItem.wordData;
                const allowOverflow = !!queuedItem.forceReplay; // forceReplay allows wrong answers to bypass max-play caps
                const playable = queuedWord && isPromptEligibleWord(queuedWord) && (allowOverflow || canPlayWord(queuedWord.id, starredLookup, starMode));

                if (!playable) {
                    queue.splice(i, 1);
                    i--;
                    continue;
                }
                if (queue[i].reappearRound <= (State.categoryRoundCount[candidateCategoryName] || 0)) {
                    // Skip if this is the same word we just showed
                    if (queue[i].wordData.id !== State.lastWordShownId) {
                        target = queue[i].wordData;
                        isForcedReplayTarget = !!queuedItem.forceReplay;
                        if (queuedItem.forceReplay && State.practiceForcedReplays) {
                            const key = String(queuedWord.id);
                            const val = State.practiceForcedReplays[key];
                            if (val) State.practiceForcedReplays[key] = Math.max(0, val - 1);
                        }
                        queue.splice(i, 1);
                        recordPlay(target.id, starredLookup, starMode);
                        didRecordPlay = true;
                        break;
                    }
                }
            }
        }

        // If no target from queue, try to find an unused word (and not the last shown)
        if (!target) {
            State.completedCategories = State.completedCategories || {};
            const unused = getAvailableUnusedWords(candidateCategoryName, starredLookup, starMode)
                .filter(isPromptEligibleWord)
                .filter(function (w) { return w.id !== State.lastWordShownId; })
                .filter(function (w) { return canPlayWord(w.id, starredLookup, starMode); });

            // If no unused words and no queue, mark this category done
            if ((!unused || !unused.length) && (!queue || !queue.length)) {
                State.completedCategories[candidateCategoryName] = true;
                return null;
            }

            if (unused && unused.length) {
                if (starMode === 'weighted') {
                    const starredPool = unused.filter(function (w) { return !!starredLookup[w.id]; });
                    const regularPool = unused.filter(function (w) { return !starredLookup[w.id]; });
                    let pool = unused;
                    if (starredPool.length && regularPool.length) {
                        // 2:1 bias toward starred, but not front-loading
                        const pickStar = Math.random() < 0.66;
                        pool = pickStar ? starredPool : regularPool;
                    } else if (starredPool.length) {
                        pool = starredPool;
                    } else if (regularPool.length) {
                        pool = regularPool;
                    }
                    target = pool[Math.floor(Math.random() * pool.length)];
                } else {
                    target = unused[Math.floor(Math.random() * unused.length)];
                }
                if (target) {
                    recordPlay(target.id, starredLookup, starMode);
                    didRecordPlay = true;
                }
            } else {
                // Only queued items remain. If multiple categories are in rotation,
                // let another category run while this queue "matures". If this is the
                // only category, fall through to the queue fallback below to avoid
                // stalling on tiny word sets.
                const multipleCategories = Array.isArray(State.categoryNames) && State.categoryNames.length > 1;
                if (multipleCategories && !stayInCategory) {
                    return null;
                }
            }
        }

        // Fallback: if still no target and queue exists, pick from queue but avoid last shown
        if (!target && queue && queue.length) {
            const isPracticeMode = !State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode;
            // Try to find a word that isn't the last shown
            let queueCandidate = queue.find(item => {
                if (!item || !item.wordData) return false;
                if (!isPromptEligibleWord(item.wordData)) return false;
                if (normalizeWordId(item.wordData.id) === normalizeWordId(State.lastWordShownId)) return false;
                return item.forceReplay || canPlayWord(item.wordData.id, starredLookup, starMode);
            });

            if (!queueCandidate && queue.length > 0) {
                // All queue items are the last shown word, or only one word in queue
                // Try to find any other word from the category
                const others = candidateCategory.filter(w => isPromptEligibleWord(w) && w.id !== State.lastWordShownId && canPlayWord(w.id, starredLookup, starMode));
                if (others.length) {
                    target = others[Math.floor(Math.random() * others.length)];
                } else {
                    if (isPracticeMode) {
                        // Practice-mode rule: never show the same target word in consecutive rounds.
                        // If play caps block alternatives, allow any other word before repeating.
                        const overflowOthers = candidateCategory.filter(function (w) {
                            return isPromptEligibleWord(w) && w && w.id !== State.lastWordShownId;
                        });
                        if (overflowOthers.length) {
                            target = overflowOthers[Math.floor(Math.random() * overflowOthers.length)];
                        } else {
                            // No alternative exists in this category right now; defer and let another category run.
                            return null;
                        }
                    } else {
                        // Non-practice modes keep existing fallback behavior.
                        queueCandidate = queue[0];
                    }
                }
            }

            if (queueCandidate) {
                target = queueCandidate.wordData;
                isForcedReplayTarget = !!queueCandidate.forceReplay;
                const qi = queue.findIndex(it => it.wordData.id === target.id);
                if (queueCandidate.forceReplay && State.practiceForcedReplays) {
                    const key = String(target.id);
                    const val = State.practiceForcedReplays[key];
                    if (val) State.practiceForcedReplays[key] = Math.max(0, val - 1);
                }
                if (qi !== -1) queue.splice(qi, 1);
            }
        }

        if (target && !isPromptEligibleWord(target)) {
            return null;
        }

        if (target) {
            return commitSelectedTarget(target, candidateCategoryName, {
                didRecordPlay: didRecordPlay,
                starredLookup: starredLookup,
                starMode: starMode,
                isForcedReplay: isForcedReplayTarget
            });
        }
        return target;
    }

    function selectWordFromNextCategory() {
        pruneCompletedCategories();
        let found = null;
        for (let name of State.categoryNames) {
            const w = selectTargetWord(getActiveWordsByCategory()[name], name);
            // Age the round count even when not selected, so queued items can mature
            State.categoryRoundCount[name] = (State.categoryRoundCount[name] || 0) + 1;
            if (w) { found = w; break; }
        }
        if (!found && Array.isArray(State.categoryNames) && State.categoryNames.length) {
            State.completedCategories = State.completedCategories || {};
            State.categoryNames.forEach(function (name) {
                if (isCategoryLoaded(name)) {
                    State.completedCategories[name] = true;
                    return;
                }
                State.completedCategories[name] = false;
            });
            pruneCompletedCategories();
        } else {
            pruneCompletedCategories();
        }
        return found;
    }

    function selectTargetWordAndCategory(options) {
        let target = null;
        if (!State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode &&
            Object.keys(State.practiceForcedReplays || {}).length) {
            const misses = [];
            Object.entries(State.categoryRepetitionQueues || {}).forEach(([categoryName, queue]) => {
                queue.forEach(entry => {
                    if (entry.replayGap) misses.push({ entry, categoryName });
                });
            });
            if (misses.length) {
                const spaced = selectSpacedPracticeTarget(misses, options || {});
                if (spaced !== undefined) return spaced;
            }
        }
        const stayInCategory = shouldCompleteCategoryBeforeSwitch();
        if (!Array.isArray(State.categoryNames) || State.categoryNames.length === 0) {
            return null;
        }
        pruneCompletedCategories();
        if (!Array.isArray(State.categoryNames) || State.categoryNames.length === 0) {
            return null;
        }
        if (State.isFirstRound) {
            if (!State.firstCategoryName) {
                State.firstCategoryName = State.categoryNames[Math.floor(Math.random() * State.categoryNames.length)];
            }
            target = selectTargetWord(getActiveWordsByCategory()[State.firstCategoryName], State.firstCategoryName);
            State.currentCategoryName = State.firstCategoryName;
            State.currentCategory = getActiveWordsByCategory()[State.currentCategoryName];
        } else {
            const queue = State.categoryRepetitionQueues[State.currentCategoryName];
            const hasReadyFromQueue = Array.isArray(queue) && queue.some(function (item) {
                return item.reappearRound <= (State.categoryRoundCount[State.currentCategoryName] || 0);
            });
            const hasPendingQueue = Array.isArray(queue) && queue.length > 0;
            const starredLookup = getStarredLookup();
            const starMode = getStarMode();
            const hasUnusedInCurrent = getAvailableUnusedWords(State.currentCategoryName, starredLookup, starMode).length > 0;
            const multipleCategories = Array.isArray(State.categoryNames) && State.categoryNames.length > 1;
            if (hasReadyFromQueue || !multipleCategories || stayInCategory || State.currentCategoryRoundCount <= State.ROUNDS_PER_CATEGORY) {
                target = selectTargetWord(State.currentCategory, State.currentCategoryName);
            } else if (hasPendingQueue || hasUnusedInCurrent) {
                // Move this category to the end to let others run, but keep it in rotation for queued wrong answers or unused words.
                const i = State.categoryNames.indexOf(State.currentCategoryName);
                if (i > -1) {
                    State.categoryNames.splice(i, 1);
                    State.categoryNames.push(State.currentCategoryName);
                }
                State.categoryRoundCount[State.currentCategoryName] = (State.categoryRoundCount[State.currentCategoryName] || 0) + 1;
                State.currentCategoryRoundCount = (State.currentCategoryRoundCount || 0) + 1;
            } else {
                const i = State.categoryNames.indexOf(State.currentCategoryName);
                if (i > -1) {
                    State.categoryNames.splice(i, 1);
                }
                State.categoryRoundCount[State.currentCategoryName] = 0;
                State.currentCategoryRoundCount = 0;
                if (!State.categoryNames.length) {
                    return null;
                }
                const nextName = State.categoryNames[0];
                target = selectTargetWord(getActiveWordsByCategory()[nextName], nextName);
            }
        }
        if (!target) {
            // Age the current category so queued items can become ready.
            const cname = State.currentCategoryName;
            if (cname) {
                State.categoryRoundCount[cname] = (State.categoryRoundCount[cname] || 0) + 1;
                State.currentCategoryRoundCount = (State.currentCategoryRoundCount || 0) + 1;
                const queue = State.categoryRepetitionQueues[cname];
                const starredLookup = getStarredLookup();
                const starMode = getStarMode();
                const hasUnused = getAvailableUnusedWords(cname, starredLookup, starMode).length > 0;
                const hasQueue = queue && queue.length;
                if (!hasUnused && !hasQueue) {
                    State.completedCategories[cname] = true;
                }
            }
            pruneCompletedCategories();
            target = selectWordFromNextCategory();
        }
        pruneCompletedCategories();
        if (!target) {
            // No target anywhere; mark all remaining categories as done so results can show.
            const isPracticeMode = !State.isLearningMode && !State.isListeningMode && !State.isGenderMode && !State.isSelfCheckMode;
            if (isPracticeMode && hasOutstandingPracticeReplay()) {
                const bridge = findPracticeBridgeWord(State.lastWordShownId, State.currentCategoryName);
                if (bridge && bridge.word && bridge.categoryName) {
                    return commitSelectedTarget(bridge.word, bridge.categoryName);
                }
            }
            if (Array.isArray(State.categoryNames)) {
                State.completedCategories = State.completedCategories || {};
                State.categoryNames.forEach(function (name) {
                    State.completedCategories[name] = isCategoryLoaded(name);
                });
            }
            pruneCompletedCategories();
            return null;
        }
        return target;
    }

    /**
     * Learning Mode: Select next word to introduce or quiz
     */
    function selectLearningModeWord() {
        // Delegates to module to avoid mixing mode-specific logic here
        return window.LLFlashcards && window.LLFlashcards.Modes && window.LLFlashcards.Modes.Learning
            ? window.LLFlashcards.Modes.Learning.selectTargetWord()
            : null;
    }

    /**
     * Initialize learning mode word list
     */
    function initializeLearningMode() {
        return window.LLFlashcards && window.LLFlashcards.Modes && window.LLFlashcards.Modes.Learning
            ? window.LLFlashcards.Modes.Learning.initialize()
            : false;
    }

    function buildMinimumOptionsError(targetWord, targetCategoryName, promptType, optionType, chosenCount, desiredCount) {
        const targetId = parseInt(targetWord && targetWord.id, 10) || targetWord && targetWord.id || null;
        const msgs = root.llToolsFlashcardsMessages || {};
        const errorText = msgs.minimumOptionsInvariantMessage || 'Quiz round requires at least two options.';
        const err = new Error(errorText);
        err.code = MINIMUM_OPTIONS_ERROR_CODE;
        err.details = {
            targetId: targetId,
            categoryName: targetCategoryName || '',
            promptType: promptType || '',
            optionType: optionType || '',
            chosenCount: parseInt(chosenCount, 10) || 0,
            desiredCount: parseInt(desiredCount, 10) || 0,
            minimumRequired: MINIMUM_QUIZ_OPTIONS
        };
        return err;
    }

    function fillGenderQuizOptions(targetWord, config, targetCategoryName) {
        const $ = root.jQuery;
        if (!$ || !targetWord) return false;
        if (!isGenderModeEnabled()) return false;

        const genderOptions = getGenderOptions();
        const genderLabel = normalizeGenderValue(targetWord.grammatical_gender, genderOptions) || targetWord.__gender_label || '';
        if (!genderLabel || genderOptions.length < 2) return false;
        const msgs = root.llToolsFlashcardsMessages || {};
        const dontKnowLabel = String(msgs.genderDontKnow || "I don't know");

        const promptType = getCategoryPromptType(targetCategoryName);
        State.currentOptionType = 'text';
        State.currentPromptType = promptType;
        renderPrompt(targetWord, config);

        const $container = $('#ll-tools-flashcard');
        const $content = $('#ll-tools-flashcard-content');
        $container.removeClass('audio-line-layout').addClass('ll-gender-options-layout');
        $content.removeClass('audio-line-mode').addClass('ll-gender-options-mode');
        if ($container.length && $container[0] && $container[0].style) {
            try { $container[0].style.setProperty('--ll-gender-layout-scale', '1'); } catch (_) { /* no-op */ }
        }
        if ($content.length && $content[0] && $content[0].style) {
            try { $content[0].style.setProperty('--ll-gender-layout-scale', '1'); } catch (_) { /* no-op */ }
        }
        $('#ll-tools-prompt img').off('load.llGenderFit').on('load.llGenderFit', function () {
            scheduleGenderOptionTextScaleFit();
        });

        let optionIndex = 0;
        genderOptions.forEach(function (label) {
            const visual = getGenderVisualForOption(label, optionIndex, genderOptions);
            const normalized = normalizeGenderValue(label, genderOptions) || visual.value;
            const isCorrect = normalized && normalized === genderLabel;
            const optionId = isCorrect ? targetWord.id : (String(targetWord.id) + '-gender-' + optionIndex);
            const optionWord = {
                id: optionId,
                title: visual.label || formatGenderDisplayLabel(label),
                label: visual.label || formatGenderDisplayLabel(label)
            };
            const $card = root.LLFlashcards.Cards.appendWordToContainer(optionWord, 'text', promptType, true);
            $card.addClass('ll-gender-option');
            $card.attr('data-ll-gender-choice', normalized || '')
                .attr('data-ll-gender-correct', isCorrect ? '1' : '0')
                .attr('data-ll-gender-unknown', '0')
                .attr('aria-label', visual.label || '')
                .attr('title', visual.label || '');
            applyGenderVisualToOptionCard($card, visual);
            resetGenderOptionTextSizing($card);
            root.LLFlashcards.Cards.addClickEventToCard($card, optionIndex, targetWord, 'text', promptType);
            optionIndex += 1;
        });

        const unknownWord = {
            id: String(targetWord.id) + '-gender-unknown',
            title: dontKnowLabel,
            label: dontKnowLabel
        };
        const $unknownCard = root.LLFlashcards.Cards.appendWordToContainer(unknownWord, 'text', promptType, true);
        $unknownCard.addClass('ll-gender-option ll-gender-option--unknown')
            .attr('data-ll-gender-choice', '')
            .attr('data-ll-gender-correct', '0')
            .attr('data-ll-gender-unknown', '1')
            .attr('data-ll-gender-role', 'unknown')
            .attr('aria-label', dontKnowLabel)
            .attr('title', dontKnowLabel);
        applyGenderUnknownOptionCard($unknownCard, dontKnowLabel);
        resetGenderOptionTextSizing($unknownCard);
        root.LLFlashcards.Cards.addClickEventToCard($unknownCard, optionIndex, targetWord, 'text', promptType);

        let optionsReadyResolved = false;
        let resolveOptionsReady = function () {};
        const optionsReadyPromise = new Promise(function (resolve) {
            resolveOptionsReady = function (status) {
                if (optionsReadyResolved) {
                    return;
                }
                optionsReadyResolved = true;
                resolve(status);
            };
        });

        const publishOptionsReady = function () {
            $(document).trigger('ll-tools-options-ready');
        };
        const refitTextOptionCards = function () {
            if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.refitTextAnswerOptionCards === 'function') {
                root.LLFlashcards.Cards.refitTextAnswerOptionCards();
            }
        };
        const prepareTextOptionCards = function () {
            if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.prepareTextAnswerOptionCardsForReveal === 'function') {
                return root.LLFlashcards.Cards.prepareTextAnswerOptionCardsForReveal();
            }
            refitTextOptionCards();
            return Promise.resolve();
        };

        const finalizeGenderOptionReveal = function ($cards) {
            resetGenderOptionTextSizing($cards);
            normalizeGenderOptionSvgSymbols($cards);
            fitGenderLayoutToViewport();
            const revealNow = function () {
                resetGenderOptionTextSizing($cards);
                normalizeGenderOptionSvgSymbols($cards);
                fitGenderLayoutToViewport();
                $cards.css('visibility', 'visible');
                scheduleGenderOptionTextScaleFit();
                publishOptionsReady();
                resolveOptionsReady({ ready: true });
            };
            if (typeof root.requestAnimationFrame === 'function') {
                root.requestAnimationFrame(function () {
                    root.requestAnimationFrame(revealNow);
                });
                return;
            }
            setTimeout(revealNow, 0);
        };
        const revealGenderOptions = function () {
            const $cards = $('#ll-tools-flashcard .flashcard-container');
            $cards.css({ display: '', visibility: 'hidden' });
            prepareTextOptionCards().then(function () {
                syncPromptTextFontSize(promptType, 'text');
                finalizeGenderOptionReveal($cards);
            }).catch(function () {
                finalizeGenderOptionReveal($cards);
            });
        };

        ensureGenderOptionFitResizeHandler();
        revealGenderOptions();
        return optionsReadyPromise;
    }

    // A sign may be the only image on a word, or both sides of a text-only
    // prompt card. Compare attachment IDs as well as URLs for resized/proxied media.
    function signPicture(url, attachmentId) {
        const src = String(url || '').trim().split('#')[0];
        return { src, id: normalizeWordId(attachmentId) || extractMaskedImageAttachmentId(src) };
    }

    function sameSignPicture(left, right) {
        return left.src === right.src || (left.id > 0 && left.id === right.id);
    }

    function signPromptPicture(word) {
        return signPicture(word.prompt_image || word.image, word.prompt_image_attachment_id || word.image_attachment_id);
    }

    function signAnswerPicture(word, prompt) {
        if (!word || isPromptCardPromptImageSupport(word)) return null;
        const explicit = String(word.answer_image || word.option_image || '').trim();
        // A paired card's animation flag belongs to the prompt. Ordinary
        // answer-support rows have only the base image and its own flag.
        const animated = explicit
            ? word.answer_image_is_animated_webp || word.option_image_is_animated_webp
            : word.image_is_animated_webp;
        if (parseBooleanFlag(animated)) return null;
        const picture = explicit
            ? signPicture(explicit, word.answer_image_attachment_id || word.option_image_attachment_id)
            : signPicture(word.image, word.image_attachment_id);
        if (!picture.src || sameSignPicture(picture, prompt)) return null;
        const paired = explicit || word.prompt_image || parseBooleanFlag(word.is_prompt_card) || word.prompt_card_id;
        return paired && sameSignPicture(picture, signPromptPicture(word)) ? null : picture;
    }

    function fillQuizOptions(targetWord, options) {
        let chosen = [];
        const fillOptions = (options && typeof options === 'object') ? options : {};
        const excludedOptionWordIds = normalizeWordIdSet(fillOptions.excludedOptionWordIds);
        const targetWordId = normalizeWordId(targetWord && targetWord.id);
        const $layoutContainer = jQuery('#ll-tools-flashcard');
        const $layoutContent = jQuery('#ll-tools-flashcard-content');
        $layoutContainer.removeClass('ll-gender-options-layout');
        $layoutContent.removeClass('ll-gender-options-mode ll-gender-layout-compact');
        if ($layoutContainer.length && $layoutContainer[0] && $layoutContainer[0].style) {
            try { $layoutContainer[0].style.removeProperty('--ll-gender-layout-scale'); } catch (_) { /* no-op */ }
        }
        if ($layoutContent.length && $layoutContent[0] && $layoutContent[0].style) {
            try { $layoutContent[0].style.removeProperty('--ll-gender-layout-scale'); } catch (_) { /* no-op */ }
        }

        const targetCategoryName = getTargetCategoryName(targetWord) || State.currentCategoryName;
        if (targetCategoryName && targetCategoryName !== State.currentCategoryName) {
            State.currentCategoryName = targetCategoryName;
            State.currentCategory = getActiveWordsByCategory()[targetCategoryName] || State.currentCategory;
            try { root.LLFlashcards.Dom.updateCategoryNameDisplay(targetCategoryName); } catch (_) { /* no-op */ }
        }

        const config = getCategoryConfig(targetCategoryName);
        if (State.isGenderMode) {
            const genderFill = fillGenderQuizOptions(targetWord, config, targetCategoryName);
            if (genderFill) {
                return genderFill;
            }
        }
        // In learning mode, select from introduced words across introduced categories.
        // In other modes, keep options scoped to the target category pool only.
        const activeWordsByCategory = getActiveWordsByCategory();
        const optionWordsByCategory = getOptionWordsByCategory();
        const replayOptions = root.FlashcardLoader?.getPracticeReplayOptions?.(targetWord);
        let availableWords = [];

        // A single new target still needs a choice. Borrow other answers from
        // its lesson's option pool without adding them to the study session.
        const singleNewWord = State.isLearningMode && State.wordsToIntroduce?.length === 1
            && root.llToolsFlashcardsData?.lastLaunchPlan?.details?.priority_focus === 'new';
        if (State.isLearningMode && !singleNewWord) {
            const introducedIds = normalizeWordIdSet(State.introducedWordIDs);
            // Familiar daily review words are available without a second introduction.
            (State.learningReviewWordIDs || []).forEach(id => introducedIds.add(id));
            State.categoryNames.forEach(catName => {
                const catWords = activeWordsByCategory[catName] || [];
                catWords.forEach(word => {
                    const wordId = normalizeWordId(word && word.id);
                    if (wordId && introducedIds.has(wordId)) {
                        availableWords.push(word);
                    }
                });
            });
        } else {
            // Keep distractors in the same category as the target word.
            const categoryPool = replayOptions || optionWordsByCategory[targetCategoryName] || activeWordsByCategory[targetCategoryName] || [];
            availableWords.push(...categoryPool);
        }

        let mode = config.option_type || getCategoryDisplayMode(targetCategoryName);
        const signPrompt = parseBooleanFlag(config.sign_language_mode) && promptTypeHasImage(config.prompt_type);
        const sign = signPrompt && optionTypeHasImage(mode) ? signPromptPicture(targetWord) : null;
        const answer = sign && signAnswerPicture(targetWord, sign);
        function usableSignDistractor(word) {
            const id = normalizeWordId(word && word.id);
            if (!id || id === targetWordId || excludedOptionWordIds.has(id)) return false;
            const picture = signAnswerPicture(word, sign);
            return picture && !sameSignPicture(picture, answer);
        }
        // Choose one format for the entire round before rendering or preloading
        // any choices. A lone text answer among pictures would give it away.
        const useSignLabels = sign && (!answer || !availableWords.some(usableSignDistractor));
        if (useSignLabels) {
            const original = getRawCategoryConfig(targetCategoryName).option_type;
            mode = original === 'text_translation' || original === 'image_text_translation' ? 'text_translation' : 'text_title';
        }
        const cardsApi = root.LLFlashcards.Cards;
        const phoneImageChoices = cardsApi.usesPhoneImageChoices && cardsApi.usesPhoneImageChoices(mode);
        const promptType = useSignLabels ? 'image' : getCategoryPromptType(targetCategoryName);
        State.currentOptionType = mode;
        State.currentPromptType = promptType;
        const isTextOptionMode = (mode === 'text' || mode === 'text_title' || mode === 'text_translation' || mode === 'text_audio');
        const seenOptionTexts = isTextOptionMode ? new Set() : null;
        const activePromptRecordingType = normalizeRecordingTypeKey(
            targetWord && (targetWord.__promptRecordingType || targetWord.__practiceRecordingType)
        );
        const activePromptAudio = promptTypeHasAudio(promptType) && OptionConflicts
            && typeof OptionConflicts.findPromptAudioEntry === 'function'
            ? OptionConflicts.findPromptAudioEntry(targetWord, getPromptAudioUrl(targetWord), activePromptRecordingType)
            : null;
        const imageOptions = optionTypeHasImage(mode);
        renderPrompt(targetWord, useSignLabels ? { ...config, prompt_type: promptType, option_type: mode } : config);

        const isAudioLineLayout = promptTypeHasImage(promptType) && (mode === 'audio' || mode === 'text_audio');
        const $container = jQuery('#ll-tools-flashcard');
        const $content = jQuery('#ll-tools-flashcard-content');
        const optionRevealToken = String(Date.now()) + '-' + Math.random().toString(36).slice(2);
        const markOptionGridPreparing = function () {
            $container
                .addClass('ll-options-preparing')
                .attr('data-ll-option-reveal-token', optionRevealToken)
                .css({ visibility: '', opacity: '' });
        };
        const finishOptionGridReveal = function () {
            if ($container.attr('data-ll-option-reveal-token') !== optionRevealToken) {
                return false;
            }
            $container
                .removeClass('ll-options-preparing')
                .removeAttr('data-ll-option-reveal-token')
                .css({ visibility: '', opacity: '' });
            return true;
        };
        $container.toggleClass('audio-line-layout', isAudioLineLayout);
        $content.toggleClass('audio-line-mode', isAudioLineLayout);
        markOptionGridPreparing();
        const optionPreloadPromises = [];
        const queueWordPreload = function (word) {
            if (!word || !root.FlashcardLoader || typeof root.FlashcardLoader.loadResourcesForWord !== 'function') {
                return Promise.resolve({
                    ready: true,
                    skipped: true
                });
            }
            const promise = Promise.resolve(
                root.FlashcardLoader.loadResourcesForWord(word, mode, targetCategoryName, config, {
                    audioSource: 'answer',
                    // Prompt-only audio is owned by the mounted target element. Image
                    // and text options do not need a separate answer-audio preload for
                    // every distractor, but audio option modes still do. Likewise,
                    // prompt-only images must not make non-image options preload unused
                    // answer images.
                    skipAudioPreload: mode !== 'audio' && mode !== 'text_audio',
                    skipImagePreload: !optionTypeHasImage(mode)
                })
            ).catch(function () {
                return {
                    ready: false,
                    audioReady: false,
                    imageReady: false,
                    wordId: parseInt(word.id, 10) || word.id
                };
            });
            optionPreloadPromises.push(promise);
            return promise;
        };

        const targetGroups = new Set();
        if (targetWord && Array.isArray(targetWord.option_groups)) {
            targetWord.option_groups.forEach(function (grp) {
                const val = (grp !== undefined && grp !== null) ? String(grp).trim() : '';
                if (val) {
                    targetGroups.add(val);
                }
            });
        }

        // Shuffle available words
        availableWords = Util.randomlySort(availableWords);

        if (targetGroups.size) {
            const grouped = [];
            const others = [];
            availableWords.forEach(function (w) {
                const groups = Array.isArray(w && w.option_groups) ? w.option_groups : [];
                let sharesGroup = false;
                for (let i = 0; i < groups.length; i++) {
                    const val = (groups[i] !== undefined && groups[i] !== null) ? String(groups[i]).trim() : '';
                    if (val && targetGroups.has(val)) {
                        sharesGroup = true;
                        break;
                    }
                }
                if (sharesGroup) {
                    grouped.push(w);
                } else {
                    others.push(w);
                }
            });
            if (grouped.length) {
                availableWords = Util.randomlySort(grouped).concat(Util.randomlySort(others));
            }
        }

        // Add target word first
        prepareWordForOptionRendering(targetWord, mode, promptType, activePromptRecordingType);
        queueWordPreload(targetWord);
        chosen.push(targetWord);
        root.LLFlashcards.Cards.appendWordToContainer(targetWord, mode, promptType);
        if (isTextOptionMode && targetWord) {
            seenOptionTexts.add(getNormalizedOptionText(targetWord, mode, promptType, activePromptRecordingType));
        }

        // Determine how many options to show
        let targetCount = State.isLearningMode ?
            root.LLFlashcards.LearningMode.getChoiceCount() :
            root.FlashcardOptions.categoryOptionsCount[targetCategoryName];
        if (!State.isLearningMode && (!targetCount || !isFinite(targetCount))) {
            const fallback = (root.FlashcardOptions && typeof root.FlashcardOptions.checkMinMax === 'function')
                ? root.FlashcardOptions.checkMinMax(2, targetCategoryName)
                : 2;
            targetCount = fallback;
            if (root.FlashcardOptions && root.FlashcardOptions.categoryOptionsCount) {
                root.FlashcardOptions.categoryOptionsCount[targetCategoryName] = fallback;
            }
        }

        // The category-level limits were calculated for pictures, not text.
        if (useSignLabels) targetCount = Math.min(targetCount, 4);
        const desiredCount = Math.max(MINIMUM_QUIZ_OPTIONS, parseInt(targetCount, 10) || MINIMUM_QUIZ_OPTIONS);
        const rejectedLayoutIds = new Set();
        // Try a few shorter replacements without rendering an entire category
        // when every remaining caption is too tall for the available space.
        const maxLayoutRejections = 3;
        // Authored wrong answers can exceed the adaptive count, so enforce the profile cap here too.
        const profileOptionLimit = Number(root.llToolsFlashcardsData?.profileOptionLimit) || Infinity;
        const canAddOption = () => chosen.length < profileOptionLimit && rejectedLayoutIds.size < maxLayoutRejections
            && (phoneImageChoices ? chosen.length < 6 : root.FlashcardOptions.canAddMoreCards());
        const addCandidate = function (candidate, rules) {
            if (!candidate || typeof candidate !== 'object') return false;
            const candidateId = String(candidate.id || '');
            if (!candidateId) return false;
            if (rejectedLayoutIds.has(candidateId)) return false;
            const normalizedCandidateId = normalizeWordId(candidate.id);
            if (
                normalizedCandidateId &&
                normalizedCandidateId !== targetWordId &&
                excludedOptionWordIds.has(normalizedCandidateId)
            ) {
                return false;
            }

            const enforceSimilarity = !rules || rules.enforceSimilarity !== false;
            const enforceTextUniqueness = !rules || rules.enforceTextUniqueness !== false;
            const enforceConflict = !rules || rules.enforceConflict !== false;
            const enforceOwnerScope = !rules || rules.enforceOwnerScope !== false;

            // Authored distractors and minimum-choice recovery must obey the same media rules.
            if (sign && !useSignLabels && !usableSignDistractor(candidate)) return false;
            if (signPrompt && isTextOptionMode && isPromptCardPromptImageSupport(candidate)) return false;
            if (enforceOwnerScope && !isWordAllowedAsWrongAnswerForTarget(candidate, targetWord)) return false;

            const isDup = chosen.some(function (word) {
                return String(word && word.id) === candidateId;
            });
            if (isDup) return false;

            if (imageOptions && Util.isPreReader?.() && chosen.some(word => sameAnswerImage(word, candidate))) {
                return false;
            }

            if (activePromptAudio && OptionConflicts.promptAudioBlocksOption(activePromptAudio, candidate, imageOptions)) {
                return false;
            }

            // A saved picture block still applies when other constraints are relaxed.
            if (
                imageOptions && OptionConflicts
                && typeof OptionConflicts.wordsHaveBlockedOptionImages === 'function'
                && chosen.some(function (word) {
                    return OptionConflicts.wordsHaveBlockedOptionImages(word, candidate, activePromptRecordingType);
                })
            ) return false;

            if (enforceSimilarity) {
                const isSim = chosen.some(function (word) {
                    const chosenId = String(word && word.id);
                    return String(word && word.similar_word_id) === candidateId
                        || String(candidate.similar_word_id) === chosenId;
                });
                if (isSim) return false;
            }

            const normalizedText = isTextOptionMode ? getNormalizedOptionText(candidate, mode, promptType, activePromptRecordingType) : '';
            if (isTextOptionMode && signPrompt && !normalizedText) return false;
            if (isTextOptionMode && (enforceTextUniqueness || signPrompt) && seenOptionTexts.has(normalizedText)) {
                return false;
            }

            if (enforceConflict) {
                const hasOptionConflict = chosen.some(function (existingWord) {
                    return wordsConflictForOptions(existingWord, candidate, {
                        promptRecordingType: activePromptRecordingType
                    });
                });
                if (hasOptionConflict) return false;
            }

            prepareWordForOptionRendering(candidate, mode, promptType, activePromptRecordingType);
            const $candidateCard = root.LLFlashcards.Cards.appendWordToContainer(candidate, mode, promptType);
            if (!phoneImageChoices && mode === 'image_text_translation'
                && typeof root.FlashcardOptions.canFitRenderedCards === 'function'
                && !root.FlashcardOptions.canFitRenderedCards()) {
                $candidateCard.remove();
                rejectedLayoutIds.add(candidateId);
                return false;
            }

            chosen.push(candidate);
            if (isTextOptionMode) {
                seenOptionTexts.add(normalizedText);
            }
            if (!phoneImageChoices) queueWordPreload(candidate);
            return true;
        };
        const fillFromAvailableWords = function (targetLength, rules) {
            const maxLength = Math.max(MINIMUM_QUIZ_OPTIONS, parseInt(targetLength, 10) || MINIMUM_QUIZ_OPTIONS);
            for (let candidate of availableWords) {
                if (chosen.length >= maxLength) break;
                if (!canAddOption()) break;
                addCandidate(candidate, rules);
            }
        };

        const specificWrongAnswerIds = getWordSpecificWrongAnswerIds(targetWord);
        const hasSpecificWrongAnswerIds = specificWrongAnswerIds.length > 0;
        const optionRequiresAudio = (mode === 'audio' || mode === 'text_audio');
        const specificWrongAnswerTexts = getWordSpecificWrongAnswerTexts(targetWord);
        const hasSpecificWrongAnswerTexts = isTextOptionMode && !optionRequiresAudio && specificWrongAnswerTexts.length > 0;
        if (optionRequiresAudio && hasSpecificWrongAnswerIds) {
            const lookup = buildWordLookupById(replayOptions);
            specificWrongAnswerIds.forEach(function (wrongId) {
                if (!canAddOption()) return;
                const candidate = findWordById(wrongId, lookup);
                if (!candidate || String(candidate.id) === String(targetWord.id)) return;
                addCandidate(candidate, {
                    enforceSimilarity: false,
                    enforceTextUniqueness: true,
                    enforceConflict: false,
                    enforceOwnerScope: true
                });
            });
        } else if (hasSpecificWrongAnswerTexts) {
            specificWrongAnswerTexts.forEach(function (wrongText, index) {
                if (!canAddOption()) return;
                const syntheticId = String(targetWord.id) + '-wrong-text-' + String(index + 1);
                const syntheticOption = {
                    id: syntheticId,
                    title: wrongText,
                    label: wrongText,
                    prompt_label: wrongText
                };
                addCandidate(syntheticOption, {
                    enforceSimilarity: false,
                    enforceTextUniqueness: true,
                    enforceConflict: false,
                    enforceOwnerScope: false
                });
            });
        } else if (hasSpecificWrongAnswerIds) {
            const lookup = buildWordLookupById(replayOptions);
            specificWrongAnswerIds.forEach(function (wrongId) {
                if (!canAddOption()) return;
                const candidate = findWordById(wrongId, lookup);
                if (!candidate || String(candidate.id) === String(targetWord.id)) return;
                addCandidate(candidate, {
                    enforceSimilarity: false,
                    enforceTextUniqueness: false,
                    enforceConflict: false,
                    enforceOwnerScope: true
                });
            });
        } else {
            // Fill remaining options with strict conflict checks.
            fillFromAvailableWords(desiredCount, {
                enforceSimilarity: true,
                enforceTextUniqueness: true,
                enforceConflict: true,
                enforceOwnerScope: true
            });
        }

        // Keep specific wrong-answer overrides as preferred behavior, but never allow a one-option round.
        // When imported mappings are incomplete, recover from category words before failing hard.
        if (chosen.length < MINIMUM_QUIZ_OPTIONS) {
            fillFromAvailableWords(MINIMUM_QUIZ_OPTIONS, {
                enforceSimilarity: true,
                enforceTextUniqueness: true,
                enforceConflict: true,
                enforceOwnerScope: true
            });
        }
        if (chosen.length < MINIMUM_QUIZ_OPTIONS) {
            fillFromAvailableWords(MINIMUM_QUIZ_OPTIONS, {
                enforceSimilarity: true,
                enforceTextUniqueness: true,
                enforceConflict: true,
                enforceOwnerScope: false
            });
        }
        if (chosen.length < MINIMUM_QUIZ_OPTIONS) {
            fillFromAvailableWords(MINIMUM_QUIZ_OPTIONS, {
                enforceSimilarity: false,
                enforceTextUniqueness: false,
                enforceConflict: false,
                enforceOwnerScope: false
            });
        }

        if (chosen.length < MINIMUM_QUIZ_OPTIONS) {
            throw buildMinimumOptionsError(
                targetWord,
                targetCategoryName,
                promptType,
                mode,
                chosen.length,
                desiredCount
            );
        }

        if (Util && typeof Util.isPromptCard === 'function' && Util.isPromptCard(targetWord)) {
            const $renderedCards = jQuery('#ll-tools-flashcard .flashcard-container');
            if ($renderedCards.length > 1) {
                const cards = $renderedCards.toArray();
                const shuffledCards = (typeof Util.randomlySort === 'function')
                    ? Util.randomlySort(cards)
                    : cards.sort(function () { return Math.random() - 0.5; });
                jQuery('#ll-tools-flashcard').append(shuffledCards);
            }
        }

        if (imageOptions && cardsApi.prepareImageChoices) {
            chosen = cardsApi.prepareImageChoices(chosen, mode);
            if (phoneImageChoices) chosen.slice(1).forEach(queueWordPreload);
        }

        if (root.LLFlashcards.Dom && typeof root.LLFlashcards.Dom.updateCategoryNameDisplay === 'function') {
            root.LLFlashcards.Dom.updateCategoryNameDisplay(targetCategoryName, {
                hasMixedCategoryOptions: State.isLearningMode && chosen.some(function (word) {
                    return getTargetCategoryName(word) !== targetCategoryName;
                })
            });
        }

        jQuery('.flashcard-container').each(function (idx) {
            root.LLFlashcards.Cards.addClickEventToCard(jQuery(this), idx, targetWord, mode, promptType);
        });

        const publishOptionsReady = function () {
            jQuery(document).trigger('ll-tools-options-ready');
        };

        const refitTextOptionCards = function () {
            if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.refitTextAnswerOptionCards === 'function') {
                root.LLFlashcards.Cards.refitTextAnswerOptionCards();
            }
        };

        const prepareTextOptionCards = function () {
            if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.prepareTextAnswerOptionCardsForReveal === 'function') {
                return root.LLFlashcards.Cards.prepareTextAnswerOptionCardsForReveal();
            }
            refitTextOptionCards();
            return Promise.resolve();
        };

        const alignAudioLineWidths = function () {
            const $cards = jQuery('.flashcard-container.audio-option.audio-line-option.text-audio-option');
            if (!promptTypeHasImage(State.currentPromptType) || State.currentOptionType !== 'text_audio' || !$cards.length) {
                $cards.css('width', '');
                return 0;
            }
            let maxWidth = 0;
            $cards.each(function () {
                const $card = jQuery(this);
                $card.css('width', '');
                const rect = this.getBoundingClientRect();
                maxWidth = Math.max(maxWidth, Math.ceil(rect.width));
            });
            const minWidth = 240;
            const vwCap = Math.max(minWidth, Math.floor((typeof window !== 'undefined' ? window.innerWidth : 0) * 0.95) || minWidth);
            const hardCap = Math.min(vwCap, 720);
            maxWidth = Math.max(minWidth, Math.min(maxWidth, hardCap));
            if (maxWidth > 0) {
                $cards.css('width', maxWidth + 'px');
            }
            return maxWidth;
        };

        const shrinkAudioLineText = function () {
            const $labels = jQuery('.flashcard-container.audio-option.audio-line-option.text-audio-option .ll-audio-option-label');
            if (!promptTypeHasImage(State.currentPromptType) || State.currentOptionType !== 'text_audio' || !$labels.length) {
                $labels.css('font-size', '');
                return;
            }
            const MIN_FS = 12;
            $labels.each(function () {
                const $label = jQuery(this);
                $label.css('font-size', '');
                const base = parseFloat((window.getComputedStyle && window.getComputedStyle(this).fontSize) || '') || 17;
                let fs = base;
                for (let i = 0; i < 8 && fs > MIN_FS && this.scrollWidth > this.clientWidth; i++) {
                    fs -= 1;
                    $label.css('font-size', fs + 'px');
                }
            });
        };

        const fitImageOptionCards = function () {
            if (root.LLFlashcards && root.LLFlashcards.Cards && typeof root.LLFlashcards.Cards.fitImageAnswerOptionCardsForViewport === 'function') {
                root.LLFlashcards.Cards.fitImageAnswerOptionCardsForViewport();
            }
        };

        const revealOptions = function () {
            const isAudioLineTextAudio = (promptTypeHasImage(State.currentPromptType) && State.currentOptionType === 'text_audio');
            const $all = jQuery('.flashcard-container');
            if (!isAudioLineTextAudio) {
                $all.css({ display: '', visibility: 'visible' });
                fitImageOptionCards();
                prepareTextOptionCards().then(function () {
                    fitImageOptionCards();
                    syncPromptTextFontSize(promptType, mode);
                    if (finishOptionGridReveal()) {
                        publishOptionsReady();
                    }
                }).catch(function () {
                    fitImageOptionCards();
                    if (finishOptionGridReveal()) {
                        publishOptionsReady();
                    }
                });
                return;
            }
            $all.css({ display: '', opacity: 1, visibility: 'visible' });
            alignAudioLineWidths();
            shrinkAudioLineText();
            const show = function () {
                if (finishOptionGridReveal()) {
                    publishOptionsReady();
                }
            };
            if (typeof requestAnimationFrame === 'function') requestAnimationFrame(show);
            else setTimeout(show, 0);
        };

        revealOptions();
        return Promise.all(optionPreloadPromises.map(function (promise) {
            return Promise.resolve(promise).catch(function () {
                return {
                    ready: false,
                    audioReady: false,
                    imageReady: false
                };
            });
        })).then(function (results) {
            const normalized = Array.isArray(results) ? results : [];
            const failedWordIds = normalized
                .filter(function (item) { return item && item.ready === false; })
                .map(function (item) { return item.wordId; })
                .filter(function (id) { return !!id; });
            return {
                ready: normalized.every(function (item) { return !item || item.ready !== false; }),
                results: normalized,
                failedWordIds: failedWordIds
            };
        });
    }

    window.LLFlashcards = window.LLFlashcards || {};
    root.LLFlashcards = root.LLFlashcards || {};
    root.LLFlashcards.Selection = {
        getCategoryConfig, getCategoryDisplayMode, getCurrentDisplayMode, getCategoryPromptType, getTargetCategoryName, categoryRequiresAudio, isModeAllowed, isListeningSupportedForCategories, isPracticeSupportedForCategories, isLearningSupportedForCategories, isSelfCheckSupportedForCategories, isGenderSupportedForCategories,
        selectTargetWordAndCategory, fillQuizOptions, wordsConflictForOptions,
        getGenderOptions, normalizeGenderValue, getGenderVisualForOption, buildGenderSymbolMarkup, applyGenderStyleVariables,
        selectLearningModeWord, initializeLearningMode, renderPrompt,
        isWordBlockedFromPromptRounds, isWordAllowedAsWrongAnswerForTarget,
        findPracticeBridgeWord, hasPracticeBridgeWordAvailable
    };

    // legacy exports
    root.getCategoryDisplayMode = getCategoryDisplayMode;
    root.getCurrentDisplayMode = getCurrentDisplayMode;
    root.getCategoryConfig = getCategoryConfig;
    root.getCategoryPromptType = getCategoryPromptType;
})(window);
