const encoder = new TextEncoder();
const ipaSpace = /^[\u0009-\u000d\u0085\p{Z}]+$/u;
const basePhone = /^[\p{Ll}ʕ]/u;

function trimPhpWhitespace(text) {
    return text.replace(/^[ \t\r\n\v\0]+|[ \t\r\n\v\0]+$/g, '');
}

function longestFirst(units) {
    return [...units].sort((left, right) => right.length - left.length);
}

function escapeRegex(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function alternationPattern(units, suffix = '') {
    if (units.length === 0) return suffix ? /./gu : null;
    return new RegExp(longestFirst(units).map(escapeRegex).join('|') + suffix, 'gu');
}

function matchesContext(text, contexts, ends) {
    return !contexts.length || contexts.some(context => (
        context === '' ? text === '' : (ends ? text.endsWith(context) : text.startsWith(context))
    ));
}

function applyIpaReplacement(text, {from, to, precededBy = [], followedBy = [], ignorePreceding = ''}) {
    if (!from) return text;
    if (!precededBy.length && !followedBy.length) return text.replaceAll(from, () => to);

    let result = '';
    let offset = 0;
    for (let start = text.indexOf(from, offset); start !== -1; start = text.indexOf(from, offset)) {
        const end = start + from.length;
        result += text.slice(offset, start);
        let prefix = text.slice(0, start);
        if (ignorePreceding && precededBy.length) {
            const letters = Array.from(prefix);
            while (letters.length && ignorePreceding.includes(letters.at(-1))) letters.pop();
            prefix = letters.join('');
        }
        const eligible = matchesContext(prefix, precededBy, true) && matchesContext(text.slice(end), followedBy, false);
        result += eligible ? to : from;
        offset = end;
    }
    return result + text.slice(offset);
}

const substitutionCost = (left, right) => left === right ? 0 : 100;
const graphemePattern = /\P{M}\p{M}*|\p{M}+/gu;

function graphemes(text, pattern = graphemePattern) {
    return text.match(pattern) ?? [];
}

function similarityScore(length, cost) {
    return length ? Math.round((100 * length - cost) * 100 / length) / 100 : 0;
}

function editDistance(expected, heard, replace) {
    let previous = Array.from({length: heard.length + 1}, (_, index) => index * 100);
    for (let row = 0; row < expected.length; row++) {
        const current = [(row + 1) * 100];
        for (let column = 0; column < heard.length; column++) {
            current.push(Math.min(previous[column + 1] + 100, current[column] + 100,
                previous[column] + replace(expected[row], heard[column], row, column)));
        }
        previous = current;
    }
    return previous[heard.length];
}

function comparePracticeUnits(expected, heard) {
    const cost = editDistance(expected, heard, substitutionCost);
    return {
        score: similarityScore(Math.max(expected.length, heard.length), cost),
        close: expected.length >= 3 && cost === 100,
    };
}

function soundUnitPattern(units) {
    const compounds = [...new Set(units)].filter(unit => Array.from(unit).length > 1);
    return compounds.length ? new RegExp([
        ...longestFirst(compounds).map(unit => escapeRegex(unit) + '(?!\\p{M})'),
        graphemePattern.source,
    ].join('|'), 'gu') : graphemePattern;
}

/** Group only for indexing. Match eligibility comes from explicitly listed pairs. */
function createSoundSimilarity({
    vowelPairs = [], consonantPairs = [], initialPharyngealVowels = [], vowelLetters = '', pharyngeals = [],
    vowelFeatures = {}, consonantFeatures = {},
}) {
    const groups = new Map();
    const costs = new Map();
    const contextual = new Set();
    const pairKey = (left, right) => left + '\0' + right;
    const root = unit => {
        while (groups.has(unit)) unit = groups.get(unit);
        return unit;
    };
    for (const [pairs, cost] of [[vowelPairs, 10], [consonantPairs, 25], [initialPharyngealVowels, 0]]) {
        for (const [left, right] of pairs) {
            const leftRoot = root(left);
            const rightRoot = root(right);
            if (leftRoot !== rightRoot) groups.set(rightRoot, leftRoot);
            for (const key of [pairKey(left, right), pairKey(right, left)]) {
                if (cost === 0) contextual.add(key);
                else costs.set(key, Math.min(costs.get(key) ?? 100, cost));
            }
        }
    }
    const consonantUnits = consonantPairs.flat();
    const featureUnits = Object.keys(consonantFeatures);
    if (!costs.size && !contextual.size && !Object.keys(vowelFeatures).length && !featureUnits.length) return null;
    const unitPattern = soundUnitPattern(consonantUnits);
    const practicePattern = featureUnits.length ? soundUnitPattern([...consonantUnits, ...featureUnits]) : unitPattern;

    const vowels = new Set(vowelLetters);
    const firstVowel = units => units.findIndex(unit => vowels.has(unit));
    const touchesPharyngeal = (units, index) => {
        const prefix = units.slice(0, index).join('');
        const suffix = units.slice(index + 1).join('');
        return pharyngeals.some(marker => prefix.endsWith(marker) || suffix.startsWith(marker));
    };
    function featureCost(left, right) {
        const leftVowel = vowelFeatures[left];
        const rightVowel = vowelFeatures[right];
        if (leftVowel && rightVowel) {
            const steps = Math.abs(leftVowel[0] - rightVowel[0]) + Math.abs(leftVowel[1] - rightVowel[1])
                + Number(leftVowel[2] !== rightVowel[2]);
            return Math.min(95, 10 * Math.max(1, steps));
        }
        const leftConsonant = consonantFeatures[left];
        const rightConsonant = consonantFeatures[right];
        if (!leftConsonant || !rightConsonant) return 100;
        const steps = Math.max(1, Math.abs(leftConsonant[0] - rightConsonant[0])
            + Number(leftConsonant[1] !== rightConsonant[1]) + Number(leftConsonant[2] !== rightConsonant[2]));
        // After two steps, smaller increments keep distant known sounds below a full edit.
        return Math.min(95, 25 * steps, 36 + 7 * steps);
    }

    function costsFor(expected, heard, bounded, graded = false) {
        const firstExpected = bounded && contextual.size ? firstVowel(expected) : -1;
        const firstHeard = bounded && contextual.size ? firstVowel(heard) : -1;
        const contextualAllowed = firstExpected >= 0 && firstHeard >= 0
            && (touchesPharyngeal(expected, firstExpected) || touchesPharyngeal(heard, firstHeard));
        return (left, right, row, column) => {
            if (left === right) return 0;
            const key = pairKey(left, right);
            if (contextualAllowed && row === firstExpected && column === firstHeard && contextual.has(key)) return 0;
            return costs.get(key) ?? (graded ? featureCost(left, right) : 100);
        };
    }

    function match(expected, heard, bounded) {
        const length = expected.length;
        if (length !== heard.length || length > 256 || length < (bounded ? 3 : 4)
            || (!bounded && (expected[0] !== heard[0] || expected.at(-1) !== heard.at(-1)))) return null;
        const replace = costsFor(expected, heard, bounded);
        let total = 0;
        for (let i = 0; i < length; i++) {
            total += replace(expected[i], heard[i], i, i);
            if (total > 50) return null;
        }
        return total;
    }

    return {
        units: text => graphemes(text, unitPattern), practiceUnits: text => graphemes(text, practicePattern),
        signature: units => units.map(root).join('\0'), costsFor, match, canMatch: costs.size > 0 || contextual.size > 0,
    };
}

/** Create an IPA matcher for one wordset's scoring profile. */
export function createZipaMatcher({
    inputSymbols = {},
    tiedPairs,
    ipaReplacements = [],
    ignorableIpaMarks = [],
    lowercaseMap = {},
    closeForms = {},
    confusableGraphemes = {},
    internalJoinedConfusables = [],
    repairableConsonants = '',
    repairableVowels = '',
    openVowelAlternatives = {},
    roundedVowels = [],
    roundedVowelOnsets = '',
    soundSimilarity = {},
} = {}) {
    const validTiedPairs = tiedPairs === undefined ? null : new Set(tiedPairs);
    const confusablesPattern = alternationPattern(Object.keys(confusableGraphemes), '|.');
    const roundedVowelsLongestFirst = longestFirst(roundedVowels);
    const soundComparison = createSoundSimilarity(soundSimilarity);
    const soundMatcher = soundComparison?.canMatch ? soundComparison : null;
    const spellingUnits = soundMatcher?.units ?? graphemes;

    function normalizeIpa(rawIpa) {
        if (typeof rawIpa !== 'string' || rawIpa.length > 256 || /[\uD800-\uDFFF]/u.test(rawIpa)
            || encoder.encode(rawIpa).length > 256) {
            return '';
        }

        let ipa = trimPhpWhitespace(rawIpa);
        if ((ipa.startsWith('[') && ipa.endsWith(']')) || (ipa.startsWith('/') && ipa.endsWith('/'))) {
            ipa = trimPhpWhitespace(ipa.slice(1, -1));
        }

        ipa = Array.from(ipa, symbol => inputSymbols[symbol] ?? symbol).join('');
        ipa = trimPhpWhitespace(ipa.replace(/[\u0009-\u000d\u0085\p{Z}]+/gu, ' '));
        // U+0295 is an IPA letter classified as uncased by newer Unicode versions.
        if (!/^[\p{Ll}\p{Lm}\p{M}ʕːˑ. ]+$/u.test(ipa) || !/[\p{Ll}ʕ]/u.test(ipa)) {
            return '';
        }

        for (const mark of ignorableIpaMarks) ipa = ipa.replaceAll(mark, '');
        if (validTiedPairs) {
            ipa = ipa.replace(/([\p{Ll}\p{Lm}ʕ])((?:(?!͡)\p{M})*)͡+(?=([\p{Ll}\p{Lm}ʕ]))/gu,
                (_tied, left, marks, right) => left + marks + (validTiedPairs.has(left + right) ? '͡' : ''));
        }
        for (const rule of ipaReplacements) {
            ipa = applyIpaReplacement(ipa, rule);
            if (encoder.encode(ipa).length > 256) return '';
        }
        return encoder.encode(ipa).length <= 256 ? ipa : '';
    }

    function normalizeSpelling(spelling) {
        const lowered = Array.from(trimPhpWhitespace(spelling).replace(/[‘’ʼ]/gu, "'"), symbol => lowercaseMap[symbol] ?? symbol).join('').toLowerCase();
        return /^[\p{L}\p{M}'-]+$/u.test(lowered) ? lowered : '';
    }

    function spellingNeighbors(spelling, restrictInternal = false) {
        const graphemes = spelling.match(confusablesPattern) || [];
        const neighbors = new Set();
        graphemes.forEach((grapheme, index) => {
            const replacement = confusableGraphemes[grapheme];
            if (restrictInternal && internalJoinedConfusables.includes(grapheme)
                && (index === 0 || index === graphemes.length - 1)) return;
            if (replacement) {
                const variant = graphemes.slice();
                variant[index] = replacement;
                neighbors.add(variant.join(''));
            }
        });
        return neighbors;
    }

    function spanSource(raw) {
        let text = trimPhpWhitespace(raw);
        if ((text.startsWith('[') && text.endsWith(']')) || (text.startsWith('/') && text.endsWith('/'))) {
            text = trimPhpWhitespace(text.slice(1, -1));
        }
        let compact = '';
        const boundaries = new Set([0]);
        const offsets = [];
        let tied = false;
        for (const symbol of text) {
            const mapped = inputSymbols[symbol] ?? symbol;
            if (ipaSpace.test(mapped)) {
                boundaries.add(compact.length);
                continue;
            }
            if (!mapped) continue;
            if (basePhone.test(mapped)) {
                if (!tied) offsets.push(compact.length);
                tied = false;
            } else if (mapped === '͡' || mapped === '͜') {
                tied = true;
            }
            compact += symbol;
        }
        offsets.push(compact.length);
        boundaries.add(compact.length);
        return {compact, offsets, boundaries};
    }

    function practiceSimilarity(normalizedTranscript, heardSpelling, references, targetSpelling) {
        const phoneUnits = ipa => {
            const {compact, offsets} = spanSource(ipa);
            return offsets.slice(0, -1).map((start, index) => compact.slice(start, offsets[index + 1]));
        };
        const targetKey = normalizeSpelling(targetSpelling.replace(/\s+/gu, ''));
        const heardKey = normalizeSpelling(heardSpelling.replace(/\s+/gu, ''));
        const expected = graphemes(targetKey);
        const heard = graphemes(heardKey);
        if (normalizedTranscript && expected.length && heard.length && expected.length <= 256 && heard.length <= 256) {
            const comparison = comparePracticeUnits(expected, heard);
            if (!soundComparison) return comparison;
            const singleWord = Boolean(normalizeSpelling(targetSpelling) && normalizeSpelling(heardSpelling));
            const weightedExpected = soundComparison.practiceUnits(targetKey);
            const weightedHeard = soundComparison.practiceUnits(heardKey);
            const weights = soundComparison.costsFor(weightedExpected, weightedHeard, singleWord, true);
            const cost = editDistance(weightedExpected, weightedHeard, weights);
            return {...comparison, score: similarityScore(Math.max(weightedExpected.length, weightedHeard.length), cost)};
        }

        const heardPhones = phoneUnits(normalizedTranscript);
        let best = {score: 0, close: false};
        if (!heardPhones.length) return best;
        for (const reference of references) {
            const expectedPhones = phoneUnits(normalizeIpa(reference));
            if (!expectedPhones.length) continue;
            const comparison = comparePracticeUnits(expectedPhones, heardPhones);
            if (comparison.score > best.score || (comparison.score === best.score && comparison.close)) {
                best = comparison;
            }
        }
        return best;
    }

    function addSpanForm(index, form, id, target) {
        if (!form) return;
        if (!index.has(form)) index.set(form, new Map());
        index.get(form).set(id, target);
    }

    function addSoundMatch(best, units, heard, bounded, id, target) {
        const cost = soundMatcher.match(units, heard, bounded);
        if (cost === null || cost > best.cost) return;
        if (cost < best.cost) {
            best.cost = cost;
            best.targets.clear();
        }
        best.targets.set(id, target);
    }

    /** Prepare the wordset once per catalog so a span looks up forms without scanning every card. */
    function createSpanMatcher(references, spellings, display, allowClose) {
        const ipaForms = new Map();
        const spellingForms = new Map();
        const closeIpaForms = new Map();
        const soundForms = new Map();
        let maxPhones = 0;
        const compactSpelling = text => normalizeSpelling(text.replace(/\s+/gu, ''));
        const countPhones = ipa => (ipa.match(/[\p{Ll}ʕ]/gu) ?? []).length;
        for (const [id, variants] of Object.entries(references)) {
            const wordId = Number(id);
            if (!/^[1-9][0-9]*$/.test(id) || !Number.isSafeInteger(wordId) || !Array.isArray(variants)) continue;
            const compact = variants.filter(raw => typeof raw === 'string' && encoder.encode(raw).length <= 256)
                .map(raw => spanSource(raw).compact);
            const forms = new Set(compact.map(normalizeIpa).filter(Boolean));
            const target = forms.values().next().value;
            if (!target) continue;
            for (const form of forms) {
                addSpanForm(ipaForms, form, wordId, target);
                maxPhones = Math.max(maxPhones, countPhones(form));
            }
            for (const raw of compact) maxPhones = Math.max(maxPhones, countPhones(raw));
            const spelling = compactSpelling(spellings[wordId] ?? '');
            addSpanForm(spellingForms, spelling, wordId, target);
            const singleSpelling = soundMatcher && normalizeSpelling(spellings[wordId] ?? '');
            if (singleSpelling) {
                const units = spellingUnits(singleSpelling);
                const key = soundMatcher.signature(units);
                if (!soundForms.has(key)) soundForms.set(key, []);
                soundForms.get(key).push({units, id: wordId, target});
            }
            maxPhones = Math.max(maxPhones, (spelling.match(/\p{L}/gu) ?? []).length);
            const closeForm = closeForms[wordId];
            const closeTarget = allowClose && closeForm ? normalizeIpa(spanSource(closeForm.target).compact) : '';
            if (forms.has(closeTarget)) {
                for (const heard of closeForm.heard) {
                    const form = normalizeIpa(spanSource(heard).compact);
                    addSpanForm(closeIpaForms, form, wordId, closeTarget);
                    maxPhones = Math.max(maxPhones, countPhones(form));
                }
            }
        }

        function identifySpan(raw, bounded, allowSound) {
            const ipa = normalizeIpa(raw);
            if (!ipa) return null;
            const exact = ipaForms.get(ipa);
            if (exact) return {ipa, tier: 0, targets: exact, reason: 'phonemic_match'};
            const rendered = display(raw);
            const spelling = compactSpelling(rendered);
            const written = spellingForms.get(spelling);
            if (written) return {ipa, tier: 1, targets: written, reason: 'orthographic_match'};

            const repairs = new Map();
            const reasons = new Map();
            for (const form of vowelSpellingRepairs(spelling)) {
                for (const [id, target] of spellingForms.get(form) ?? []) repairs.set(id, target);
            }
            for (const [form, reason] of duplicateSpellingRepairs(spelling)) {
                for (const [id, target] of spellingForms.get(form) ?? []) {
                    repairs.set(id, target);
                    reasons.set(id, reason);
                }
            }
            if (repairs.size) return {ipa, tier: 2, targets: repairs, reason: reasons.get(repairs.keys().next().value) ?? 'vowel_variant_match'};
            if (allowSound && soundForms.size) {
                const heard = spellingUnits(normalizeSpelling(rendered));
                const best = {cost: Infinity, targets: new Map()};
                for (const {units, id, target} of soundForms.get(soundMatcher.signature(heard)) ?? []) {
                    addSoundMatch(best, units, heard, bounded, id, target);
                }
                if (best.targets.size) return {
                    ipa, tier: best.cost ? 4 : 3, targets: best.targets,
                    heard: rendered,
                    reason: best.cost ? 'sound_similarity_match' : 'contextual_vowel_match',
                    score: similarityScore(heard.length, best.cost),
                };
            }
            if (!allowClose) return null;

            const close = new Map();
            for (const form of spellingNeighbors(spelling, !bounded)) {
                for (const [id, target] of spellingForms.get(form) ?? []) close.set(id, target);
            }
            for (const [id, target] of closeIpaForms.get(ipa) ?? []) close.set(id, target);
            return close.size ? {ipa, tier: 5, targets: close, heard: rendered, reason: 'close_match'} : null;
        }

        function overlaps(left, right) {
            return left.start < right.end && right.start < left.end;
        }

        function contains(outer, inner) {
            return outer.start <= inner.start && inner.end <= outer.end;
        }

        function resolveSpans(candidates) {
            // A complete full-credit repair can own a shorter exact substring.
            const covers = candidates.filter(span => span.tier < 3 && span.targets.size === 1
                && !candidates.some(other => other.tier <= span.tier && overlaps(span, other)
                    && !contains(span, other) && !contains(other, span)));
            const uncovered = candidates.filter(span => !covers.some(other => span.tier < other.tier
                && other.boundaryCount >= span.boundaryCount && contains(other, span)));
            const reserved = [];
            const matches = [];
            for (let tier = 0; tier < 6; tier++) {
                const eligible = uncovered.filter(span => span.tier === tier && !reserved.some(other => overlaps(span, other)));
                const longest = eligible.filter(span => !eligible.some(other => other !== span && contains(other, span)));
                for (let count = 2; count >= 0; count--) {
                    const peers = longest.filter(span => span.boundaryCount === count && !reserved.some(other => overlaps(span, other)));
                    for (const span of peers) {
                        if (span.targets.size === 1 && !peers.some(other => other !== span && overlaps(span, other))) {
                            matches.push(span);
                        }
                        // Reserve ambiguous spans as well to prevent a weaker match inside them.
                        reserved.push(span);
                    }
                }
            }
            return matches.sort((left, right) => left.start - right.start);
        }

        function locate(raw) {
            if (typeof raw !== 'string' || raw.length > 256 || encoder.encode(raw).length > 256) return [];
            const {compact, offsets, boundaries} = spanSource(raw);
            const candidates = [];
            for (let first = 0; first < offsets.length - 1; first++) {
                const start = offsets[first];
                const limit = Math.min(offsets.length - 1, first + maxPhones + 6);
                for (let last = first + 1; last <= limit; last++) {
                    const end = offsets[last];
                    const boundaryCount = Number(boundaries.has(start)) + Number(boundaries.has(end));
                    const span = compact.slice(start, end);
                    if (last === first + 1 && boundaryCount !== 2 && countPhones(span) < 2) continue;
                    // Avoid a Close match that trims a single phone from a word edge.
                    const allowSound = (boundaries.has(start) || !boundaries.has(offsets[first - 1]))
                        && (boundaries.has(end) || !boundaries.has(offsets[last + 1]));
                    const found = identifySpan(span, boundaryCount === 2, allowSound);
                    if (found) candidates.push({...found, start, end, boundaryCount});
                }
            }

            const matches = resolveSpans(candidates);
            const items = [];
            let offset = 0;
            for (const span of matches) {
                const [id, target] = span.targets.entries().next().value;
                const gap = display(compact.slice(offset, span.start));
                if (gap) {
                    const label = offset ? gap.replace(/\p{L}/u, letter => lowercaseMap[letter] ?? letter.toLowerCase()) : gap;
                    items.push({display: label});
                }
                const close = span.tier >= 4;
                items.push({display: spellings[id], ...(close && span.heard ? {heard: span.heard} : {}), result: {
                    matched: true,
                    word_id: id,
                    bucket: close ? 'close' : 'right',
                    score: span.score ?? (close ? 85 : 100),
                    reason: span.reason,
                    normalized_transcript_text: span.ipa,
                    normalized_target_text: span.tier === 0 ? span.ipa : target,
                }});
                offset = span.end;
            }
            const tail = offset ? display(compact.slice(offset)) : '';
            if (tail) items.push({display: tail.replace(/\p{L}/u, letter => lowercaseMap[letter] ?? letter.toLowerCase())});
            return items;
        }

        return locate;
    }

    function* duplicateSpellingEdits(spelling) {
        for (const {1: letter, index} of spelling.matchAll(/(.)\1+/gu)) {
            const reason = repairableVowels.includes(letter) ? 'duplicate_vowel_match'
                : repairableConsonants.includes(letter) ? 'duplicate_consonant_match' : '';
            if (reason) yield {unit: letter + letter, index, replacement: letter, start: index, close: false, reason};
        }
    }

    function duplicateSpellingRepairs(spelling) {
        const repairs = new Map();
        for (const {unit, index, replacement, reason} of duplicateSpellingEdits(spelling)) {
            repairs.set(spelling.slice(0, index) + replacement + spelling.slice(index + unit.length), reason);
        }
        return repairs;
    }

    function vowelSpellingRepairs(spelling) {
        const letters = Array.from(spelling);
        const repairs = new Set();
        letters.forEach((letter, index) => {
            const remaining = letters.slice(index).join('');
            const unit = roundedVowelsLongestFirst.find(vowel => remaining.startsWith(vowel)) ?? letter;
            const roundsAfterConsonant = index > 0 && roundedVowelOnsets.includes(letters[index - 1])
                && roundedVowels.includes(unit);
            const alternatives = roundsAfterConsonant ? roundedVowels : (openVowelAlternatives[letter] || []);
            for (const replacement of alternatives) {
                if (replacement === unit) continue;
                const variant = letters.slice();
                variant.splice(index, Array.from(unit).length, replacement);
                repairs.add(variant.join(''));
            }
        });
        return repairs;
    }

    /** Score against a complete lesson's reviewed IPA and saved spellings. */
    function scoreIpa(transcript, references, allowClose = false, heardSpelling = '', spellings = {}) {
        const normalized = normalizeIpa(transcript);
        const heard = normalized ? normalizeSpelling(heardSpelling) : '';
        const neighbors = allowClose ? spellingNeighbors(heard) : new Set();
        const repairs = duplicateSpellingRepairs(heard);
        const vowelRepairs = vowelSpellingRepairs(heard);
        const phonemicTargets = new Map();
        const spellingTargets = new Map();
        const repairedTargets = new Map();
        const repairReasons = new Map();
        const closeTargets = new Map();
        const bestSound = {cost: Infinity, targets: new Map()};
        const heardUnits = soundMatcher ? spellingUnits(heard) : [];
        let candidateCount = 0;

        for (const [id, variants] of Object.entries(references ?? {})) {
            const wordId = Number(id);
            if (!/^[1-9][0-9]*$/.test(id) || !Number.isSafeInteger(wordId) || !Array.isArray(variants)) {
                continue;
            }
            const forms = new Set(variants.map(normalizeIpa).filter(Boolean));
            if (forms.size === 0) {
                continue;
            }
            candidateCount += 1;
            if (forms.has(normalized)) {
                phonemicTargets.set(wordId, normalized);
            }
            const target = forms.values().next().value;
            const spelling = heard ? normalizeSpelling(spellings[wordId] || '') : '';
            if (spelling && spelling === heard) {
                spellingTargets.set(wordId, target);
            }
            if (repairs.has(spelling) || vowelRepairs.has(spelling)) {
                repairedTargets.set(wordId, target);
                repairReasons.set(wordId, repairs.get(spelling) || 'vowel_variant_match');
            }
            if (heardUnits.length >= 3 && spelling) {
                addSoundMatch(bestSound, spellingUnits(spelling), heardUnits, true, wordId, target);
            }
            if (neighbors.has(spelling)) {
                closeTargets.set(wordId, target);
            }
            const closeForm = closeForms[wordId];
            if (allowClose && closeForm?.heard.includes(normalized) && forms.has(closeForm.target)) {
                closeTargets.set(wordId, closeForm.target);
            }
        }

        // Choose the deck-wide winner before considering which cards are active.
        const [tier, targets] = [
            ['phonemic_match', phonemicTargets],
            ['orthographic_match', spellingTargets],
            ['spelling_repair', repairedTargets],
            [bestSound.cost ? 'sound_similarity_match' : 'contextual_vowel_match', bestSound.targets],
        ].find(([, matches]) => matches.size) || ['close_match', closeTargets];
        const matchingIds = [...targets.keys()];
        const matched = matchingIds.length === 1;
        const close = tier === 'close_match' || tier === 'sound_similarity_match';
        let reason = 'no_match';
        if (normalized === '') {
            reason = 'invalid_transcript';
        } else if (candidateCount === 0) {
            reason = 'no_references';
        } else if (matched) {
            reason = tier === 'spelling_repair' ? repairReasons.get(matchingIds[0]) : tier;
        } else if (matchingIds.length > 1) {
            reason = 'ambiguous';
        }

        return {
            matched,
            word_id: matched ? matchingIds[0] : null,
            bucket: matched ? (close ? 'close' : 'right') : 'wrong',
            score: matched ? (tier === 'sound_similarity_match' ? similarityScore(heardUnits.length, bestSound.cost)
                : close ? 85 : 100) : 0,
            reason,
            normalized_transcript_text: normalized,
            normalized_target_text: matched ? targets.get(matchingIds[0]) : '',
            candidate_count: candidateCount,
            matching_word_ids: matchingIds,
        };
    }

    function resolveInactiveCompetitor(result, activeIds, references, compact = false) {
        if (result.reason !== 'phonemic_match' || !result.matched || activeIds.includes(result.word_id)) return result;

        const normalize = compact ? raw => normalizeIpa(spanSource(raw).compact) : normalizeIpa;
        let alternate;
        for (const id of activeIds) {
            const entry = closeForms[id];
            if (entry?.inactiveCompetitorWordId !== result.word_id
                || !entry.heard.some(raw => normalize(raw) === result.normalized_transcript_text)) continue;
            const target = normalize(entry.target);
            if (!target || !references[id]?.some(raw => normalize(raw) === target)) continue;
            if (alternate) return result;
            alternate = {...result, word_id: id, matching_word_ids: [id], bucket: 'close', score: 85,
                reason: 'close_match', normalized_target_text: target};
        }
        return alternate ?? result;
    }

    return {normalizeIpa, scoreIpa, createSpanMatcher, practiceSimilarity, resolveInactiveCompetitor};
}
