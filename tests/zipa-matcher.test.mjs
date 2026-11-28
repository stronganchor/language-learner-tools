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
    assert.deepEqual(credits(fixture(cards, profile)(transcript)), [
        ['Cwel', 'right'], ['Dara', 'right'], ['Tora', 'close'],
    ]);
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
