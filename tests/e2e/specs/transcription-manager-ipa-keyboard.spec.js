const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const ipaKeyboardAdminSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/ipa-keyboard-admin.js'),
  'utf8'
);
const ipaKeyboardAdminCss = fs.readFileSync(
  path.resolve(__dirname, '../../../css/ipa-keyboard-admin.css'),
  'utf8'
);

function buildMarkup() {
  return `
    <div class="ll-ipa-admin" data-ll-initial-tab="search">
      <select id="ll-ipa-wordset">
        <option value="7" selected>IPA Wordset</option>
      </select>
      <div id="ll-ipa-admin-status" aria-live="polite"></div>

      <button type="button" data-ll-tab-trigger="search" aria-selected="true">Search</button>

      <section data-ll-tab-panel="search">
        <label for="ll-ipa-search-query">Search</label>
        <input id="ll-ipa-search-query" type="search" value="" />

        <label for="ll-ipa-search-scope">Scope</label>
        <select id="ll-ipa-search-scope">
          <option value="both" selected>Both</option>
          <option value="written">Written</option>
          <option value="transcription">Transcription</option>
        </select>

        <label>
          <input id="ll-ipa-search-issues-only" type="checkbox" />
          Issues only
        </label>
        <label>
          <input id="ll-ipa-search-review-only" type="checkbox" />
          Review only
        </label>
        <label>
          <input id="ll-ipa-search-exact-transcription" type="checkbox" />
          Exact
        </label>

        <button type="button" id="ll-ipa-search-btn">Search</button>
        <div id="ll-ipa-search-summary"></div>
        <div id="ll-ipa-search-rules"></div>
        <div id="ll-ipa-search-results"></div>
      </section>
    </div>
  `;
}

test('IPA keyboard edits stay local until the illegal-symbol refresh saves and preserves them', async ({ page }) => {
  const origin = 'https://ipa-keyboard.test';
  await page.route(origin + '/', route => route.fulfill({ contentType: 'text/html', body: buildMarkup() }));
  await page.goto(origin + '/', { waitUntil: 'domcontentloaded' });
  await page.setViewportSize({ width: 1100, height: 900 });
  await page.addScriptTag({ content: jquerySource });
  await page.addStyleTag({ content: ipaKeyboardAdminCss });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    const baseRecording = {
      recording_id: 101,
      word_id: 55,
      word_text: 'Test word',
      word_translation: 'Test translation',
      word_edit_link: '',
      recording_text: 'test',
      recording_translation: '',
      recording_ipa: 'te',
      categories: [],
      issues: [],
      ignored_issues: [],
      issue_count: 0,
      ignored_issue_count: 0,
      needs_review: true,
      review_fields: {
        recording_text: false,
        recording_ipa: true
      },
      review_note: '',
      image: {},
      audio_url: '',
      audio_label: 'Play recording'
    };

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: false,
        review_only: false,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llTranscriptionKeyboardMock = {
      illegalSymbols: [],
      postCalls: []
    };

    function buildTranscription() {
      const illegal = window.__llTranscriptionKeyboardMock.illegalSymbols.slice();
      const filterSymbols = (symbols) => symbols.filter((symbol) => !illegal.some((entry) => symbol.includes(entry)));

      return {
        mode: 'ipa',
        symbols_column_label: 'Pronunciation',
        common_chars: [],
        common_chars_label: '',
        modifier_chars: ['ʰ', 'ʲ', 'ʷ', 'ː', '\u0325', '\u032A', '\u0306', '\u0361'],
        modifier_chars_label: 'Diacritics and signs',
        wordset_chars_label: 'Wordset symbols',
        keyboard_symbols: filterSymbols(['qʰ', 'dʲ', 'tʷ', 'aː', 't͡ʃ', 'ɛ', 'ʃ', 'ɬ', 'ʔ', 'ǂ']),
        keyboard_groups: [
          {
            key: 'signs',
            label: 'Diacritics and signs',
            symbols: filterSymbols(['ʰ', 'ʲ', 'ʷ', 'ː', '\u0325', '\u032A', '\u0306', '\u0361', 'ʔ'])
          },
          {
            key: 'affricates',
            label: 'Affricates and tie bars',
            symbols: filterSymbols(['t͡ʃ'])
          },
          {
            key: 'vowels',
            label: 'Vowels',
            symbols: filterSymbols(['ɛ'])
          },
          {
            key: 'consonants',
            label: 'Consonants',
            symbols: filterSymbols(['ʃ'])
          },
          {
            key: 'rare',
            label: 'Rare symbols',
            symbols: filterSymbols(['ɬ'])
          },
          {
            key: 'other',
            label: 'Other symbols',
            symbols: filterSymbols(['ǂ'])
          }
        ],
        symbol_details: {
          'ʰ': { display: 'ʰ', label: 'aspiration modifier' },
          'ʲ': { display: 'ʲ', label: 'palatalization modifier' },
          'ʷ': { display: 'ʷ', label: 'labialization modifier' },
          'ː': { display: 'ː', label: 'long sound marker' },
          '\u0325': { display: '◌\u0325', label: 'devoicing diacritic' },
          '\u032A': { display: '◌\u032A', label: 'dental diacritic' },
          '\u0306': { display: '◌\u0306', label: 'extra-short diacritic' },
          '\u0361': { display: '◌\u0361◌', label: 'tie bar' },
          't͡ʃ': { display: 't͡ʃ', label: 'voiceless postalveolar affricate' },
          'ɛ': { display: 'ɛ', label: 'open-mid front unrounded vowel' },
          'ʃ': { display: 'ʃ', label: 'voiceless postalveolar fricative' },
          'ɬ': { display: 'ɬ', label: 'voiceless alveolar lateral fricative' },
          'ǂ': { display: 'ǂ', label: 'alveolar click' },
          'ʔ': { display: 'ʔ', label: 'glottal stop' }
        },
        illegal_symbols: window.__llTranscriptionKeyboardMock.illegalSymbols.slice(),
        keyboard_aria_label: 'IPA symbols'
      };
    }

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llTranscriptionKeyboardMock.postCalls.push({
        url: String(url || ''),
        action: String(requestData.action || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'IPA Wordset'
              },
              transcription: buildTranscription(),
              results: [clone(baseRecording)],
              total_matches: 1,
              shown_count: 1,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 1,
              issues_only: false,
              review_only: false,
              exact_transcription: false,
              can_edit: true,
              validation_config: {
                supports_rules: true,
                builtin_rules: [],
                custom_rules: []
              }
            }
          });
          return;
        }

        if (requestData.action === 'll_tools_update_ipa_keyboard_recording') {
          baseRecording.recording_text = String(requestData.recording_text || '');
          baseRecording.recording_ipa = String(requestData.recording_ipa || '');
          deferred.resolve({
            success: true,
            data: { recording: clone(baseRecording) }
          });
          return;
        }

        if (requestData.action === 'll_tools_flag_ipa_keyboard_illegal_symbol') {
          const symbol = String(requestData.symbol || '');
          if (symbol && !window.__llTranscriptionKeyboardMock.illegalSymbols.includes(symbol)) {
            window.__llTranscriptionKeyboardMock.illegalSymbols.push(symbol);
          }
          deferred.resolve({
            success: true,
            data: {
              symbol,
              illegal_symbols: window.__llTranscriptionKeyboardMock.illegalSymbols.slice(),
              rescanned_count: 1,
              transcription: buildTranscription(),
              validation_config: {
                supports_rules: true,
                builtin_rules: [],
                custom_rules: []
              }
            }
          });
          return;
        }

        deferred.reject(new Error('Unexpected action: ' + String(requestData.action || '')));
      }, 0);

      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  const ipaInput = page.locator('.ll-ipa-search-ipa-input').first();
  await expect(ipaInput).toHaveValue('te');

  await ipaInput.evaluate((input) => {
    input.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, button: 0 }));
    input.focus();
    input.setSelectionRange(0, 2, 'forward');
    document.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, button: 0 }));
  });
  await expect(page.locator('[data-ll-ipa-inline-keyboard]')).toHaveCount(1);
  await expect(page.locator('[data-ll-ipa-inline-keyboard-wrap]')).toHaveCSS('position', 'fixed');
  await expect.poll(async () => ipaInput.evaluate((input) => [input.selectionStart, input.selectionEnd])).toEqual([0, 2]);
  await expect(page.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as reviewed');
  const stickyKeyboardLayout = await page.locator('.ll-ipa-search-ipa-cell').first().evaluate((cell) => {
    const input = cell.querySelector('.ll-ipa-search-ipa-input');
    const keyboard = document.querySelector('[data-ll-ipa-inline-keyboard-wrap]');
    const inputRect = input ? input.getBoundingClientRect() : null;
    const keyboardRect = keyboard ? keyboard.getBoundingClientRect() : null;
    return {
      keyboardInsideCell: !!(keyboard && cell.contains(keyboard)),
      inputAboveKeyboard: !!(inputRect && keyboardRect && inputRect.bottom <= keyboardRect.top - 6),
      bodyPadded: document.body.classList.contains('ll-ipa-keyboard-open')
    };
  });
  expect(stickyKeyboardLayout.keyboardInsideCell).toBe(false);
  expect(stickyKeyboardLayout.inputAboveKeyboard).toBe(true);
  expect(stickyKeyboardLayout.bodyPadded).toBe(true);
  await expect(page.locator('.ll-ipa-inline-keyboard-label').first()).toHaveText('Diacritics and signs');
  const keyboardTableLayout = await page.locator('[data-ll-ipa-inline-keyboard]').evaluate((keyboard) => {
    const keyboardStyle = window.getComputedStyle(keyboard);
    return {
      borderTopWidth: keyboardStyle.borderTopWidth,
      borderTopStyle: keyboardStyle.borderTopStyle,
      rowGap: keyboardStyle.rowGap,
      groups: Array.from(keyboard.querySelectorAll('.ll-ipa-inline-keyboard-group')).map((group) => {
        const label = group.querySelector('.ll-ipa-inline-keyboard-label');
        const row = group.querySelector('.ll-ipa-inline-keyboard-row');
        const groupRect = group.getBoundingClientRect();
        const keyboardRect = keyboard.getBoundingClientRect();
        const rowRect = row.getBoundingClientRect();
        const labelStyle = window.getComputedStyle(label);
        const groupStyle = window.getComputedStyle(group);
        return {
          sectionOffset: Math.round(groupRect.left - keyboardRect.left),
          contentOffset: Math.round(rowRect.left - groupRect.left),
          sectionBorderWidth: groupStyle.borderBottomWidth,
          labelDividerWidth: labelStyle.borderRightWidth
        };
      })
    };
  });
  expect(keyboardTableLayout.borderTopWidth).toBe('1px');
  expect(keyboardTableLayout.borderTopStyle).toBe('solid');
  expect(keyboardTableLayout.rowGap).toBe('0px');
  for (const group of keyboardTableLayout.groups) {
    expect(group.sectionOffset).toBe(keyboardTableLayout.groups[0].sectionOffset);
    expect(group.contentOffset).toBe(keyboardTableLayout.groups[0].contentOffset);
    expect(group.sectionBorderWidth).toBe('1px');
    expect(group.labelDividerWidth).toBe('1px');
  }
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ʰ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ʲ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ʷ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ː"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[title="devoicing diacritic"]')).toHaveText('◌\u0325');
  await expect(page.locator('.ll-ipa-inline-key[title="dental diacritic"]')).toHaveText('◌\u032A');
  await expect(page.locator('.ll-ipa-inline-key[title="extra-short diacritic"]')).toHaveText('◌\u0306');
  await expect(page.locator('.ll-ipa-inline-key[title="tie bar"]')).toHaveText('◌\u0361◌');
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ʔ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Common IPA symbols' })).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Affricates and tie bars' })).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Vowels' })).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Consonants' })).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Rare symbols' })).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Other symbols' })).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-keyboard-optional-toggle')).toHaveAttribute('aria-expanded', 'false');
  await expect(page.locator('.ll-ipa-inline-keyboard-optional-toggle')).toHaveText('Show Rare symbols / Other symbols');
  await page.locator('.ll-ipa-inline-keyboard-optional-toggle').click();
  await expect(page.locator('.ll-ipa-inline-keyboard-optional-toggle')).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Rare symbols' })).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Other symbols' })).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="qʰ"]')).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="dʲ"]')).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="tʷ"]')).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="aː"]')).toHaveCount(0);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ɬ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ǂ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="t͡ʃ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ɛ"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-key[data-ipa-char="ʃ"]')).toHaveAttribute('title', 'voiceless postalveolar fricative');

  await ipaInput.evaluate((input) => input.setSelectionRange(input.value.length, input.value.length));
  await ipaInput.type('ı');
  await expect(ipaInput).toHaveValue('teɪ');

  await page.locator('.ll-ipa-inline-key[data-ipa-char="ʰ"]').click();
  await expect(ipaInput).toHaveValue('teɪʰ');
  expect(await page.evaluate(() => (
    window.__llTranscriptionKeyboardMock.postCalls.map((call) => call.action)
  ))).toEqual(['ll_tools_search_ipa_keyboard_recordings']);

  page.once('dialog', async (dialog) => {
    await dialog.accept();
  });
  await page.locator('.ll-ipa-inline-key[data-ipa-char="ʃ"]').click({ button: 'right' });
  await expect(page.locator('.ll-ipa-symbol-menu-action')).toHaveText('Flag as illegal symbol');
  await page.locator('.ll-ipa-symbol-menu-action').click();
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Symbol marked illegal and checks rescanned.');

  const actions = await page.evaluate(() => {
    return window.__llTranscriptionKeyboardMock.postCalls.map(function (call) {
      return call.action;
    });
  });

  expect(actions).toEqual([
    'll_tools_search_ipa_keyboard_recordings',
    'll_tools_flag_ipa_keyboard_illegal_symbol',
    'll_tools_update_ipa_keyboard_recording',
    'll_tools_search_ipa_keyboard_recordings'
  ]);
  expect(await page.evaluate(() => (
    window.__llTranscriptionKeyboardMock.postCalls
      .filter((call) => call.action === 'll_tools_update_ipa_keyboard_recording')
      .map((call) => ({
        recordingId: call.data.recording_id,
        text: call.data.recording_text,
        ipa: call.data.recording_ipa
      }))
  ))).toEqual([{ recordingId: 101, text: 'test', ipa: 'teɪʰ' }]);
  await expect(ipaInput).toHaveValue('teɪʰ');

  await page.keyboard.press('Escape');
  await expect(page.locator('[data-ll-ipa-inline-keyboard-wrap]')).toHaveCount(0);
  await page.setViewportSize({ width: 420, height: 340 });
  await ipaInput.click();
  await expect(page.locator('[data-ll-ipa-inline-keyboard-wrap]')).toHaveCount(1);
  await expect(page.locator('[data-ll-ipa-keyboard-compact="1"]')).toHaveCount(1);
  await expect(page.locator('.ll-ipa-inline-keyboard-label', { hasText: 'Rare symbols' })).toHaveCount(0);
  const compactKeyboardLayout = await page.locator('.ll-ipa-search-ipa-input').first().evaluate((input) => {
    const keyboard = document.querySelector('[data-ll-ipa-inline-keyboard-wrap]');
    const inputRect = input.getBoundingClientRect();
    const keyboardRect = keyboard ? keyboard.getBoundingClientRect() : null;
    return !!(keyboardRect && inputRect.bottom <= keyboardRect.top - 6);
  });
  expect(compactKeyboardLayout).toBe(true);
});
