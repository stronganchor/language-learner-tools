import assert from 'node:assert/strict';
import test from 'node:test';
import {createZipaMatcher} from '../js/zipa/zipa-phonemic-matcher.mjs';
import {createOrthographicDisplay} from '../js/zipa/zipa-orthographic-display.mjs';

function fixture(cards, profile = {}, allowClose = true) {
    const matcher = createZipaMatcher(profile);
    const references = Object.fromEntries(cards.map(card => [card.id, [card.ipa, ...(card.ipaVariants ?? [])]]));
    const titles = Object.fromEntries(cards.map(card => [card.id, card.title]));
    const display = createOrthographicDisplay(cards, matcher, profile);
    return matcher.createSpanMatcher(references, titles, display, allowClose);
}

function credits(items) {
    return items.flatMap(item => item.result ? [[item.display, item.result.bucket]] : []);
}

test('practice similarity compares rendered graphemes and falls back to tied IPA phones', () => {
    const matcher = createZipaMatcher({ignorableIpaMarks: ['̪']});
    const reference = ['d̪͡ʒɨnawɨɾ'];
    const input = matcher.normalizeIpa('ʒɨnawɨɾ');
    assert.deepEqual(matcher.practiceSimilarity(input, 'Jınawır', reference, 'Cınawır'), {score: 85.71, close: true});
    assert.deepEqual(matcher.practiceSimilarity(input, 'Jına wır', reference, 'Cınawır'), {score: 85.71, close: true});
    assert.deepEqual(matcher.practiceSimilarity(input, '', reference, 'Cınawır'), {score: 85.71, close: true});
    assert.deepEqual(matcher.practiceSimilarity('ʒɨnazɨɾ', 'Jınazır', reference, 'Cınawır'), {score: 71.43, close: false});
});

test('practice similarity distinguishes one-step and more distant sound substitutions', () => {
    const profile = {
        soundSimilarity: {
            consonantPairs: [['v', 'b']],
            vowelPairs: [['a', 'e']],
            consonantFeatures: {
                b: [0, 'stop', true],
                f: [0, 'fricative', false],
                v: [0, 'fricative', true],
                q: [5, 'stop', false],
                "'h": [6, 'fricative', false],
            },
            vowelFeatures: {
                i: [0, 0, false],
                e: [2, 0, false],
                a: [6, 2, false],
            },
        },
        displayRules: {phones: {b: 'b', f: 'f', v: 'v', q: 'q', ħ: "'h", o: 'o', r: 'r'}},
    };
    const matcher = createZipaMatcher(profile);
    for (const [ipa, heard, target, expectedScore] of [
        ['bor', 'Bor', 'Vor', 91.67],
        ['for', 'For', 'Vor', 91.67],
        ['for', 'For', 'Bor', 83.33],
        ['qor', 'Qor', 'Bor', 74],
        ['ħor', "'Hor", 'Bor', 69.33],
        ['mor', 'Mor', 'Bor', 66.67],
        ['ber', 'Ber', 'Bir', 93.33],
        ['bar', 'Bar', 'Bir', 73.33],
        ['ber', 'Ber', 'Bar', 96.67],
    ]) {
        assert.equal(matcher.practiceSimilarity(ipa, heard, [], target).score, expectedScore, heard + ' / ' + target);
    }
    const cards = [{id: 1, title: 'Vor', ipa: 'vor'}];
    const matchStack = fixture(cards, profile);
    assert.deepEqual(credits(matchStack('bor')), [['Vor', 'close']]);
    assert.equal(matchStack('bor')[0].result.score, 91.67);
    for (const ipa of ['for', 'qor', 'ħor']) {
        assert.deepEqual(credits(matchStack(ipa)), []);
    }
    assert.deepEqual(credits(fixture([...cards, {id: 2, title: 'Bor', ipa: 'bor'}], profile)('bor')),
        [['Bor', 'right']]);
});

test('configured sound differences receive proportional credit and preserve exact ownership', () => {
    const profile = {
        soundSimilarity: {
            vowelPairs: [['â', 'a'], ['â', 'e']],
            consonantPairs: [['k', 'q'], ['s', 'z']],
            initialPharyngealVowels: [['â', 'a'], ['â', 'e']],
            vowelLetters: 'aâei',
            pharyngeals: ["'h", "'"],
        },
    };
    const matcher = createZipaMatcher(profile);
    const references = {41: ['xabatkar']};
    const titles = {41: 'Xabatkar'};
    for (const allowClose of [false, true]) {
        const result = matcher.scoreIpa('xæbætqar', references, allowClose, 'Xâbâtqar', titles);
        assert.equal(result.bucket, 'close');
        assert.equal(result.score, 94.38);
        assert.equal(matcher.scoreIpa('xæbætmar', references, allowClose, 'Xâbâtmar', titles).matched, false);
    }
    assert.deepEqual(matcher.practiceSimilarity('xæbætmar', 'Xâbâtmar', references[41], titles[41]),
        {score: 85, close: false});

    const scoreVowel = (ipa, heard, title) => matcher.scoreIpa(ipa, {41: ['ħaş']}, false, heard, {41: title});
    assert.equal(scoreVowel('ħæş', "'Hâş", "'Haş").bucket, 'right');
    assert.equal(scoreVowel('ħæş', "'Hâş", "'Heş").bucket, 'right');
    assert.equal(scoreVowel('hæş', 'Hâş', 'Haş').bucket, 'close');
    assert.equal(scoreVowel('paħæş', "Pa'hâş", "Pa'haş").bucket, 'close');
    const exact = matcher.scoreIpa('xæbætqar', {...references, 42: ['xæbætqar']}, true,
        'Xâbâtqar', {...titles, 42: 'Xâbâtqar'});
    assert.equal(exact.word_id, 42);
    const ambiguous = matcher.scoreIpa('xæbætqar', {...references, 42: ['xɛbɛtkar']}, false,
        'Xâbâtqar', {...titles, 42: 'Xebetkar'});
    assert.equal(ambiguous.reason, 'ambiguous');
});

test('weighted similarity matches an embedded word without requiring ZIPA to insert spaces', () => {
    const cards = [{id: 41, title: 'Xabatkar', ipa: 'xabatkar'}, {id: 42, title: 'Sina', ipa: 'sina'}];
    const profile = {
        soundSimilarity: {
            vowelPairs: [['â', 'a']],
            consonantPairs: [['k', 'q']],
        },
        displayRules: {phones: {x: 'x', a: 'a', æ: 'â', b: 'b', t: 't', k: 'k', q: 'q', r: 'r', s: 's', i: 'i', n: 'n'}},
    };
    for (const allowClose of [false, true]) {
        const items = fixture(cards, profile, allowClose)('sinaɬɔŋxæbætqar');
        assert.deepEqual(credits(items), [['Sina', 'right'], ['Xabatkar', 'close']]);
        assert.deepEqual(items.map(({display, heard}) => ({display, heard})), [
            {display: 'Sina', heard: undefined}, {display: 'Xabatkar', heard: 'Xâbâtqar'},
        ]);
        assert.equal(items.at(-1).result.score, 94.38);
    }
});

test('weighted consonants can be written with more than one character', () => {
    const profile = {
        soundSimilarity: {
            consonantPairs: [['h', "'h"]],
            initialPharyngealVowels: [['â', 'a']],
            vowelLetters: 'aâ',
            pharyngeals: ["'h"],
        },
        displayRules: {phones: {h: 'h', ħ: "'h", æ: 'â', a: 'a', ʃ: 'ş'}},
    };
    const matcher = createZipaMatcher(profile);
    const titles = {1: '‘Hâş'};
    const references = {1: ['ħæʃ']};
    for (const allowClose of [false, true]) {
        const result = matcher.scoreIpa('haʃ', references, allowClose, 'Haş', titles);
        assert.equal(result.bucket, 'close');
        assert.equal(result.score, 91.67);
        const reverse = matcher.scoreIpa('ħæʃ', {1: ['hæʃ']}, allowClose, "'Hâş", {1: 'Hâş'});
        assert.equal(reverse.bucket, 'close');
        assert.equal(reverse.score, 91.67);
    }
    assert.deepEqual(matcher.practiceSimilarity('mæʃ', 'Mâş', references[1], titles[1]),
        {score: 66.67, close: false});
    assert.deepEqual(credits(fixture([{id: 1, ipa: 'ħæʃ', title: titles[1]}], profile)('hæʃ hæʃ')),
        [[titles[1], 'close'], [titles[1], 'close']]);
});

test('an inactive exact competitor permits only its configured Close fallback', () => {
    const profile = {closeForms: {1: {
        target: 'miɾt͡ʃɨk', heard: ['miɾt͡ʃik'], inactiveCompetitorWordId: 2,
    }}};
    const matcher = createZipaMatcher(profile);
    const references = {1: ['miɾt͡ʃɨk'], 2: ['miɾt͡ʃik', 'mirt͡ʃik'], 3: ['masɪ']};
    const titles = {1: 'Mirçık', 2: 'Mirçik', 3: 'Mase'};
    const score = raw => matcher.scoreIpa(raw, references, true, '', titles);
    const exact = score('miɾt͡ʃik');
    const close = matcher.resolveInactiveCompetitor(exact, [1], references);
    assert.deepEqual([close.word_id, close.bucket, close.score], [1, 'close', 85]);
    assert.equal(matcher.resolveInactiveCompetitor(exact, [1, 2], references), exact);
    assert.equal(matcher.resolveInactiveCompetitor(exact, [3], references), exact);
    const unlisted = score('mirt͡ʃik');
    assert.equal(matcher.resolveInactiveCompetitor(unlisted, [1], references), unlisted);
    const ambiguous = matcher.scoreIpa('miɾt͡ʃik', {...references, 4: ['miɾt͡ʃik']});
    assert.equal(matcher.resolveInactiveCompetitor(ambiguous, [1], references), ambiguous);
    const display = createOrthographicDisplay(Object.entries(references).map(([id, [ipa]]) => ({id: Number(id), ipa, title: titles[id]})), matcher);
    const spans = matcher.createSpanMatcher(references, titles, display, true)('miɾt͡ʃikmasɪ');
    assert.deepEqual(spans.map(({result}) => matcher.resolveInactiveCompetitor(result, [1, 3], references, true).word_id), [1, 3]);
});

test('weighted spans cannot drop one edge phone to turn a different word into a match', () => {
    const find = fixture([{id: 41, title: 'Tire', ipa: 'tirɛ'}], {
        soundSimilarity: {vowelPairs: [['i', 'ı']]},
        displayRules: {
            phones: {t: 't', i: 'i', ɨ: 'ı', r: 'r', ɛ: 'e', m: 'm'},
            finalPhones: {ɨ: 'e'},
        },
    });
    assert.deepEqual(credits(find('tɨrɨm')), []);
    assert.deepEqual(credits(find('mtɨrɨ')), []);
    assert.deepEqual(credits(find('tɨrɨ')), [['Tire', 'close']]);
});

test('an entire word can survive invalid word breaks and unrenderable noise on both sides', () => {
    const find = fixture([{id: 41, title: 'Mefte', ipa: 'mɛft̪ʰɪ'}], {
        inputSymbols: {'ɪ': 'ɨ', '▁': ' '},
        ignorableIpaMarks: ['̪'],
        ipaReplacements: [{from: 'ʰ', to: '', precededBy: ['t']}],
        displayRules: {phones: {m: 'm', ɛ: 'e', f: 'f', t: 't', ɨ: 'ı'}, finalPhones: {ɨ: 'e'}},
    });
    for (const ipa of ['ɬɔŋmɛftɨɬɔŋ', 'ɬɔŋ m ɛ f t̪ ʰ ɪ ɬɔŋ', 'ɬɔŋmɛf▁tɨɬɔŋ', 'ɬɔŋmɛftɛɬɔŋ']) {
        assert.deepEqual(credits(find(ipa)), [['Mefte', 'right']], ipa);
    }
    assert.deepEqual(credits(find('ɬɔŋɬɔŋ')), []);
});

test('each recovered word uses its own spelling repairs and Close rules', () => {
    const cards = [
        {id: 41, title: 'Cwel', ipa: 'cwel'},
        {id: 42, title: 'Dara', ipa: 'dara'},
        {id: 43, title: 'Tora', ipa: 'tora'},
    ];
    const profile = {
        repairableConsonants: 'w',
        openVowelAlternatives: {'â': ['a']},
        confusableGraphemes: {d: 't'},
        displayRules: {phones: Object.fromEntries(Array.from('cweldaort').map(letter => [letter, letter]).concat([['ɒ', 'â']]))},
    };
    const transcript = 'ɬɔŋc ww elɬɔŋdɒraɬɔŋdoraɬɔŋ';
    const items = fixture(cards, profile)(transcript);
    assert.deepEqual(credits(items), [
        ['Cwel', 'right'], ['Dara', 'right'], ['Tora', 'close'],
    ]);
    assert.equal(items.at(-1).heard, 'Dora');
    assert.deepEqual(credits(fixture(cards, profile, false)(transcript)), [
        ['Cwel', 'right'], ['Dara', 'right'],
    ]);
});

test('the longest exact span owns a known phrase and ambiguity stays local', () => {
    const cards = [
        {id: 31, title: 'Mula', ipa: 'mula'},
        {id: 32, title: 'Noka', ipa: 'noka'},
        {id: 33, title: 'Mula Noka', ipa: 'mula noka'},
        {id: 34, title: 'Tela', ipa: 'tela'},
    ];
    const transcript = 'ɬɔŋmu la no kaɬɔŋte laɬɔŋ';
    assert.deepEqual(credits(fixture(cards)(transcript)), [['Mula Noka', 'right'], ['Tela', 'right']]);
    assert.deepEqual(credits(fixture([...cards, {id: 35, title: 'Moula Noka', ipa: 'mulanoka'}])(transcript)), [
        ['Tela', 'right'],
    ]);
});

test('an unselected overlapping spelling cannot hide an adjacent Close match', () => {
    const find = fixture([
        {id: 41, title: 'Wisna', ipa: 'wisna'},
        {id: 42, title: 'Nak', ipa: 'nak'},
        {id: 43, title: 'Kerra', ipa: 'kerra'},
    ], {
        confusableGraphemes: {r: 'rr'},
        displayRules: {phones: {w: 'w', i: 'i', s: 's', n: 'n', a: 'a', c: 'k', e: 'e', r: 'r'}},
    });
    assert.deepEqual(credits(find('wisnacera')), [['Wisna', 'right'], ['Kerra', 'close']]);
});

test('a complete spelling repair protects the word from a shorter exact substring', () => {
    const find = fixture([
        {id: 41, title: 'Cwel', ipa: 'cwel'},
        {id: 42, title: 'Wel', ipa: 'wel'},
    ], {
        repairableConsonants: 'w',
        displayRules: {phones: {c: 'c', w: 'w', e: 'e', l: 'l'}},
    });
    for (const ipa of ['ɬɔŋcwwelɬɔŋ', 'ɬɔŋ c w w e l ɬɔŋ']) {
        assert.deepEqual(credits(find(ipa)), [['Cwel', 'right']], ipa);
    }
});
