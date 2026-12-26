const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const ipaKeyboardAdminSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/ipa-keyboard-admin.js'),
  'utf8'
);
const wordEditModalSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/word-edit-modal.js'),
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
        <option value="7" selected>Regression Wordset</option>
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

function buildSummaryMarkup() {
  return `
    <div class="ll-ipa-admin" data-ll-initial-tab="symbols">
      <select id="ll-ipa-wordset">
        <option value="7" selected>Regression Wordset</option>
      </select>
      <div id="ll-ipa-admin-status" aria-live="polite"></div>

      <button type="button" data-ll-tab-trigger="symbols" aria-selected="true">Symbols</button>
      <button type="button" data-ll-tab-trigger="map" aria-selected="false">Map</button>

      <section data-ll-tab-panel="symbols">
        <h2 id="ll-ipa-symbols-heading">IPA Special Characters</h2>
        <p id="ll-ipa-symbols-description"></p>
        <label id="ll-ipa-add-label" for="ll-ipa-add-input">Add symbols</label>
        <input id="ll-ipa-add-input" type="text" />
        <button id="ll-ipa-add-btn" type="button">Add</button>
        <div id="ll-ipa-symbols"></div>
      </section>

      <section data-ll-tab-panel="map" hidden>
        <h2 id="ll-ipa-letter-map-heading">Letter to IPA Map</h2>
        <p id="ll-ipa-letter-map-description"></p>
        <div id="ll-ipa-letter-map"></div>
      </section>
    </div>
  `;
}

async function mountSearchTransitionFixture(page, options = {}) {
  await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<html><body></body></html>' }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup()
    .replace('</select>', '<option value="8">Other wordset</option></select>')
    .replace('<section data-ll-tab-panel="search">', '<button data-ll-tab-trigger="symbols">Symbols</button><section data-ll-tab-panel="symbols" hidden><div id="ll-ipa-symbols"></div></section><section data-ll-tab-panel="search">'));
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate(options => {
    localStorage.clear();
    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php', nonce: 'nonce', selectedWordsetId: 7, initialTab: 'search',
      searchReadTimeoutMs: options.timeoutMs || 60000,
      internalNotes: { enabled: true, action: 'll_tools_save_internal_review_note', nonce: 'note-nonce', saveDelayMs: 3000, i18n: {} },
      i18n: { searchRetry: 'Retry' }
    };
    const mock = window.__llSearchTransitions = { calls: [], reads: [], writes: [], holdReads: false,
      text: options.initialText || 'Original', ipa: options.initialIpa || 'original ipa', note: '',
      reviewFields: { recording_text: true, recording_ipa: !!options.pendingIpa } };
    const recording = (wordsetId = 7) => ({
      recording_id: wordsetId === 7 ? 101 : 201, word_id: wordsetId === 7 ? 55 : 65,
      word_text: options.title ?? ('Word ' + wordsetId), word_translation: options.translation,
      recording_text: mock.text, recording_ipa: mock.ipa,
      categories: [], ignored_issues: [], image: {},
      issues: options.suggestion && options.suggestion !== mock.text ? [{
        code: 'orthography_mismatch', rule_key: 'builtin:orthography_mismatch', type: 'builtin',
        orthography_mismatch: { actual_text: mock.text, suggested_text: options.suggestion,
          canonical_suggested_text: options.suggestion, ipa_text: mock.ipa, matches: false }
      }] : [],
      review_fields: { ...mock.reviewFields }, needs_review: Object.values(mock.reviewFields).some(Boolean),
      internal_review_note: mock.note, can_manage_internal_review_note: true
    });
    window.jQuery.post = (_url, data) => {
      const deferred = window.jQuery.Deferred();
      const request = { data: { ...data }, aborted: false, fail: () => { deferred.reject({}, 'error'); } };
      mock.calls.push(request);
      const promise = deferred.promise();
      // Deliberately let a cancelled transport deliver a late response so the
      // regression verifies ownership fencing as well as abort initiation.
      promise.abort = () => { request.aborted = true; };
      const base = () => ({ can_edit: true, wordset: { id: Number(data.wordset_id) }, transcription: { mode: 'ipa' } });
      if (data.action === 'll_tools_search_ipa_keyboard_recordings') {
        request.finish = label => deferred.resolve({ success: true, data: {
          ...base(), results: [{ ...recording(Number(data.wordset_id)), ...(label ? { recording_text: label } : {}) }],
          total_matches: 2, shown_count: 1, current_page: Number(data.search_page), total_pages: 2,
          has_more: Number(data.search_page) === 1, next_page: 2, per_page: 1, page_start: 1, page_end: 1,
          validation_config: { supports_rules: true, builtin_rules: [], custom_rules: [] }
        } });
        mock.reads.push(request);
        if (!mock.holdReads) window.setTimeout(() => request.finish(), 0);
      } else if (data.action === 'll_tools_get_ipa_keyboard_symbols') {
        window.setTimeout(() => deferred.resolve({ success: true, data: { ...base(), symbols: [] } }), 0);
      } else {
        request.finish = () => {
          if (data.action === 'll_tools_update_ipa_keyboard_recording') { mock.text = data.recording_text; mock.ipa = data.recording_ipa; }
          if (data.action === 'll_tools_set_ipa_keyboard_transcription_review_state') mock.reviewFields[data.review_field] = !!Number(data.needs_review);
          if (data.action === 'll_tools_save_internal_review_note') mock.note = data.note;
          deferred.resolve({ success: true, data: { ...base(), recording: recording(), note: mock.note, keyboard_symbols: [] } });
        };
        mock.writes.push(request);
      }
      return promise;
    };
  }, options);
  if (options.bedirxan) {
    await page.evaluate(() => {
      window.llZzaConfig = { stored: 'bedirxan', account: true, admin: true, targetSets: [7, 7970],
        i18n: { label: 'Zazaki alphabet', busy: 'Busy' } };
    });
    await page.addScriptTag({ content: fs.readFileSync(path.resolve(__dirname, '../../../js/zazaki-alphabet.js'), 'utf8') });
  }
  await page.addScriptTag({ content: ipaKeyboardAdminSource });
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue(options.displayedText || options.initialText || 'Original');
}

test('search navigation preserves the newest queued transcription and captures its destination', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  const input = page.locator('.ll-ipa-search-text-input');
  await input.fill('First edit');
  await page.locator('#ll-ipa-search-btn').focus();
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
  await input.fill('Newest edit');
  await page.locator('#ll-ipa-search-query').fill('first destination');
  await page.locator('#ll-ipa-search-btn').click();
  await page.locator('#ll-ipa-search-query').fill('latest destination');
  await page.locator('#ll-ipa-search-btn').click();
  await page.locator('#ll-ipa-search-query').fill('unsubmitted text');
  await expect(input).toHaveValue('Newest edit');
  expect(await page.evaluate(() => window.__llSearchTransitions.reads.length)).toBe(1);
  await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(2);
  expect(await page.evaluate(() => window.__llSearchTransitions.reads.length)).toBe(1);
  await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.reads.length)).toBe(2);
  await expect(input).toHaveValue('Newest edit');
  expect(await page.evaluate(() => ({ text: window.__llSearchTransitions.text,
    query: window.__llSearchTransitions.reads[1].data.query,
    scopes: window.__llSearchTransitions.writes.map(request => request.data.wordset_id) })))
    .toEqual({ text: 'Newest edit', query: 'latest destination', scopes: [7, 7] });
});

test('failed autosave retains drafts and cancels queued search instead of retrying a mutation', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  await page.locator('.ll-ipa-search-text-input').fill('Earlier submitted value');
  await page.locator('#ll-ipa-search-btn').focus();
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
  await page.locator('.ll-ipa-search-text-input').fill('Keep this draft');
  await page.locator('#ll-ipa-search-btn').click();
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
  await page.evaluate(() => window.__llSearchTransitions.writes[0].fail());
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Save failed');
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Keep this draft');
  expect(await page.evaluate(() => ({ reads: window.__llSearchTransitions.reads.length, writes: window.__llSearchTransitions.writes.length })))
    .toEqual({ reads: 1, writes: 1 });
});

test('wordset and tab changes wait for drafts with the latest transition winning', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  await page.locator('.ll-ipa-search-text-input').fill('Saved in the original wordset');
  await page.locator('#ll-ipa-wordset').selectOption('8');
  await expect(page.locator('#ll-ipa-wordset')).toHaveValue('7');
  await page.locator('[data-ll-tab-trigger="symbols"]').click();
  await expect(page.locator('[data-ll-tab-panel="search"]')).toBeVisible();
  await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
  await expect(page.locator('[data-ll-tab-panel="symbols"]')).toBeVisible();
  await expect(page.locator('#ll-ipa-wordset')).toHaveValue('7');
  expect(await page.evaluate(() => window.__llSearchTransitions.writes[0].data.wordset_id)).toBe(7);
  await page.locator('[data-ll-tab-trigger="search"]').click();
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Saved in the original wordset');
  await page.locator('[data-ll-tab-trigger="symbols"]').click();
  // Hidden search rows remain part of the barrier (for example after a plugin
  // switches visibility while an editor still owns its draft).
  await page.evaluate(() => window.jQuery('.ll-ipa-search-text-input').val('Hidden draft').trigger('input'));
  await page.locator('#ll-ipa-wordset').selectOption('8');
  await expect(page.locator('#ll-ipa-wordset')).toHaveValue('7');
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(2);
  await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
  await expect(page.locator('#ll-ipa-wordset')).toHaveValue('8');
  expect(await page.evaluate(() => window.__llSearchTransitions.writes.map(request => request.data.wordset_id))).toEqual([7, 7]);
});

for (const field of ['text', 'ipa']) {
  test(`clicking the ${field} review flag saves the latest edit before changing review state`, async ({ page }) => {
    await mountSearchTransitionFixture(page);
    const key = 'recording_' + field;
    const input = page.locator(`.ll-ipa-search-${field}-input`);
    const toggle = page.locator(`.ll-ipa-review-toggle[data-review-field="${key}"]`);
    const writes = () => page.evaluate(() => window.__llSearchTransitions.writes.map(request => request.data));

    await input.fill('First edit');
    // Click directly from the input, without triggering a separate blur save.
    await toggle.click();
    await expect.poll(writes).toEqual([
      expect.objectContaining({ action: 'll_tools_update_ipa_keyboard_recording', [key]: 'First edit' })
    ]);

    await input.fill('Newest edit');
    await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
    await expect.poll(writes).toEqual([
      expect.anything(),
      expect.objectContaining({ action: 'll_tools_update_ipa_keyboard_recording', [key]: 'Newest edit' })
    ]);
    await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
    await expect.poll(writes).toEqual([
      expect.anything(), expect.anything(),
      expect.objectContaining({
        action: 'll_tools_set_ipa_keyboard_transcription_review_state',
        recording_id: 101, review_field: key, needs_review: field === 'text' ? 0 : 1
      })
    ]);
    await page.evaluate(() => window.__llSearchTransitions.writes[2].finish());
    await expect(input).toHaveValue('Newest edit');
    await expect(toggle).toBeEnabled();
    await expect(page.locator('tr[data-recording-id="101"]')).toHaveAttribute('data-review-' + field, field === 'text' ? '0' : '1');
    expect(await writes()).toHaveLength(3);
  });
}

for (const field of ['text', 'ipa']) {
  test(`restoring the original ${field} during a save still commits the revert before the review flag`, async ({ page }) => {
    await mountSearchTransitionFixture(page);
    const input = page.locator(`.ll-ipa-search-${field}-input`);
    const original = await input.inputValue();
    const key = 'recording_' + field;
    await input.fill('Temporary');
    await page.locator(`.ll-ipa-review-toggle[data-review-field="${key}"]`).click();
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
    await input.fill(original);
    await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(2);
    expect(await page.evaluate(key => window.__llSearchTransitions.writes[1].data[key], key)).toBe(original);
    await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes[2]?.data.review_field)).toBe(key);
    await page.evaluate(() => window.__llSearchTransitions.writes[2].finish());
    await expect(input).toHaveValue(original);
    await expect(page.locator('tr[data-recording-id="101"]')).not.toHaveClass(/is-review-saving/);
  });
}

for (const [title, translation, label] of [
  ['İyi', '', 'İyi'],
  ['İyi', 'İyi', 'İyi'],
  ['', 'İyi', '(Untitled)'],
  ['ğele xiyar', 'İyi', 'xele xîyar']
]) {
  test('manager title in a mixed wordset uses the saved pair ' + JSON.stringify([title, translation]), async ({ page }) => {
    await mountSearchTransitionFixture(page, {
      bedirxan: true, title, translation, initialText: 'ğele xiyar', displayedText: 'xele xîyar'
    });
    await expect(page.locator('.ll-ipa-search-word-link')).toHaveText(label);
    if (translation) await expect(page.locator('.ll-ipa-search-meta-word .ll-ipa-translation')).toHaveText(translation);
  });
}

for (const initialText of ['abc', 'axa']) {
  test(`an accepted canonical suggestion preserves ğ even when replacing ${initialText}`, async ({ page }) => {
    await mountSearchTransitionFixture(page, {
      bedirxan: true, initialText, pendingIpa: true, suggestion: 'ağa'
    });
    const suggestion = page.locator('.ll-ipa-search-orthography-apply');
    await expect(suggestion).toContainText('axa');
    await suggestion.click();
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
    expect(await page.evaluate(() => window.__llSearchTransitions.writes[0].data.recording_text)).toBe('ağa');
    await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
    await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('axa');
    expect(await page.evaluate(() => document.dispatchEvent(new Event('lltools:zza-before-switch', { cancelable: true })))).toBe(true);
  });
}

for (const mode of ['reviewed', 'pending', 'edited']) {
  test(`Bedirxan review accepts only saved, reviewed IPA for a new x (${mode})`, async ({ page }) => {
    await mountSearchTransitionFixture(page, {
      bedirxan: true, initialText: 'ele', initialIpa: 'ʁɛlɪ', pendingIpa: mode === 'pending'
    });
    const text = page.locator('.ll-ipa-search-text-input');
    await text.fill('xele');
    if (mode === 'edited') {
      await page.locator('.ll-ipa-search-ipa-input').evaluate(input => {
        input.value = 'ʁɛlɛ';
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
    }
    await page.locator('.ll-ipa-review-toggle[data-review-field="recording_text"]').click();
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
    const state = await page.evaluate(() => ({
      data: window.__llSearchTransitions.writes[0].data,
      maySwitch: document.dispatchEvent(new Event('lltools:zza-before-switch', { cancelable: true }))
    }));
    expect(state.data).toMatchObject({
      recording_text: mode === 'reviewed' ? 'ğele' : 'xele',
      recording_ipa: mode === 'edited' ? 'ʁɛlɛ' : 'ʁɛlɪ'
    });
    expect(state.maySwitch).toBe(false);
    await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
    await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
    await expect(text).toHaveValue('xele');
    expect(await page.evaluate(() => document.dispatchEvent(new Event('lltools:zza-before-switch', { cancelable: true })))).toBe(true);
  });
}

test('restoring displayed x while a save is pending keeps the original ğ and x distinct', async ({ page }) => {
  await mountSearchTransitionFixture(page, {
    bedirxan: true, initialText: 'ğele xiyar', displayedText: 'xele xîyar', pendingIpa: true
  });
  const text = page.locator('.ll-ipa-search-text-input');
  await text.fill('ele xîyar');
  await page.locator('.ll-ipa-review-toggle[data-review-field="recording_text"]').click();
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
  await text.fill('xele xîyar');
  await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
  await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes[1]?.data.recording_text)).toBe('ğele xiyar');
  await page.evaluate(() => window.__llSearchTransitions.writes[1].finish());
  await page.evaluate(() => window.__llSearchTransitions.writes[2].finish());
  await expect(text).toHaveValue('xele xîyar');
});

for (const kind of ['review flag', 'internal note']) {
  test(`search waits for a pending ${kind} before replacing recording rows`, async ({ page }) => {
    await mountSearchTransitionFixture(page);
    if (kind === 'review flag') {
      await page.locator('.ll-ipa-review-toggle[data-review-field="recording_text"]').click();
    } else {
      await page.locator('[data-ll-search-word-review-note] summary').click();
      await page.locator('[data-ll-internal-review-note-input]').fill('Keep this note');
    }
    await page.locator('#ll-ipa-search-btn').click();
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(1);
    expect(await page.evaluate(() => window.__llSearchTransitions.reads.length)).toBe(1);
    await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
    await expect.poll(() => page.evaluate(() => window.__llSearchTransitions.reads.length)).toBe(2);
    if (kind === 'internal note') expect(await page.evaluate(() => window.__llSearchTransitions.note)).toBe('Keep this note');
  });
}

test('superseded search success and failure cannot replace current rows or status', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  await page.evaluate(() => { window.__llSearchTransitions.holdReads = true; });
  for (const query of ['old success', 'old failure', 'current']) {
    await page.locator('#ll-ipa-search-query').fill(query);
    await page.locator('#ll-ipa-search-btn').click();
  }
  expect(await page.evaluate(() => window.__llSearchTransitions.reads.slice(1).map(request => request.aborted))).toEqual([true, true, false]);
  await page.evaluate(() => window.__llSearchTransitions.reads[3].finish('Current result'));
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Current result');
  await page.evaluate(() => { window.__llSearchTransitions.reads[1].finish('Stale result'); window.__llSearchTransitions.reads[2].fail(); });
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Current result');
  await expect(page.locator('#ll-ipa-admin-status')).toBeEmpty();
});

test('wordset changes fence old search and append responses', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  await page.evaluate(() => { window.__llSearchTransitions.holdReads = true; });
  await page.locator('.ll-ipa-search-load-more').click();
  await page.locator('#ll-ipa-search-btn').click();
  await page.locator('#ll-ipa-wordset').selectOption('8');
  await page.evaluate(() => window.__llSearchTransitions.reads[3].finish('Other wordset'));
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Other wordset');
  await page.evaluate(() => { window.__llSearchTransitions.reads[1].finish('Stale append'); window.__llSearchTransitions.reads[2].finish('Stale search'); });
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Other wordset');
  await expect(page.locator('tr[data-recording-id="101"]')).toHaveCount(0);
  await expect(page.locator('#ll-ipa-wordset')).toHaveValue('8');
});

test('search read deadline exposes explicit retry for the same query and fences late data', async ({ page }) => {
  await mountSearchTransitionFixture(page, { timeoutMs: 100 });
  await page.evaluate(() => { window.__llSearchTransitions.holdReads = true; });
  await page.locator('#ll-ipa-search-query').fill('Captured query');
  await page.locator('#ll-ipa-search-btn').click();
  await expect(page.getByRole('button', { name: 'Retry', exact: true })).toBeVisible();
  await expect(page.locator('.ll-ipa-search-loading')).toHaveCount(0);
  expect(await page.evaluate(() => window.__llSearchTransitions.reads[1].aborted)).toBe(true);
  await page.locator('#ll-ipa-search-query').fill('Unsubmitted query');
  await page.getByRole('button', { name: 'Retry', exact: true }).click();
  expect(await page.evaluate(() => window.__llSearchTransitions.reads[2].data.query)).toBe('Captured query');
  await page.evaluate(() => window.__llSearchTransitions.reads[2].finish('Retried result'));
  await page.evaluate(() => window.__llSearchTransitions.reads[1].finish('Late timed-out result'));
  await expect(page.locator('.ll-ipa-search-text-input')).toHaveValue('Retried result');
  expect(await page.evaluate(() => window.__llSearchTransitions.writes.length)).toBe(0);
});

test('beforeunload protects dirty and pending transcription work only', async ({ page }) => {
  await mountSearchTransitionFixture(page);
  const prevented = () => page.evaluate(() => {
    const event = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(event); return event.defaultPrevented;
  });
  expect(await prevented()).toBe(false);
  await page.locator('.ll-ipa-search-text-input').fill('Draft');
  expect(await prevented()).toBe(true);
  await page.locator('#ll-ipa-search-btn').focus();
  expect(await prevented()).toBe(true);
  await page.evaluate(() => window.__llSearchTransitions.writes[0].finish());
  await expect(page.locator('.ll-ipa-search-save-state')).toHaveText('Saved.');
  expect(await prevented()).toBe(false);
});

async function getOrthographySuggestionLayout(page) {
  return page.evaluate(() => {
    function roundedRect(element) {
      if (!element) {
        return {
          top: 0,
          height: 0
        };
      }

      const rect = element.getBoundingClientRect();
      return {
        top: Math.round(rect.top),
        height: Math.round(rect.height)
      };
    }

    const row = document.querySelector('#ll-ipa-search-results tbody tr');
    const rowRect = roundedRect(row);
    const textBlock = row ? row.querySelector('.ll-ipa-search-text-cell') : null;
    const ipaBlock = row ? row.querySelector('.ll-ipa-search-ipa-cell') : null;
    const transcriptionCell = row ? row.querySelector('.ll-ipa-search-transcription-cell') : null;
    const issuesWrap = row ? row.querySelector('.ll-ipa-search-issues-wrap') : null;
    const textRect = roundedRect(textBlock);
    const ipaRect = roundedRect(ipaBlock);

    return {
      rowHeight: rowRect.height,
      textBlockHeight: textRect.height,
      ipaBlockHeight: ipaRect.height,
      ipaBlockTop: ipaRect.top - rowRect.top,
      transcriptionHeight: roundedRect(transcriptionCell).height,
      issuesHeight: roundedRect(issuesWrap).height,
      suggestionCount: row ? row.querySelectorAll('.ll-ipa-search-suggestion-chip').length : 0,
      textMinHeight: textBlock ? window.getComputedStyle(textBlock).minHeight : ''
    };
  });
}

test('reviewed rows stay visible until the transcription search is manually refreshed', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function buildRecording(recordingId, wordText, reviewFields, reviewNote) {
      const fields = Object.assign({ recording_text: false, recording_ipa: false }, reviewFields || {});
      const needsReview = !!(fields.recording_text || fields.recording_ipa);
      return {
        recording_id: recordingId,
        word_text: wordText,
        word_translation: '',
        word_edit_link: '',
        recording_text: wordText.toLowerCase(),
        recording_translation: '',
        recording_ipa: wordText.toLowerCase(),
        categories: [
          {
            name: 'Regression Category',
            url: '/quiz/regression-category/'
          }
        ],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: needsReview,
        review_fields: fields,
        review_note: reviewNote || '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: false,
        review_only: true,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llTranscriptionManagerMock = {
      recordings: [
        buildRecording(101, 'Alpha', { recording_text: true }, 'Check the vowel length before clearing.'),
        buildRecording(202, 'Beta', { recording_ipa: true }, '')
      ],
      postCalls: [],
      holdReviewStateRequests: false,
      pendingReviewStateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llTranscriptionManagerMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          const reviewOnly = !!requestData.review_only;
          const results = window.__llTranscriptionManagerMock.recordings
            .filter(function (recording) {
              return !reviewOnly || !!recording.needs_review;
            })
            .map(clone);

          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Regression Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results: results,
              total_matches: results.length,
              shown_count: results.length,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: results.length ? 1 : 0,
              page_end: results.length ? results.length : 0,
              issues_only: false,
              review_only: reviewOnly,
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

        if (requestData.action === 'll_tools_set_ipa_keyboard_transcription_review_state') {
          const finishReviewStateRequest = function () {
            const recordingId = parseInt(requestData.recording_id, 10) || 0;
            const needsReview = !!requestData.needs_review;

            window.__llTranscriptionManagerMock.recordings = window.__llTranscriptionManagerMock.recordings.map(function (recording) {
              if (recording.recording_id !== recordingId) {
                return recording;
              }

              const reviewField = requestData.review_field === 'recording_text' ? 'recording_text' : 'recording_ipa';
              const reviewFields = Object.assign({ recording_text: false, recording_ipa: false }, recording.review_fields || {});
              reviewFields[reviewField] = needsReview;
              const stillNeedsReview = !!(reviewFields.recording_text || reviewFields.recording_ipa);

              return Object.assign({}, recording, {
                needs_review: stillNeedsReview,
                review_fields: reviewFields,
                review_note: stillNeedsReview ? (recording.review_note || '') : ''
              });
            });

            const updated = window.__llTranscriptionManagerMock.recordings.find(function (recording) {
              return recording.recording_id === recordingId;
            });

            deferred.resolve({
              success: true,
              data: {
                recording: clone(updated)
              }
            });
          };

          if (window.__llTranscriptionManagerMock.holdReviewStateRequests) {
            window.__llTranscriptionManagerMock.pendingReviewStateRequests.push({
              finish: finishReviewStateRequest
            });
            return;
          }

          finishReviewStateRequest();
          return;
        }

        if (requestData.action === 'll_tools_update_ipa_keyboard_recording') {
          const recordingId = parseInt(requestData.recording_id, 10) || 0;
          window.__llTranscriptionManagerMock.recordings = window.__llTranscriptionManagerMock.recordings.map(function (recording) {
            if (recording.recording_id !== recordingId) {
              return recording;
            }
            return Object.assign({}, recording, {
              recording_text: (requestData.recording_text || '').toString(),
              recording_ipa: (requestData.recording_ipa || '').toString()
            });
          });
          const updated = window.__llTranscriptionManagerMock.recordings.find(function (recording) {
            return recording.recording_id === recordingId;
          });
          deferred.resolve({
            success: true,
            data: {
              recording: clone(updated),
              validation: null,
              keyboard_symbols: []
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

  const rows = page.locator('#ll-ipa-search-results tbody tr');
  await expect(rows).toHaveCount(2);
  await expect(rows.nth(0)).toHaveAttribute('data-recording-id', '101');
  await expect(rows.nth(0)).toHaveAttribute('data-needs-review', '1');
  await expect(rows.nth(0).locator('.ll-ipa-search-field-review-note')).toHaveCount(1);
  await expect(rows.nth(0).locator('.ll-ipa-search-field-review-note')).toHaveText('Check the vowel length before clearing.');
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-note')).toHaveCount(1);
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-note')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-review-status')).toHaveText('×Needs review');
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-review-status')).toHaveText('✓Reviewed');
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as reviewed');
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as needing review');
  await expect(rows.nth(0).locator('.ll-ipa-search-review-note, .ll-ipa-search-review-note-compact')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-review .ll-ipa-search-field-review-note')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-review')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-action-toggle')).toHaveCount(0);

  const mobileLayout = await rows.nth(0).evaluate((row) => {
    const textCell = row.querySelector('.ll-ipa-search-text-cell').getBoundingClientRect();
    const ipaCell = row.querySelector('.ll-ipa-search-ipa-cell').getBoundingClientRect();
    const transcriptionCell = row.querySelector('.ll-ipa-search-transcription-cell');
    const textInput = row.querySelector('.ll-ipa-search-text-input');
    const results = document.querySelector('#ll-ipa-search-results');
    return {
      rowDisplay: window.getComputedStyle(row).display,
      textTop: textCell.top,
      ipaTop: ipaCell.top,
      transcriptionLabel: transcriptionCell ? transcriptionCell.getAttribute('data-label') : '',
      textInputTag: textInput ? textInput.tagName : '',
      scrollWidth: results.scrollWidth,
      clientWidth: results.clientWidth
    };
  });

  expect(mobileLayout.rowDisplay).toBe('grid');
  expect(mobileLayout.ipaTop).toBeGreaterThan(mobileLayout.textTop);
  expect(mobileLayout.transcriptionLabel).toBe('Transcriptions');
  expect(mobileLayout.textInputTag).toBe('TEXTAREA');
  expect(mobileLayout.scrollWidth).toBeLessThanOrEqual(mobileLayout.clientWidth + 1);

  await page.setViewportSize({ width: 1180, height: 800 });

  const laptopLayout = await rows.nth(0).evaluate((row) => {
    const table = row.closest('.ll-ipa-search-table').getBoundingClientRect();
    const transcriptionCell = row.querySelector('.ll-ipa-search-transcription-cell').getBoundingClientRect();
    const issuesCell = row.querySelector('.ll-ipa-search-issues-cell').getBoundingClientRect();
    const metaCategories = row.querySelector('.ll-ipa-search-meta-categories');
    return {
      categoryColumnHeadingCount: document.querySelectorAll('.ll-ipa-search-categories-heading').length,
      categoryColumnCellCount: document.querySelectorAll('.ll-ipa-search-categories-cell').length,
      metaCategoryDisplay: metaCategories ? window.getComputedStyle(metaCategories).display : '',
      metaCategoryText: metaCategories ? metaCategories.textContent.trim() : '',
      tableWidth: table.width,
      transcriptionWidth: transcriptionCell.width,
      issuesWidth: issuesCell.width
    };
  });

  expect(laptopLayout.categoryColumnHeadingCount).toBe(0);
  expect(laptopLayout.categoryColumnCellCount).toBe(0);
  expect(laptopLayout.metaCategoryDisplay).toBe('grid');
  expect(laptopLayout.metaCategoryText).toContain('Regression Category');
  expect(laptopLayout.transcriptionWidth / laptopLayout.tableWidth).toBeGreaterThan(0.45);
  expect(laptopLayout.transcriptionWidth).toBeGreaterThan(laptopLayout.issuesWidth * 1.75);

  await page.evaluate(() => {
    window.__llCategoryLinkClicks = 0;
    document.querySelectorAll('.ll-ipa-search-category-link').forEach((link) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();
        window.__llCategoryLinkClicks += 1;
      });
    });
  });

  const categoryEmptyTarget = await rows.nth(0).evaluate((row) => {
    const wrap = row.querySelector('.ll-ipa-search-meta-categories');
    const link = row.querySelector('.ll-ipa-search-category-link');
    const wrapRect = wrap.getBoundingClientRect();
    const linkRect = link.getBoundingClientRect();
    const emptyWidth = wrapRect.right - linkRect.right;
    const x = Math.round(Math.min(wrapRect.right - 2, linkRect.right + Math.max(6, emptyWidth / 2)));
    const y = Math.round(linkRect.top + (linkRect.height / 2));
    const hit = document.elementFromPoint(x, y);

    return {
      x,
      y,
      wrapperWidth: Math.round(wrapRect.width),
      linkWidth: Math.round(linkRect.width),
      hitClass: hit && hit.className ? String(hit.className) : ''
    };
  });

  expect(categoryEmptyTarget.wrapperWidth - categoryEmptyTarget.linkWidth).toBeGreaterThan(20);
  expect(categoryEmptyTarget.hitClass).not.toContain('ll-ipa-search-category-link');

  await page.mouse.click(categoryEmptyTarget.x, categoryEmptyTarget.y);
  await expect.poll(async () => page.evaluate(() => window.__llCategoryLinkClicks)).toBe(0);

  await rows.nth(0).locator('.ll-ipa-search-category-link').click();
  await expect.poll(async () => page.evaluate(() => window.__llCategoryLinkClicks)).toBe(1);

  await page.evaluate(() => {
    window.__llTranscriptionManagerMock.holdReviewStateRequests = true;
  });

  const getReviewActionLayout = async (actionLocator) => actionLocator.evaluate((action) => {
    const link = action.querySelector('.ll-ipa-search-field-review-link');
    const toggle = action.querySelector('.ll-ipa-review-toggle');
    const linkStyle = link ? window.getComputedStyle(link) : null;
    const toggleStyle = toggle ? window.getComputedStyle(toggle) : null;

    return {
      actionHeight: Math.round(action.getBoundingClientRect().height),
      linkHeight: link ? Math.round(link.getBoundingClientRect().height) : 0,
      linkDisplay: linkStyle ? linkStyle.display : '',
      toggleDisplay: toggleStyle ? toggleStyle.display : '',
      toggleVisibility: toggleStyle ? toggleStyle.visibility : ''
    };
  });

  const reviewTextAction = rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-action');
  const reviewTextToggle = rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-review-toggle');
  const reviewTextStatus = rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-review-status');
  const reviewIpaToggle = rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-review-toggle');
  const reviewIpaStatus = rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-review-status');
  const initialReviewTextLayout = await getReviewActionLayout(reviewTextAction);
  const initialReviewRowLayout = await getOrthographySuggestionLayout(page);
  expect(initialReviewTextLayout.actionHeight).toBeGreaterThan(0);
  expect(initialReviewTextLayout.linkHeight).toBeGreaterThan(0);
  expect(initialReviewTextLayout.linkDisplay).not.toBe('none');
  expect(initialReviewRowLayout.textBlockHeight).toBeGreaterThan(0);
  await reviewTextToggle.click();

  await expect(reviewTextToggle).toBeDisabled();
  await expect(reviewTextToggle).toHaveClass(/is-saving/);
  await expect(reviewTextToggle).toHaveAttribute('aria-busy', 'true');
  await expect(reviewTextToggle).toBeHidden();
  await expect(reviewTextStatus).toHaveClass(/is-saving/);
  await expect(reviewTextStatus).toHaveAttribute('aria-busy', 'true');
  await expect(reviewTextStatus.locator('.ll-ipa-search-review-status-label')).toHaveText('Saving...');
  const savingReviewTextLayout = await getReviewActionLayout(reviewTextAction);
  expect(savingReviewTextLayout.toggleDisplay).not.toBe('none');
  expect(savingReviewTextLayout.toggleVisibility).toBe('hidden');
  expect(savingReviewTextLayout.linkHeight).toBe(initialReviewTextLayout.linkHeight);
  expect(Math.abs(savingReviewTextLayout.actionHeight - initialReviewTextLayout.actionHeight)).toBeLessThanOrEqual(1);
  await expect(reviewIpaToggle).toBeEnabled();
  await reviewIpaToggle.click();
  await expect(reviewIpaToggle).toBeDisabled();
  await expect(reviewIpaToggle).toHaveClass(/is-saving/);
  await expect(reviewIpaToggle).toBeHidden();
  await expect(reviewIpaStatus).toHaveClass(/is-saving/);
  await expect(reviewIpaStatus.locator('.ll-ipa-search-review-status-label')).toHaveText('Saving...');
  await expect(rows.nth(0)).toHaveAttribute('data-needs-review', '1');

  await rows.nth(0).locator('.ll-ipa-search-text-input').fill('alpha typed after review began');
  await rows.nth(0).locator('.ll-ipa-search-ipa-input').fill('alpha ipa typed after review began');
  await rows.nth(0).locator('.ll-ipa-search-ipa-input').press('Tab');
  expect(await page.evaluate(() => {
    return window.__llTranscriptionManagerMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_ipa_keyboard_recording')
      .length;
  })).toBe(0);

  await page.evaluate(() => {
    const mock = window.__llTranscriptionManagerMock;
    const pending = mock.pendingReviewStateRequests.shift();
    mock.holdReviewStateRequests = false;
    if (pending) {
      pending.finish();
    }
  });

  await expect(rows).toHaveCount(2);
  await expect(rows.nth(0)).toHaveAttribute('data-recording-id', '101');
  await expect(rows.nth(0)).toHaveAttribute('data-needs-review', '1');
  await expect(rows.nth(0).locator('.ll-ipa-search-review')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-action-toggle')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-field-review-toggle')).toHaveCount(2);
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-review-status.is-reviewed')).toHaveCount(1);
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-review-status.is-needs-review')).toHaveCount(1);
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as needing review');
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as reviewed');
  const reviewedReviewTextLayout = await getReviewActionLayout(reviewTextAction);
  expect(reviewedReviewTextLayout.toggleVisibility).toBe('visible');
  expect(Math.abs(reviewedReviewTextLayout.actionHeight - savingReviewTextLayout.actionHeight)).toBeLessThanOrEqual(1);
  await expect(rows.nth(0).locator('.ll-ipa-search-field-review-note')).toHaveCount(0);
  await expect(rows.nth(0).locator('.ll-ipa-search-text-input')).toHaveValue('alpha typed after review began');
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-input')).toHaveValue('alpha ipa typed after review began');
  await expect.poll(async () => page.evaluate(() => {
    return window.__llTranscriptionManagerMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_ipa_keyboard_recording')
      .map(call => ({
        text: call.data.recording_text,
        ipa: call.data.recording_ipa
      }));
  })).toEqual([
    {
      text: 'alpha typed after review began',
      ipa: 'alpha ipa typed after review began'
    }
  ]);
  const reviewedReviewRowLayout = await getOrthographySuggestionLayout(page);
  expect(reviewedReviewRowLayout.textBlockHeight).toBeGreaterThanOrEqual(initialReviewRowLayout.textBlockHeight);
  expect(reviewedReviewRowLayout.rowHeight).toBeGreaterThanOrEqual(initialReviewRowLayout.rowHeight);
  await expect(rows.nth(1)).toHaveAttribute('data-recording-id', '202');
  await expect(rows.nth(1)).toHaveAttribute('data-needs-review', '1');
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Marked for review.');

  await page.evaluate(() => {
    window.__llTranscriptionManagerMock.holdReviewStateRequests = true;
  });

  const flagTextToggle = rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-review-toggle');
  const flagTextStatus = rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-review-status');
  await expect(flagTextToggle).toHaveText('Mark as needing review');
  await flagTextToggle.click();

  await expect(flagTextToggle).toBeDisabled();
  await expect(flagTextToggle).toHaveClass(/is-saving/);
  await expect(flagTextToggle).toBeHidden();
  await expect(flagTextStatus).toHaveClass(/is-saving/);
  await expect(flagTextStatus.locator('.ll-ipa-search-review-status-label')).toHaveText('Saving...');
  await expect(rows.nth(0).locator('.ll-ipa-search-ipa-cell .ll-ipa-review-toggle')).toBeEnabled();
  await expect(rows.nth(0)).toHaveAttribute('data-needs-review', '1');

  await page.evaluate(() => {
    const mock = window.__llTranscriptionManagerMock;
    const pending = mock.pendingReviewStateRequests.shift();
    mock.holdReviewStateRequests = false;
    if (pending) {
      pending.finish();
    }
  });

  await expect(rows.nth(0)).toHaveAttribute('data-recording-id', '101');
  await expect(rows.nth(0)).toHaveAttribute('data-needs-review', '1');
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-review-status.is-needs-review .ll-ipa-search-review-status-label')).toHaveText('Needs review');
  await expect(rows.nth(0).locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-toggle')).toHaveText('Mark as reviewed');
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Marked for review.');

  const actions = await page.evaluate(() => {
    return window.__llTranscriptionManagerMock.postCalls.map(function (call) {
      return call.data.action;
    });
  });

  expect(actions).toEqual([
    'll_tools_search_ipa_keyboard_recordings',
    'll_tools_set_ipa_keyboard_transcription_review_state',
    'll_tools_update_ipa_keyboard_recording',
    'll_tools_set_ipa_keyboard_transcription_review_state',
    'll_tools_set_ipa_keyboard_transcription_review_state'
  ]);
});

test('shared review notes render on every flagged transcription field after partial review', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    const reviewNote = 'Check both transcription fields before publishing.';
    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: false,
        review_only: true,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llSharedReviewNoteMock = {
      recording: {
        recording_id: 303,
        word_id: 55,
        word_text: 'Gamma',
        word_translation: '',
        word_edit_link: '',
        recording_text: 'gamma',
        recording_translation: '',
        recording_ipa: 'gamma',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: true,
        review_fields: {
          recording_text: true,
          recording_ipa: true
        },
        review_note: reviewNote,
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      },
      postCalls: [],
      pendingReviewStateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      const mock = window.__llSharedReviewNoteMock;
      mock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Shared Note Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results: [clone(mock.recording)],
              total_matches: 1,
              shown_count: 1,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 1,
              issues_only: false,
              review_only: true,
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

        if (requestData.action === 'll_tools_set_ipa_keyboard_transcription_review_state') {
          mock.pendingReviewStateRequests.push({
            finish() {
              const reviewField = requestData.review_field === 'recording_text'
                ? 'recording_text'
                : 'recording_ipa';
              const reviewFields = Object.assign({ recording_text: false, recording_ipa: false }, mock.recording.review_fields || {});
              reviewFields[reviewField] = !!requestData.needs_review;
              const stillNeedsReview = !!(reviewFields.recording_text || reviewFields.recording_ipa);
              mock.recording = Object.assign({}, mock.recording, {
                needs_review: stillNeedsReview,
                review_fields: reviewFields,
                review_note: stillNeedsReview ? reviewNote : ''
              });
              deferred.resolve({
                success: true,
                data: {
                  recording: clone(mock.recording)
                }
              });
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

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  await expect(row).toHaveAttribute('data-recording-id', '303');
  await expect(row.locator('.ll-ipa-search-field-review-note')).toHaveCount(2);
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-note')).toHaveText('Check both transcription fields before publishing.');
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-note')).toHaveText('Check both transcription fields before publishing.');
  const beforeReviewLayout = await getOrthographySuggestionLayout(page);

  await row.locator('.ll-ipa-search-text-cell .ll-ipa-review-toggle').click();
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-review-toggle')).toBeDisabled();
  await expect.poll(async () => page.evaluate(() => {
    return window.__llSharedReviewNoteMock.pendingReviewStateRequests.length;
  })).toBe(1);

  await page.evaluate(() => {
    const pending = window.__llSharedReviewNoteMock.pendingReviewStateRequests.shift();
    if (pending) {
      pending.finish();
    }
  });

  await expect(row).toHaveAttribute('data-needs-review', '1');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-field-review-note')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-note')).toHaveCount(1);
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-field-review-note')).toHaveText('Check both transcription fields before publishing.');
  const afterReviewLayout = await getOrthographySuggestionLayout(page);
  expect(afterReviewLayout.ipaBlockHeight).toBeGreaterThanOrEqual(beforeReviewLayout.ipaBlockHeight);
  expect(afterReviewLayout.rowHeight).toBeGreaterThanOrEqual(beforeReviewLayout.rowHeight);
});

test('word internal review notes autosave and sync visible duplicate recording rows', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording(recordingId, recordingText, recordingType) {
      const wordId = 55;
      return {
        recording_id: recordingId,
        word_id: wordId,
        word_text: 'Gamma',
        word_translation: 'Third',
        word_edit_link: '',
        recording_type: recordingType,
        recording_type_slug: recordingType.toLowerCase(),
        recording_text: recordingText,
        recording_translation: '',
        recording_ipa: recordingText,
        categories: [
          {
            name: 'Regression Category',
            url: '/quiz/regression-category/'
          }
        ],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        internal_review_note: window.__llWordReviewNoteMock.wordNotes[wordId] || '',
        can_manage_internal_review_note: true,
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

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
      internalNotes: {
        enabled: true,
        action: 'll_tools_save_internal_review_note',
        nonce: 'internal-note-nonce',
        saveDelayMs: 20,
        i18n: {
          emptyLabel: 'Add internal review note',
          label: 'Internal review note',
          description: 'Staff-only note.',
          saving: 'Saving review note...',
          saved: 'Review note saved.',
          error: 'Unable to save the review note.'
        }
      },
      i18n: {}
    };

    window.__llWordReviewNoteMock = {
      wordNotes: {
        55: 'Check the family image before publishing.'
      },
      postCalls: [],
      holdNoteSaves: false,
      pendingNoteSaves: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      const mock = window.__llWordReviewNoteMock;
      mock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Duplicate Note Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results: [
                clone(buildRecording(401, 'gamma intro', 'Introduction')),
                clone(buildRecording(402, 'gamma isolation', 'Isolation'))
              ],
              total_matches: 2,
              shown_count: 2,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 2,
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

        if (requestData.action === 'll_tools_save_internal_review_note') {
          const wordId = parseInt(requestData.object_id, 10) || 0;
          const note = (requestData.note || '').toString();
          const finish = function () {
            mock.wordNotes[wordId] = note;
            deferred.resolve({
              success: true,
              data: {
                object_type: 'word',
                object_id: wordId,
                wordset_id: parseInt(requestData.wordset_id, 10) || 0,
                note,
                row: {
                  object_type: 'word',
                  object_id: wordId,
                  note,
                  title: 'Gamma'
                }
              }
            });
          };
          if (mock.holdNoteSaves) {
            mock.pendingNoteSaves.push({ note, finish });
            return;
          }
          finish();
          return;
        }

        deferred.reject(new Error('Unexpected action: ' + String(requestData.action || '')));
      }, 0);

      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  const rows = page.locator('#ll-ipa-search-results tbody tr');
  await expect(rows).toHaveCount(2);
  await expect(rows.nth(0)).toHaveAttribute('data-word-id', '55');
  await expect(rows.nth(1)).toHaveAttribute('data-word-id', '55');

  const notes = page.locator('[data-ll-search-word-review-note]');
  await expect(notes).toHaveCount(2);
  await expect(notes.nth(0)).toHaveJSProperty('open', true);
  await expect(notes.nth(1)).toHaveJSProperty('open', true);
  await expect(notes.nth(0).locator('[data-ll-internal-review-note-input]')).toHaveValue('Check the family image before publishing.');
  await expect(notes.nth(1).locator('[data-ll-internal-review-note-input]')).toHaveValue('Check the family image before publishing.');

  const firstMetaOrder = await rows.nth(0).locator('.ll-ipa-search-meta').evaluate((meta) => {
    const children = Array.from(meta.children);
    return children.map((child) => ({
      className: String(child.className || ''),
      isNote: child.hasAttribute('data-ll-search-word-review-note')
    }));
  });
  expect(firstMetaOrder[firstMetaOrder.length - 1].isNote).toBe(true);

  const firstInput = notes.nth(0).locator('[data-ll-internal-review-note-input]');
  const secondInput = notes.nth(1).locator('[data-ll-internal-review-note-input]');
  await firstInput.fill('Use the alternate family photo.');

  await expect.poll(async () => page.evaluate(() => {
    return window.__llWordReviewNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .length;
  })).toBe(1);

  await expect(firstInput).toHaveValue('Use the alternate family photo.');
  await expect(secondInput).toHaveValue('Use the alternate family photo.');
  await expect(notes.nth(0).locator('[data-ll-internal-review-note-status]')).toHaveText('Review note saved.');

  const saveCalls = await page.evaluate(() => {
    return window.__llWordReviewNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .map(call => ({
        nonce: call.data.nonce,
        object_id: Number(call.data.object_id),
        object_type: call.data.object_type,
        wordset_id: Number(call.data.wordset_id),
        note: call.data.note
      }));
  });

  expect(saveCalls).toEqual([
    {
      nonce: 'internal-note-nonce',
      object_id: 55,
      object_type: 'word',
      wordset_id: 7,
      note: 'Use the alternate family photo.'
    }
  ]);

  await page.evaluate(() => {
    window.__llWordReviewNoteMock.holdNoteSaves = true;
  });
  await firstInput.fill('');
  await firstInput.press('Tab');
  await expect.poll(async () => page.evaluate(() => {
    return window.__llWordReviewNoteMock.pendingNoteSaves.length;
  })).toBe(1);
  await firstInput.fill('Keep this newer note.');

  expect(await page.evaluate(() => {
    return window.__llWordReviewNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .map(call => call.data.note);
  })).toEqual(['Use the alternate family photo.', '']);

  await page.evaluate(() => {
    window.__llWordReviewNoteMock.pendingNoteSaves.shift().finish();
  });
  await expect.poll(async () => page.evaluate(() => {
    return window.__llWordReviewNoteMock.pendingNoteSaves.length;
  })).toBe(1);
  await expect(firstInput).toHaveValue('Keep this newer note.');
  await expect(secondInput).toHaveValue('Keep this newer note.');
  await expect(notes.nth(0).locator('[data-ll-internal-review-note-status]')).toHaveText('Saving review note...');
  expect(await page.evaluate(() => {
    return window.__llWordReviewNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .map(call => call.data.note);
  })).toEqual(['Use the alternate family photo.', '', 'Keep this newer note.']);

  await page.evaluate(() => {
    window.__llWordReviewNoteMock.pendingNoteSaves.shift().finish();
  });
  await expect(notes.nth(0).locator('[data-ll-internal-review-note-status]')).toHaveText('Review note saved.');
  await expect(firstInput).toHaveValue('Keep this newer note.');
  await expect(secondInput).toHaveValue('Keep this newer note.');
  await expect.poll(async () => page.evaluate(() => window.__llWordReviewNoteMock.wordNotes[55])).toBe('Keep this newer note.');
});

test('transcription autosave response preserves an in-progress internal review note editor', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording(recording) {
      const wordId = parseInt(recording && recording.word_id, 10) || 55;
      return Object.assign({}, recording, {
        word_id: wordId,
        word_text: 'Alpha',
        word_translation: '',
        word_edit_link: '',
        recording_translation: '',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        internal_review_note: window.__llAutosaveNoteMock.wordNotes[wordId] || '',
        can_manage_internal_review_note: true,
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      });
    }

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
      internalNotes: {
        enabled: true,
        action: 'll_tools_save_internal_review_note',
        nonce: 'internal-note-nonce',
        saveDelayMs: 20,
        i18n: {
          emptyLabel: 'Add internal review note',
          label: 'Internal review note',
          description: 'Staff-only note.',
          saving: 'Saving review note...',
          saved: 'Review note saved.',
          error: 'Unable to save the review note.'
        }
      },
      i18n: {}
    };

    window.__llAutosaveNoteMock = {
      recording: {
        recording_id: 101,
        word_id: 55,
        recording_text: 'alpha',
        recording_ipa: 'alpha ipa'
      },
      wordNotes: {
        55: ''
      },
      postCalls: [],
      pendingUpdateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      const mock = window.__llAutosaveNoteMock;
      mock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Autosave Note Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'IPA'
              },
              results: [clone(buildRecording(mock.recording))],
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
          mock.pendingUpdateRequests.push({
            finish() {
              mock.recording = Object.assign({}, mock.recording, {
                recording_text: String(requestData.recording_text || ''),
                recording_ipa: String(requestData.recording_ipa || '')
              });
              deferred.resolve({
                success: true,
                data: {
                  recording: clone(buildRecording(mock.recording)),
                  validation: {
                    active: [],
                    ignored: []
                  },
                  keyboard_symbols: [],
                  transcription: {
                    mode: 'ipa',
                    symbols_column_label: 'IPA'
                  }
                }
              });
            }
          });
          return;
        }

        if (requestData.action === 'll_tools_save_internal_review_note') {
          const wordId = parseInt(requestData.object_id, 10) || 0;
          const note = String(requestData.note || '');
          mock.wordNotes[wordId] = note;
          deferred.resolve({
            success: true,
            data: {
              object_type: 'word',
              object_id: wordId,
              wordset_id: parseInt(requestData.wordset_id, 10) || 0,
              note,
              row: {
                object_type: 'word',
                object_id: wordId,
                note,
                title: 'Alpha'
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

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  const textInput = row.locator('.ll-ipa-search-text-input');
  await expect(textInput).toHaveValue('alpha');
  await textInput.fill('alpha edited');
  await page.locator('#ll-ipa-search-btn').focus();

  await expect.poll(async () => page.evaluate(() => {
    return window.__llAutosaveNoteMock.pendingUpdateRequests.length;
  })).toBe(1);

  const note = page.locator('[data-ll-search-word-review-note]').first();
  await expect(note).toHaveJSProperty('open', false);
  await note.locator('[data-ll-internal-review-note-summary]').click();
  await expect(note).toHaveJSProperty('open', true);
  const noteInput = note.locator('[data-ll-internal-review-note-input]');
  await noteInput.fill('Use the alternate close-up image.');

  await page.evaluate(() => {
    const pending = window.__llAutosaveNoteMock.pendingUpdateRequests.shift();
    if (pending) {
      pending.finish();
    }
  });

  await expect(row.locator('.ll-ipa-search-text-input')).toHaveValue('alpha edited');
  await expect(note).toHaveJSProperty('open', true);
  await expect(noteInput).toHaveValue('Use the alternate close-up image.');
  await expect(noteInput).toBeFocused();

  await expect.poll(async () => page.evaluate(() => {
    return window.__llAutosaveNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .length;
  })).toBe(1);
  await expect(note).toHaveJSProperty('open', true);
  await expect(noteInput).toHaveValue('Use the alternate close-up image.');

  const saveCalls = await page.evaluate(() => {
    return window.__llAutosaveNoteMock.postCalls
      .filter(call => call.data.action === 'll_tools_save_internal_review_note')
      .map(call => ({
        nonce: call.data.nonce,
        object_id: Number(call.data.object_id),
        object_type: call.data.object_type,
        wordset_id: Number(call.data.wordset_id),
        note: call.data.note
      }));
  });

  expect(saveCalls).toEqual([
    {
      nonce: 'internal-note-nonce',
      object_id: 55,
      object_type: 'word',
      wordset_id: 7,
      note: 'Use the alternate close-up image.'
    }
  ]);
});

test('search results render a small first chunk and append later rows on demand', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function buildRecording(recordingId, wordText) {
      return {
        recording_id: recordingId,
        word_text: wordText,
        word_translation: '',
        word_edit_link: '',
        recording_text: wordText.toLowerCase(),
        recording_translation: '',
        recording_ipa: wordText.toLowerCase(),
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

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
      searchInitialPerPage: 2,
      i18n: {}
    };

    window.__llLazySearchMock = {
      recordings: [
        buildRecording(101, 'Alpha'),
        buildRecording(202, 'Beta'),
        buildRecording(303, 'Charlie'),
        buildRecording(404, 'Delta'),
        buildRecording(505, 'Echo')
      ],
      postCalls: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llLazySearchMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action !== 'll_tools_search_ipa_keyboard_recordings') {
          deferred.reject(new Error('Unexpected action: ' + String(requestData.action || '')));
          return;
        }

        const perPage = Math.max(1, parseInt(requestData.per_page, 10) || 100);
        const requestedPage = Math.max(1, parseInt(requestData.search_page, 10) || 1);
        const totalMatches = window.__llLazySearchMock.recordings.length;
        const totalPages = Math.max(1, Math.ceil(totalMatches / perPage));
        const currentPage = Math.min(requestedPage, totalPages);
        const offset = (currentPage - 1) * perPage;
        const results = window.__llLazySearchMock.recordings.slice(offset, offset + perPage);

        deferred.resolve({
          success: true,
          data: {
            wordset: {
              id: 7,
              name: 'Regression Wordset'
            },
            transcription: {
              mode: 'ipa',
              symbols_column_label: 'Pronunciation'
            },
            results: results.map(clone),
            total_matches: totalMatches,
            shown_count: results.length,
            has_more: currentPage < totalPages,
            current_page: currentPage,
            total_pages: totalPages,
            per_page: perPage,
            page_start: results.length ? offset + 1 : 0,
            page_end: results.length ? offset + results.length : 0,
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
      }, 0);

      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  await expect(page.locator('.ll-ipa-search-table tbody tr')).toHaveCount(2);
  await expect(page.locator('#ll-ipa-search-summary')).toHaveText('Showing 1-2 of 5 results');
  await expect(page.locator('.ll-ipa-search-load-more')).toHaveText('Load more');

  await page.locator('.ll-ipa-search-load-more').click();

  await expect(page.locator('.ll-ipa-search-table tbody tr')).toHaveCount(4);
  await expect(page.locator('#ll-ipa-search-summary')).toHaveText('Showing 1-4 of 5 results');
  await expect(page.locator('.ll-ipa-search-word-link')).toHaveText(['Alpha', 'Beta', 'Charlie', 'Delta']);

  const searchCalls = await page.evaluate(() => {
    return window.__llLazySearchMock.postCalls
      .filter(call => call.data.action === 'll_tools_search_ipa_keyboard_recordings')
      .map(call => ({
        search_page: Number(call.data.search_page),
        per_page: Number(call.data.per_page)
      }));
  });

  expect(searchCalls).toEqual([
    { search_page: 1, per_page: 2 },
    { search_page: 2, per_page: 2 }
  ]);
});

test('symbol and letter summaries lazy-load bounded recording pages on expansion', async ({ page }) => {
  await page.setViewportSize({ width: 1000, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildSummaryMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
    window.localStorage.removeItem('llTranscriptionManagerLastTab');
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function recording(id, word, text, ipa) {
      return {
        recording_id: id,
        word_id: id + 1000,
        word_text: word,
        word_translation: '',
        word_edit_link: '',
        recording_text: text,
        recording_translation: '',
        recording_ipa: ipa,
        recording_type: 'Isolation',
        recording_type_slug: 'isolation',
        recording_icon_type: 'isolation',
        audio_url: '',
        audio_label: 'Play recording',
        review_fields: { recording_text: false, recording_ipa: false },
        review_note: '',
        image: {},
        categories: []
      };
    }

    const aggregateStatus = {
      state: 'fresh',
      symbols: 'fresh',
      letter_map: 'fresh',
      can_rebuild: true,
      rebuild: { state: 'complete', processed: 4, total: 4, has_more: false }
    };
    const symbolRows = [
      recording(11, 'Alpha', 'la', '\u026ca'),
      recording(22, 'Beta', 'le', '\u026ce'),
      recording(33, 'Gamma', 'li', '\u026ci')
    ];
    const letterRows = [recording(44, 'Delta', 'a', 'a')];

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'symbols',
      initialSearch: {},
      i18n: {}
    };
    window.__llSummaryLazyMock = { calls: [] };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const request = Object.assign({}, data);
      window.__llSummaryLazyMock.calls.push(request);
      window.setTimeout(function () {
        const base = {
          wordset: { id: 7, name: 'Regression Wordset' },
          transcription: {
            mode: 'ipa',
            symbols_column_label: 'IPA',
            map_sample_value_label: 'IPA:'
          },
          aggregate_status: aggregateStatus,
          can_edit: true
        };
        if (request.action === 'll_tools_get_ipa_keyboard_symbols') {
          deferred.resolve({
            success: true,
            data: Object.assign({}, base, {
              symbols: [{
                symbol: '\u026c',
                count: 5,
                recording_count: 3,
                samples: symbolRows.slice(0, 2)
              }]
            })
          });
          return;
        }
        if (request.action === 'll_tools_get_ipa_keyboard_letter_map') {
          deferred.resolve({
            success: true,
            data: Object.assign({}, base, {
              letter_map: [{
                letter: 'a',
                auto: [{ symbol: 'a', count: 4, samples: letterRows.slice() }],
                manual: [],
                blocked: []
              }]
            })
          });
          return;
        }
        if (request.action === 'll_tools_get_ipa_keyboard_summary_recordings') {
          if (request.kind === 'symbol') {
            const cursor = Number(request.cursor || 0);
            const rows = cursor ? symbolRows.slice(2) : symbolRows.slice(0, 2);
            deferred.resolve({
              success: true,
              data: {
                recordings: rows,
                next_cursor: cursor ? 33 : 22,
                has_more: !cursor,
                per_page: 2,
                aggregate_status: aggregateStatus,
                can_edit: true
              }
            });
            return;
          }
          deferred.resolve({
            success: true,
            data: {
              recordings: letterRows.slice(),
              next_cursor: 44,
              has_more: false,
              per_page: 2,
              aggregate_status: aggregateStatus,
              can_edit: true
            }
          });
          return;
        }
        deferred.reject(new Error('Unexpected action: ' + String(request.action || '')));
      }, 0);
      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  const symbolDetails = page.locator('#ll-ipa-symbols .ll-ipa-symbol');
  await expect(symbolDetails).toHaveCount(1);
  await expect(symbolDetails.locator('.ll-ipa-summary-sample')).toHaveCount(2);
  await expect(symbolDetails.locator('.ll-ipa-recordings tbody tr')).toHaveCount(0);
  expect(await page.evaluate(() => window.__llSummaryLazyMock.calls.filter(call => call.action === 'll_tools_get_ipa_keyboard_summary_recordings').length)).toBe(0);

  await symbolDetails.locator('summary').click();
  await expect(symbolDetails.locator('.ll-ipa-recordings tbody tr')).toHaveCount(2);
  await symbolDetails.locator('.ll-ipa-lazy-load-more').click();
  await expect(symbolDetails.locator('.ll-ipa-recordings tbody tr')).toHaveCount(3);

  await page.locator('[data-ll-tab-trigger="map"]').click();
  const mapDetails = page.locator('#ll-ipa-letter-map .ll-ipa-map-samples');
  await expect(mapDetails).toHaveCount(1);
  await expect(mapDetails.locator('.ll-ipa-summary-sample')).toHaveCount(1);
  await expect(mapDetails.locator('.ll-ipa-recordings tbody tr')).toHaveCount(0);
  await mapDetails.locator('summary').click();
  await expect(mapDetails.locator('.ll-ipa-recordings tbody tr')).toHaveCount(1);

  const rowCalls = await page.evaluate(() => window.__llSummaryLazyMock.calls
    .filter(call => call.action === 'll_tools_get_ipa_keyboard_summary_recordings')
    .map(call => ({
      kind: call.kind,
      value: call.value,
      mapping_symbol: call.mapping_symbol,
      cursor: Number(call.cursor || 0)
    })));
  expect(rowCalls).toEqual([
    { kind: 'symbol', value: '\u026c', mapping_symbol: '', cursor: 0 },
    { kind: 'symbol', value: '\u026c', mapping_symbol: '', cursor: 22 },
    { kind: 'letter', value: 'a', mapping_symbol: 'a', cursor: 0 }
  ]);
});

test('stale aggregate notice advances the explicit rebuild one bounded step at a time', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildSummaryMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
    window.localStorage.removeItem('llTranscriptionManagerLastTab');
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'symbols',
      initialSearch: {},
      i18n: {}
    };
    window.__llAggregateRebuildMock = {
      calls: [],
      status: {
        state: 'stale',
        symbols: 'stale',
        letter_map: 'stale',
        can_rebuild: true,
        rebuild: { state: 'idle', processed: 0, total: 5, has_more: false }
      }
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const request = Object.assign({}, data);
      const mock = window.__llAggregateRebuildMock;
      mock.calls.push(request);
      window.setTimeout(function () {
        if (request.action === 'll_tools_get_ipa_keyboard_symbols') {
          deferred.resolve({
            success: true,
            data: {
              wordset: { id: 7, name: 'Regression Wordset' },
              transcription: { mode: 'ipa', symbols_column_label: 'IPA' },
              symbols: [],
              aggregate_status: JSON.parse(JSON.stringify(mock.status)),
              can_edit: true
            }
          });
          return;
        }
        if (request.action === 'll_tools_rebuild_ipa_keyboard_aggregates') {
          if (request.operation === 'start') {
            mock.status = {
              state: 'rebuilding',
              symbols: 'stale',
              letter_map: 'stale',
              can_rebuild: true,
              rebuild: { state: 'running', processed: 2, total: 5, has_more: true }
            };
          } else if (mock.status.rebuild.processed === 2) {
            mock.status.rebuild.processed = 4;
          } else {
            mock.status = {
              state: 'fresh',
              symbols: 'fresh',
              letter_map: 'fresh',
              can_rebuild: true,
              rebuild: { state: 'complete', processed: 5, total: 5, has_more: false }
            };
          }
          deferred.resolve({
            success: true,
            data: { aggregate_status: JSON.parse(JSON.stringify(mock.status)) }
          });
          return;
        }
        deferred.reject(new Error('Unexpected action: ' + String(request.action || '')));
      }, 0);
      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });
  await expect(page.locator('#ll-ipa-symbols .ll-ipa-aggregate-notice')).toContainText('Counts and samples need to be rebuilt.');
  await page.locator('#ll-ipa-symbols .ll-ipa-aggregate-rebuild').click();
  await expect(page.locator('#ll-ipa-symbols .ll-ipa-aggregate-notice')).toHaveCount(0);

  const calls = await page.evaluate(() => window.__llAggregateRebuildMock.calls.map(call => ({
    action: call.action,
    operation: call.operation || ''
  })));
  expect(calls).toEqual([
    { action: 'll_tools_get_ipa_keyboard_symbols', operation: '' },
    { action: 'll_tools_rebuild_ipa_keyboard_aggregates', operation: 'start' },
    { action: 'll_tools_rebuild_ipa_keyboard_aggregates', operation: 'step' },
    { action: 'll_tools_rebuild_ipa_keyboard_aggregates', operation: 'step' },
    { action: 'll_tools_get_ipa_keyboard_symbols', operation: '' }
  ]);
});

test('bottom IPA field stays visible when the mobile visual viewport shrinks', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    const listeners = {};
    const viewport = {
      width: 390,
      height: 430,
      scale: 1,
      offsetLeft: 0,
      offsetTop: 0,
      pageLeft: 0,
      pageTop: 0,
      addEventListener(type, callback) {
        listeners[type] = listeners[type] || [];
        listeners[type].push(callback);
      },
      removeEventListener(type, callback) {
        listeners[type] = (listeners[type] || []).filter(listener => listener !== callback);
      },
      dispatch(type) {
        (listeners[type] || []).forEach(callback => callback({ type, target: viewport }));
      }
    };
    Object.defineProperty(window, 'visualViewport', {
      configurable: true,
      value: viewport
    });

    document.body.style.margin = '0';
    const spacer = document.createElement('div');
    spacer.style.height = '1200px';
    spacer.setAttribute('data-test-spacer', 'mobile-keyboard-scroll-before');
    document.body.insertBefore(spacer, document.querySelector('.ll-ipa-admin'));

    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording() {
      return {
        recording_id: 101,
        word_text: 'Alpha',
        word_translation: '',
        word_edit_link: '',
        recording_text: 'alpha',
        recording_translation: '',
        recording_ipa: 'alpha ipa',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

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

    window.__llMobileKeyboardMock = {
      postCalls: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llMobileKeyboardMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action !== 'll_tools_search_ipa_keyboard_recordings') {
          deferred.reject(new Error('Unexpected action: ' + String(requestData.action || '')));
          return;
        }

        deferred.resolve({
          success: true,
          data: {
            wordset: {
              id: 7,
              name: 'Mobile Keyboard Wordset'
            },
            transcription: {
              mode: 'ipa',
              symbols_column_label: 'IPA',
              common_chars: ['a', 'e', 'i', 'o', 'u'],
              common_chars_label: 'Common'
            },
            results: [clone(buildRecording())],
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
      }, 0);

      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  const ipaInput = page.locator('#ll-ipa-search-results tbody tr .ll-ipa-search-ipa-input').first();
  await expect(ipaInput).toHaveValue('alpha ipa');

  const before = await ipaInput.evaluate((input) => {
    const rect = input.getBoundingClientRect();
    window.scrollTo(0, window.scrollY + rect.bottom - window.innerHeight + 16);
    const nextRect = input.getBoundingClientRect();
    return {
      inputBottom: Math.round(nextRect.bottom),
      scrollHeight: document.documentElement.scrollHeight,
      scrollY: window.scrollY,
      visualBottom: Math.round(window.visualViewport.offsetTop + window.visualViewport.height)
    };
  });

  expect(before.inputBottom).toBeGreaterThan(before.visualBottom);

  await ipaInput.click();
  await expect(page.locator('[data-ll-ipa-inline-keyboard-wrap]')).toBeVisible();
  await page.waitForFunction(() => document.body.classList.contains('ll-ipa-keyboard-open'));
  await page.waitForTimeout(50);

  const after = await page.evaluate(() => {
    const input = document.querySelector('#ll-ipa-search-results tbody tr .ll-ipa-search-ipa-input');
    const keyboard = document.querySelector('[data-ll-ipa-inline-keyboard-wrap]');
    const inputRect = input.getBoundingClientRect();
    const keyboardRect = keyboard.getBoundingClientRect();
    const visualBottom = window.visualViewport.offsetTop + window.visualViewport.height;
    const hiddenBottom = window.innerHeight - visualBottom;
    const padding = parseFloat(document.body.style.getPropertyValue('--ll-ipa-keyboard-bottom-padding')) || 0;
    const nativeOffset = parseFloat(keyboard.style.getPropertyValue('--ll-ipa-native-keyboard-bottom')) || 0;

    return {
      hiddenBottom: Math.round(hiddenBottom),
      inputBottom: Math.round(inputRect.bottom),
      keyboardBottom: Math.round(keyboardRect.bottom),
      keyboardTop: Math.round(keyboardRect.top),
      nativeOffset: Math.round(nativeOffset),
      padding: Math.round(padding),
      scrollHeight: document.documentElement.scrollHeight,
      scrollY: window.scrollY,
      visualBottom: Math.round(visualBottom)
    };
  });

  expect(after.padding).toBeGreaterThan(after.hiddenBottom + 30);
  expect(after.nativeOffset).toBe(after.hiddenBottom);
  expect(after.keyboardBottom).toBeLessThanOrEqual(after.visualBottom + 1);
  expect(after.inputBottom).toBeLessThan(after.keyboardTop);
  expect(after.scrollHeight).toBeGreaterThan(before.scrollHeight + after.hiddenBottom - 10);
  expect(after.scrollY).toBeGreaterThan(before.scrollY);
});

test('recording rows open the detached word editor and sync affected rows without refreshing search', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording() {
      return {
        recording_id: 303,
        word_id: 77,
        word_text: 'Gamma',
        word_translation: '',
        word_edit_link: '',
        recording_text: 'gamma',
        recording_translation: '',
        recording_ipa: 'gamma',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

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

    window.__llTranscriptionEditMock = {
      recordings: [buildRecording()],
      postCalls: [],
      openCalls: []
    };
    window.LLToolsWordEditModal = {
      open(options) {
        window.__llTranscriptionEditMock.openCalls.push(Object.assign({}, options));
        return Promise.resolve({
          wordId: options.wordId,
          wordsetId: options.wordsetId,
          recordingId: options.recordingId
        });
      }
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llTranscriptionEditMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        const mock = window.__llTranscriptionEditMock;
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          const results = mock.recordings.map(clone);
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Edit Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results,
              total_matches: results.length,
              shown_count: results.length,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: results.length ? 1 : 0,
              page_end: results.length ? results.length : 0,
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

        if (requestData.action === 'll_tools_get_ipa_keyboard_recordings') {
          const requestedIds = Array.isArray(requestData.recording_ids)
            ? requestData.recording_ids.map(id => Number(id))
            : [];
          const results = mock.recordings
            .filter(recording => requestedIds.includes(Number(recording.recording_id)))
            .map(clone);
          deferred.resolve({
            success: true,
            data: {
              recordings: results,
              missing_recording_ids: requestedIds.filter(id => !results.some(recording => Number(recording.recording_id) === id)),
              can_edit: true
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

  const rows = page.locator('#ll-ipa-search-results tbody tr');
  await expect(rows).toHaveCount(1);
  const row = rows.first();
  await expect(row).toHaveAttribute('data-word-id', '77');
  const editToggle = row.locator('.ll-ipa-search-word-edit-toggle');
  await expect(editToggle).toHaveAttribute('aria-label', 'Edit word');
  await expect(row.locator('.ll-ipa-search-meta-cell .ll-ipa-search-word-edit-toggle')).toHaveCount(1);
  await expect(row.locator('.ll-ipa-search-action-cell .ll-ipa-search-word-edit-toggle')).toHaveCount(0);
  const editPlacement = await row.evaluate(rowEl => {
    const button = rowEl.querySelector('.ll-ipa-search-word-edit-toggle');
    return {
      inMetaCell: !!(button && button.closest('.ll-ipa-search-meta-cell')),
      inActionCell: !!(button && button.closest('.ll-ipa-search-action-cell')),
      firstPath: button && button.querySelector('path') ? button.querySelector('path').getAttribute('d') : ''
    };
  });
  expect(editPlacement).toEqual({
    inMetaCell: true,
    inActionCell: false,
    firstPath: 'M4 20.5h4l10-10-4-4-10 10v4z'
  });
  await expect(row.locator('.ll-ipa-search-recording-delete-toggle')).toHaveCount(0);

  await editToggle.click();
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Word editor opened.');

  const openCalls = await page.evaluate(() => {
    return window.__llTranscriptionEditMock.openCalls;
  });
  expect(openCalls).toEqual([
    {
      wordId: 77,
      wordsetId: 7,
      recordingId: 303
    }
  ]);

  await page.evaluate(() => {
    const mock = window.__llTranscriptionEditMock;
    mock.recordings = mock.recordings.map(recording => Object.assign({}, recording, {
      word_text: 'Gamma edited',
      recording_text: 'gamma edited',
      recording_ipa: 'gamma edited'
    }));
    window.jQuery(document).trigger('lltools:word-grid-word-updated', [{
      wordId: 77,
      data: {
        word_id: 77,
        recordings: [{ id: 303 }]
      }
    }]);
  });

  const updatedRow = page.locator('#ll-ipa-search-results tbody tr').first();
  await expect(updatedRow.locator('.ll-ipa-search-word-link')).toHaveText('Gamma edited');
  await expect(updatedRow.locator('.ll-ipa-search-text-input')).toHaveValue('gamma edited');
  await expect(updatedRow.locator('.ll-ipa-search-ipa-input')).toHaveValue('gamma edited');

  await page.evaluate(() => {
    const mock = window.__llTranscriptionEditMock;
    mock.recordings = [];
    window.jQuery(document).trigger('lltools:word-grid-recording-deleted', [{
      wordId: 77,
      wordsetId: 7,
      recordingId: 303
    }]);
  });

  await expect(page.locator('#ll-ipa-search-results tbody tr')).toHaveCount(0);
  await expect(page.locator('#ll-ipa-search-results .ll-ipa-empty')).toHaveText('No recordings matched this search.');
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Transcription rows updated.');

  const actions = await page.evaluate(() => {
    return window.__llTranscriptionEditMock.postCalls.map(function (call) {
      return call.data.action;
    });
  });

  expect(actions).toEqual([
    'll_tools_search_ipa_keyboard_recordings',
    'll_tools_get_ipa_keyboard_recordings'
  ]);
});

test('dirty transcription rows save once and then open the detached word editor', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording() {
      return {
        recording_id: 404,
        word_id: 88,
        word_text: 'Delta',
        word_translation: '',
        word_edit_link: '',
        recording_text: 'delta',
        recording_translation: '',
        recording_ipa: 'delta ipa',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      };
    }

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

    window.llToolsWordEditModalData = {
      preparationTimeoutMs: 150
    };
    window.__llQueuedEditorMock = {
      recording: buildRecording(),
      postCalls: [],
      prepareCalls: [],
      cancelCalls: [],
      openCalls: [],
      pendingUpdate: null,
      nextLoadingToken: 72
    };
    window.LLToolsWordEditModal = {
      prepare(options) {
        window.__llQueuedEditorMock.prepareCalls.push(Object.assign({}, options));
        window.jQuery('#ll-test-word-editor-loading').remove();
        window.jQuery('<div id="ll-test-word-editor-loading" role="dialog">Loading word editor...</div>').appendTo('body');
        window.__llQueuedEditorMock.nextLoadingToken += 1;
        return window.__llQueuedEditorMock.nextLoadingToken;
      },
      cancelPrepared(token) {
        window.__llQueuedEditorMock.cancelCalls.push(Number(token));
        window.jQuery('#ll-test-word-editor-loading').remove();
        return true;
      },
      open(options) {
        window.__llQueuedEditorMock.openCalls.push(Object.assign({}, options));
        window.jQuery('#ll-test-word-editor-loading').remove();
        return Promise.resolve({
          wordId: options.wordId,
          wordsetId: options.wordsetId,
          recordingId: options.recordingId
        });
      }
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llQueuedEditorMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        const mock = window.__llQueuedEditorMock;
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Queued Editor Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results: [clone(mock.recording)],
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
          const pendingUpdate = {
            finish() {
              if (mock.pendingUpdate === pendingUpdate) {
                mock.pendingUpdate = null;
              }
              mock.recording = Object.assign({}, mock.recording, {
                recording_text: requestData.recording_text,
                recording_ipa: requestData.recording_ipa
              });
              deferred.resolve({
                success: true,
                data: {
                  recording: clone(mock.recording),
                  validation: null,
                  keyboard_symbols: []
                }
              });
            }
          };
          mock.pendingUpdate = pendingUpdate;
          return;
        }

        deferred.reject(new Error('Unexpected action: ' + String(requestData.action || '')));
      }, 0);

      return deferred.promise();
    };
  });

  await page.addScriptTag({ content: ipaKeyboardAdminSource });

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  await expect(row).toHaveAttribute('data-word-id', '88');
  await row.locator('.ll-ipa-search-text-input').fill('delta changed');
  await row.locator('.ll-ipa-search-word-edit-toggle').click();

  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Saving changes before opening the word editor...');
  await expect(page.locator('#ll-test-word-editor-loading')).toBeVisible();
  await expect.poll(async () => page.evaluate(() => !!window.__llQueuedEditorMock.pendingUpdate)).toBe(true);
  expect(await page.evaluate(() => window.__llQueuedEditorMock.openCalls.length)).toBe(0);
  expect(await page.evaluate(() => window.__llQueuedEditorMock.prepareCalls.length)).toBe(1);

  await page.evaluate(() => {
    window.__llQueuedEditorMock.pendingUpdate.finish();
  });
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Word editor opened.');
  await expect(row.locator('.ll-ipa-search-text-input')).toHaveValue('delta changed');
  await expect(row.locator('.ll-ipa-search-text-input')).toHaveAttribute('data-saved-value', 'delta changed');
  await expect(row).not.toHaveClass(/is-search-row-dirty/);

  const result = await page.evaluate(() => {
    return {
      actions: window.__llQueuedEditorMock.postCalls.map(call => call.data.action),
      prepareCalls: window.__llQueuedEditorMock.prepareCalls,
      cancelCalls: window.__llQueuedEditorMock.cancelCalls,
      openCalls: window.__llQueuedEditorMock.openCalls,
      savedText: window.__llQueuedEditorMock.recording.recording_text
    };
  });

  expect(result.actions).toEqual([
    'll_tools_search_ipa_keyboard_recordings',
    'll_tools_update_ipa_keyboard_recording'
  ]);
  expect(result.prepareCalls).toEqual([
    {
      wordId: 88,
      wordsetId: 7,
      recordingId: 404,
      forceLoading: true
    }
  ]);
  expect(result.cancelCalls).toEqual([]);
  expect(result.openCalls).toEqual([
    {
      wordId: 88,
      wordsetId: 7,
      recordingId: 404,
      loadingToken: 73
    }
  ]);
  expect(result.savedText).toBe('delta changed');

  await row.locator('.ll-ipa-search-text-input').fill('delta saved after timeout');
  await row.locator('.ll-ipa-search-word-edit-toggle').click();
  await expect(page.locator('#ll-test-word-editor-loading')).toBeVisible();
  await expect.poll(async () => page.evaluate(() => !!window.__llQueuedEditorMock.pendingUpdate)).toBe(true);

  await expect(page.locator('#ll-test-word-editor-loading')).toHaveCount(0);
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Unable to open the word editor.');
  expect(await page.evaluate(() => ({
    cancelCalls: window.__llQueuedEditorMock.cancelCalls,
    openCount: window.__llQueuedEditorMock.openCalls.length
  }))).toEqual({
    cancelCalls: [74],
    openCount: 1
  });

  const liveIpaInput = row.locator('.ll-ipa-search-ipa-input');
  await expect(liveIpaInput).toBeEnabled();
  await liveIpaInput.fill('delta ipa still editable');
  await page.evaluate(() => {
    window.__llQueuedEditorMock.pendingUpdate.finish();
  });
  await expect.poll(async () => page.evaluate(() => !!window.__llQueuedEditorMock.pendingUpdate)).toBe(true);
  await page.evaluate(() => {
    window.__llQueuedEditorMock.pendingUpdate.finish();
  });

  await expect(row.locator('.ll-ipa-search-text-input')).toHaveValue('delta saved after timeout');
  await expect(row.locator('.ll-ipa-search-ipa-input')).toHaveValue('delta ipa still editable');
  await expect(row.locator('.ll-ipa-search-text-input')).toHaveAttribute('data-saved-value', 'delta saved after timeout');
  await expect(row.locator('.ll-ipa-search-ipa-input')).toHaveAttribute('data-saved-value', 'delta ipa still editable');
  await expect(row).not.toHaveClass(/is-search-row-dirty/);
  expect(await page.evaluate(() => ({
    actions: window.__llQueuedEditorMock.postCalls.map(call => call.data.action),
    openCount: window.__llQueuedEditorMock.openCalls.length,
    savedText: window.__llQueuedEditorMock.recording.recording_text,
    savedIpa: window.__llQueuedEditorMock.recording.recording_ipa
  }))).toEqual({
    actions: [
      'll_tools_search_ipa_keyboard_recordings',
      'll_tools_update_ipa_keyboard_recording',
      'll_tools_update_ipa_keyboard_recording',
      'll_tools_update_ipa_keyboard_recording'
    ],
    openCount: 1,
    savedText: 'delta saved after timeout',
    savedIpa: 'delta ipa still editable'
  });
});

test('detached word editor reuses cached markup until an internal review-note autosave invalidates it', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(`
    <button type="button" id="ll-modal-test-opener">Open editor</button>
    <div class="ll-word-edit-modal-host" data-ll-word-edit-modal-host aria-live="polite">
      <div class="word-grid ll-word-grid" data-ll-word-grid data-ll-word-edit-modal-grid="1"></div>
    </div>
    <button type="button" id="ll-modal-test-outside">Outside editor</button>
  `);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    window.llToolsWordEditModalData = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'modal-nonce',
      i18n: {
        loading: 'Loading word editor...'
      }
    };
    window.LLToolsWordGrid = {
      configCalls: [],
      applyConfig(config) {
        this.configCalls.push(config || {});
      }
    };
    window.__llModalMock = {
      postCalls: [],
      deferreds: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      window.__llModalMock.postCalls.push({
        url: String(url || ''),
        data: Object.assign({}, data)
      });
      window.__llModalMock.deferreds.push(deferred);
      return deferred.promise();
    };
  });
  await page.addScriptTag({ content: wordEditModalSource });

  await page.evaluate(() => {
    document.getElementById('ll-modal-test-opener').focus();
    window.__llModalMock.preparedToken = window.LLToolsWordEditModal.prepare({
      wordId: 91,
      wordsetId: 7,
      recordingId: 505,
      forceLoading: true
    });
  });

  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeVisible();
  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toHaveText('Loading word editor...');
  const loadingPanel = page.locator('.ll-word-edit-modal-loading__panel');
  await expect(loadingPanel).toHaveAttribute('role', 'dialog');
  await expect(loadingPanel).toHaveAttribute('aria-modal', 'true');
  await expect(loadingPanel).toHaveAccessibleName('Loading word editor');
  await expect(loadingPanel).toBeFocused();
  await expect(page.locator('#ll-modal-test-opener')).toHaveAttribute('inert', '');
  await expect(page.locator('#ll-modal-test-opener')).toHaveAttribute('aria-hidden', 'true');
  await page.keyboard.press('Tab');
  await expect(loadingPanel).toBeFocused();
  await page.evaluate(() => {
    const outside = document.getElementById('ll-modal-test-outside');
    outside.removeAttribute('inert');
    outside.focus();
  });
  await expect(loadingPanel).toBeFocused();
  expect(await page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(0);

  await page.evaluate(() => {
    window.__llModalMock.firstOpen = window.LLToolsWordEditModal.open({
      wordId: 91,
      wordsetId: 7,
      recordingId: 505,
      loadingToken: window.__llModalMock.preparedToken
    });
  });

  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeVisible();
  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toHaveText('Loading word editor...');
  expect(await page.evaluate(() => document.body.classList.contains('ll-word-edit-modal-loading-open'))).toBe(true);

  await page.evaluate(() => {
    window.__llModalMock.deferreds[0].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="91">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-backdrop" data-ll-word-edit-backdrop aria-hidden="true" hidden></div>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true">
                <div class="ll-word-edit-recording" data-recording-id="505">
                  <input data-ll-recording-input="text" value="cached" />
                </div>
              </div>
            </article>
          </div>
        `,
        config: {
          canEdit: true
        }
      }
    });
  });
  await page.evaluate(() => window.__llModalMock.firstOpen);

  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeHidden();
  expect(await page.evaluate(() => document.body.classList.contains('ll-word-edit-modal-loading-open'))).toBe(false);
  await expect(page.locator('#ll-modal-test-opener')).toBeFocused();
  await expect(page.locator('#ll-modal-test-opener')).not.toHaveAttribute('inert', '');
  await expect(page.locator('#ll-modal-test-opener')).not.toHaveAttribute('aria-hidden', 'true');

  await page.evaluate(() => window.LLToolsWordEditModal.open({
    wordId: 91,
    wordsetId: 7,
    recordingId: 505
  }));

  const modalState = await page.evaluate(() => ({
    postCallCount: window.__llModalMock.postCalls.length,
    configCallCount: window.LLToolsWordGrid.configCalls.length,
    renderedWordId: document.querySelector('[data-ll-word-edit-modal-grid] .word-item')?.getAttribute('data-word-id') || ''
  }));

  expect(modalState).toEqual({
    postCallCount: 1,
    configCallCount: 2,
    renderedWordId: '91'
  });

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:internal-review-note-updated', [{
      objectId: 91,
      objectType: 'word',
      wordsetId: 7,
      note: 'Saved reviewer note'
    }]);
    window.__llModalMock.afterReviewNoteOpen = window.LLToolsWordEditModal.open({
      wordId: 91,
      wordsetId: 7,
      recordingId: 505
    });
  });

  await expect.poll(() => page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(2);
  await page.evaluate(() => {
    window.__llModalMock.deferreds[1].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="91">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true"></div>
            </article>
          </div>
        `,
        config: {
          canEdit: true
        }
      }
    });
  });
  await page.evaluate(() => window.__llModalMock.afterReviewNoteOpen);
  expect(await page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(2);

  await page.evaluate(() => {
    window.__llModalMock.inFlightFirstOpen = window.LLToolsWordEditModal.open({
      wordId: 92,
      wordsetId: 7
    });
  });
  await expect.poll(() => page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(3);

  await page.evaluate(() => {
    window.jQuery(document).trigger('lltools:internal-review-note-updated', [{
      objectId: 92,
      objectType: 'word',
      wordsetId: 7,
      note: 'Invalidates the in-flight response'
    }]);
    window.__llModalMock.inFlightReplacementOpen = window.LLToolsWordEditModal.open({
      wordId: 92,
      wordsetId: 7
    });
  });
  await expect.poll(() => page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(4);

  await page.evaluate(() => {
    window.__llModalMock.deferreds[2].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="92">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true">
                <input data-in-flight-cache-value value="stale" />
              </div>
            </article>
          </div>
        `
      }
    });
  });
  await page.waitForTimeout(0);

  await page.evaluate(() => {
    window.__llModalMock.inFlightSharedOpen = window.LLToolsWordEditModal.open({
      wordId: 92,
      wordsetId: 7
    });
  });
  await page.waitForTimeout(0);
  expect(await page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(4);

  await page.evaluate(() => {
    window.__llModalMock.deferreds[3].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="92">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true">
                <input data-in-flight-cache-value value="fresh" />
              </div>
            </article>
          </div>
        `
      }
    });
  });
  await page.evaluate(() => Promise.all([
    window.__llModalMock.inFlightFirstOpen,
    window.__llModalMock.inFlightReplacementOpen,
    window.__llModalMock.inFlightSharedOpen
  ]));

  await expect(page.locator('[data-in-flight-cache-value]')).toHaveValue('fresh');
  await page.evaluate(() => window.LLToolsWordEditModal.open({
    wordId: 92,
    wordsetId: 7
  }));
  expect(await page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(4);

  await page.evaluate(() => {
    window.__llModalMock.outOfOrderFirst = window.LLToolsWordEditModal.open({
      wordId: 93,
      wordsetId: 7
    });
    window.__llModalMock.outOfOrderLatest = window.LLToolsWordEditModal.open({
      wordId: 94,
      wordsetId: 7
    });
  });
  await expect.poll(() => page.evaluate(() => window.__llModalMock.postCalls.length)).toBe(6);

  await page.evaluate(() => {
    window.__llModalMock.deferreds[4].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="93">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true"></div>
            </article>
          </div>
        `
      }
    });
  });
  await page.evaluate(() => window.__llModalMock.outOfOrderFirst);

  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeVisible();
  await expect(page.locator('[data-ll-word-edit-modal-grid] .word-item')).toHaveAttribute('data-word-id', '92');

  await page.evaluate(() => {
    window.__llModalMock.deferreds[5].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="94">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true"></div>
            </article>
          </div>
        `
      }
    });
  });
  await page.evaluate(() => window.__llModalMock.outOfOrderLatest);

  await expect(page.locator('[data-ll-word-edit-modal-grid] .word-item')).toHaveAttribute('data-word-id', '94');
  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeHidden();
});

test('detached word editor times out a stalled request and permits a clean retry', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(`
    <div class="ll-word-edit-modal-host" data-ll-word-edit-modal-host aria-live="polite">
      <div class="word-grid ll-word-grid" data-ll-word-grid data-ll-word-edit-modal-grid="1"></div>
    </div>
  `);
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    window.llToolsWordEditModalData = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'modal-nonce',
      requestTimeoutMs: 50,
      i18n: {
        loading: 'Loading word editor...',
        openError: 'Unable to open the word editor.'
      }
    };
    window.LLToolsWordGrid = {
      applyConfig() {}
    };
    window.__llModalTimeoutMock = {
      aborts: 0,
      deferreds: [],
      errors: []
    };

    const $ = window.jQuery;
    $(document).on('lltools:word-edit-modal-error', (_event, detail) => {
      window.__llModalTimeoutMock.errors.push(detail || {});
    });
    $.post = function () {
      const deferred = $.Deferred();
      const request = deferred.promise();
      request.abort = function () {
        window.__llModalTimeoutMock.aborts += 1;
        deferred.reject({}, 'timeout');
      };
      window.__llModalTimeoutMock.deferreds.push(deferred);
      return request;
    };
  });
  await page.addScriptTag({ content: wordEditModalSource });

  await page.evaluate(() => {
    window.__llModalTimeoutMock.firstOpen = window.LLToolsWordEditModal.open({
      wordId: 101,
      wordsetId: 7
    }).catch(error => {
      window.__llModalTimeoutMock.firstError = error.message;
    });
  });

  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.__llModalTimeoutMock.aborts)).toBe(1);
  await page.evaluate(() => window.__llModalTimeoutMock.firstOpen);
  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeHidden();
  expect(await page.evaluate(() => ({
    error: window.__llModalTimeoutMock.firstError,
    eventErrors: window.__llModalTimeoutMock.errors.map(entry => entry.message),
    loadingClass: document.body.classList.contains('ll-word-edit-modal-loading-open')
  }))).toEqual({
    error: 'Unable to open the word editor.',
    eventErrors: ['Unable to open the word editor.'],
    loadingClass: false
  });

  await page.evaluate(() => {
    window.__llModalTimeoutMock.retryOpen = window.LLToolsWordEditModal.open({
      wordId: 101,
      wordsetId: 7
    });
  });
  await expect.poll(() => page.evaluate(() => window.__llModalTimeoutMock.deferreds.length)).toBe(2);
  await page.evaluate(() => {
    window.__llModalTimeoutMock.deferreds[1].resolve({
      success: true,
      data: {
        html: `
          <div class="word-grid ll-word-grid" data-ll-word-grid>
            <article class="word-item" data-word-id="101">
              <button type="button" data-ll-word-edit-toggle aria-expanded="false">Edit</button>
              <div class="ll-word-edit-panel" data-ll-word-edit-panel aria-hidden="true"></div>
            </article>
          </div>
        `
      }
    });
  });
  await page.evaluate(() => window.__llModalTimeoutMock.retryOpen);

  await expect(page.locator('[data-ll-word-edit-modal-grid] .word-item')).toHaveAttribute('data-word-id', '101');
  await expect(page.locator('[data-ll-word-edit-modal-loading-shell]')).toBeHidden();
});

test('transcription autosave keeps fields editable and preserves newer edits through save failures', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording(recording) {
      return Object.assign({}, recording, {
        word_text: 'Alpha',
        word_translation: '',
        word_edit_link: '',
        recording_translation: '',
        categories: [],
        issues: [],
        ignored_issues: [],
        issue_count: 0,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      });
    }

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

    window.__llAutosaveResponsivenessMock = {
      recording: {
        recording_id: 101,
        word_id: 55,
        recording_text: 'alpha',
        recording_ipa: 'alpha ipa'
      },
      postCalls: [],
      pendingUpdateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llAutosaveResponsivenessMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        const mock = window.__llAutosaveResponsivenessMock;

        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Autosave Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'IPA'
              },
              results: [clone(buildRecording(mock.recording))],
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
          mock.pendingUpdateRequests.push({
            fail(status, response) {
              deferred.reject({ status, responseJSON: response }, 'error');
            },
            finish() {
              mock.recording = Object.assign({}, mock.recording, {
                recording_text: String(requestData.recording_text || ''),
                recording_ipa: String(requestData.recording_ipa || '')
              });
              const row = buildRecording(mock.recording);
              deferred.resolve({
                success: true,
                data: {
                  recording: clone(row),
                  validation: {
                    active: [],
                    ignored: []
                  },
                  keyboard_symbols: [],
                  transcription: {
                    mode: 'ipa',
                    symbols_column_label: 'IPA'
                  }
                }
              });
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

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  const textInput = row.locator('.ll-ipa-search-text-input');
  const ipaInput = row.locator('.ll-ipa-search-ipa-input');
  await expect(textInput).toHaveValue('alpha');
  await expect(ipaInput).toHaveValue('alpha ipa');

  const getAutosaveLayout = async () => row.evaluate((rowElement) => {
    const saveState = rowElement.querySelector('.ll-ipa-search-save-state');
    const saveLabel = rowElement.querySelector('.ll-ipa-search-save-label');
    const saveIndicator = rowElement.querySelector('.ll-ipa-search-save-indicator');
    const actionCell = rowElement.querySelector('.ll-ipa-search-action-cell');
    const labelStyle = window.getComputedStyle(saveLabel);
    return {
      actionCellHeight: Math.round(actionCell.getBoundingClientRect().height),
      indicatorWidth: Math.round(saveIndicator.getBoundingClientRect().width),
      labelDisplay: labelStyle.display,
      labelVisibility: labelStyle.visibility,
      labelWidth: Math.round(saveLabel.getBoundingClientRect().width),
      rowHeight: Math.round(rowElement.getBoundingClientRect().height),
      saveStateHeight: Math.round(saveState.getBoundingClientRect().height),
      saveStateWidth: Math.round(saveState.getBoundingClientRect().width)
    };
  });
  const idleLayout = await getAutosaveLayout();
  expect(idleLayout.indicatorWidth).toBeGreaterThanOrEqual(16);
  expect(idleLayout.labelDisplay).not.toBe('none');
  expect(idleLayout.labelVisibility).toBe('hidden');
  expect(idleLayout.labelWidth).toBeGreaterThanOrEqual(60);
  expect(idleLayout.saveStateHeight).toBeGreaterThanOrEqual(32);

  await textInput.fill('alpha edited');
  await page.locator('#ll-ipa-search-btn').focus();
  await expect.poll(async () => page.evaluate(() => {
    return window.__llAutosaveResponsivenessMock.pendingUpdateRequests.length;
  })).toBe(1);

  await expect(textInput).toBeEnabled();
  await expect(ipaInput).toBeEnabled();
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saving...');
  const savingLayout = await getAutosaveLayout();
  expect(savingLayout.labelVisibility).toBe('visible');
  expect(Math.abs(savingLayout.rowHeight - idleLayout.rowHeight)).toBeLessThanOrEqual(1);
  expect(Math.abs(savingLayout.actionCellHeight - idleLayout.actionCellHeight)).toBeLessThanOrEqual(1);
  expect(savingLayout.saveStateHeight).toBe(idleLayout.saveStateHeight);
  expect(savingLayout.saveStateWidth).toBe(idleLayout.saveStateWidth);

  await ipaInput.fill('ipa edited');
  await page.evaluate(() => {
    const pending = window.__llAutosaveResponsivenessMock.pendingUpdateRequests.shift();
    if (pending) {
      pending.finish();
    }
  });

  await expect(ipaInput).toHaveValue('ipa edited');
  await expect.poll(async () => page.evaluate(() => {
    return window.__llAutosaveResponsivenessMock.pendingUpdateRequests.length;
  })).toBe(1);

  await page.evaluate(() => {
    const pending = window.__llAutosaveResponsivenessMock.pendingUpdateRequests.shift();
    if (pending) {
      pending.finish();
    }
  });

  await expect(textInput).toHaveValue('alpha edited');
  await expect(ipaInput).toHaveValue('ipa edited');
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saved.');
  const savedLayout = await getAutosaveLayout();
  expect(Math.abs(savedLayout.rowHeight - savingLayout.rowHeight)).toBeLessThanOrEqual(1);
  expect(Math.abs(savedLayout.actionCellHeight - savingLayout.actionCellHeight)).toBeLessThanOrEqual(1);
  expect(savedLayout.saveStateHeight).toBe(savingLayout.saveStateHeight);
  expect(savedLayout.saveStateWidth).toBe(savingLayout.saveStateWidth);

  const updatePayloads = await page.evaluate(() => {
    return window.__llAutosaveResponsivenessMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_ipa_keyboard_recording')
      .map(call => ({
        recording_text: call.data.recording_text,
        recording_ipa: call.data.recording_ipa
      }));
  });
  expect(updatePayloads).toEqual([
    {
      recording_text: 'alpha edited',
      recording_ipa: 'alpha ipa'
    },
    {
      recording_text: 'alpha edited',
      recording_ipa: 'ipa edited'
    }
  ]);

  const failures = [
    { status: 429, data: 'This job is already processing. Wait and retry.' },
    { status: 503, data: { message: 'The save could not be verified. Reload this recording before editing again.' } }
  ];
  for (const failure of failures) {
    const unsavedText = 'Unsaved text ' + failure.status;
    const message = typeof failure.data === 'string' ? failure.data : failure.data.message;
    await textInput.fill(unsavedText);
    await page.locator('#ll-ipa-search-btn').focus();
    await expect.poll(() => page.evaluate(() => window.__llAutosaveResponsivenessMock.pendingUpdateRequests.length)).toBe(1);
    await page.evaluate((failure) => {
      window.__llAutosaveResponsivenessMock.pendingUpdateRequests.shift().fail(failure.status, {
        success: false,
        data: failure.data
      });
    }, failure);

    await expect(row.locator('.ll-ipa-search-save-state')).toHaveText(message);
    await expect(page.locator('#ll-ipa-admin-status')).toHaveText(message);
    await expect(textInput).toHaveValue(unsavedText);
    await expect(textInput).toHaveAttribute('data-saved-value', 'alpha edited');
    await expect(ipaInput).toHaveValue('ipa edited');
    await expect(textInput).toBeEnabled();
    await expect(ipaInput).toBeEnabled();
    expect(await page.evaluate(() => window.__llAutosaveResponsivenessMock.recording.recording_text)).toBe('alpha edited');
    expect(await row.locator('.ll-ipa-search-save-state').evaluate((element) => (
      element.getBoundingClientRect().width <= element.closest('td').getBoundingClientRect().width
    ))).toBe(true);
  }

  // A later blur retries the retained edit and advances the baseline only on acknowledgement.
  await textInput.focus();
  await page.locator('#ll-ipa-search-btn').focus();
  await expect.poll(() => page.evaluate(() => window.__llAutosaveResponsivenessMock.pendingUpdateRequests.length)).toBe(1);
  await page.evaluate(() => window.__llAutosaveResponsivenessMock.pendingUpdateRequests.shift().finish());
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saved.');
  await expect(textInput).toHaveValue('Unsaved text 503');
  await expect(textInput).toHaveAttribute('data-saved-value', 'Unsaved text 503');
});

test('orthography suggestion chips update the field and autosave inline', async ({ page }) => {
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    const spacer = document.createElement('div');
    spacer.style.height = '1400px';
    spacer.setAttribute('data-test-spacer', 'orthography-suggestion-scroll');
    document.body.insertBefore(spacer, document.querySelector('.ll-ipa-admin'));
    const trailingSpacer = document.createElement('div');
    trailingSpacer.style.height = '1400px';
    trailingSpacer.setAttribute('data-test-spacer', 'orthography-suggestion-scroll-after');
    document.body.appendChild(trailingSpacer);
  });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildRecording(recording, includeIssue) {
      const issue = {
        rule_key: 'builtin:orthography_mismatch',
        code: 'orthography_mismatch',
        type: 'builtin',
        label: 'Orthography mismatch',
        message: 'Saved text does not match the conversion profile.',
        count: 1,
        samples: [],
        orthography_mismatch: {
          actual_text: String(recording.recording_text || ''),
          suggested_text: 'alpha',
          canonical_suggested_text: 'alpha',
          ipa_text: String(recording.recording_ipa || ''),
          matches: false,
          actual_spans: [{ start: 2, length: 1 }],
          suggested_spans: [{ start: 4, length: 1 }],
          ipa_spans: [{ start: 2, length: 1 }],
          ipa_suggestions: []
        }
      };
      const issues = includeIssue ? [issue] : [];
      return Object.assign({}, recording, {
        word_text: 'Alpha',
        word_translation: '',
        word_edit_link: '',
        recording_translation: '',
        categories: [],
        issues,
        ignored_issues: [],
        issue_count: issues.length,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      });
    }

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: true,
        review_only: false,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llOrthographySuggestionMock = {
      recording: {
        recording_id: 101,
        word_id: 55,
        recording_text: 'alfa',
        recording_ipa: 'alfa'
      },
      includeIssue: true,
      postCalls: [],
      pendingUpdateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llOrthographySuggestionMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        const mock = window.__llOrthographySuggestionMock;

        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          const row = buildRecording(mock.recording, mock.includeIssue);
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Suggestion Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'IPA'
              },
              results: [clone(row)],
              total_matches: 1,
              shown_count: 1,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 1,
              issues_only: true,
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
          mock.pendingUpdateRequests.push({
            finish() {
              mock.recording = Object.assign({}, mock.recording, {
                recording_text: String(requestData.recording_text || ''),
                recording_ipa: String(requestData.recording_ipa || '')
              });
              mock.includeIssue = false;
              const row = buildRecording(mock.recording, false);
              deferred.resolve({
                success: true,
                data: {
                  recording: clone(row),
                  validation: {
                    active: [],
                    ignored: []
                  },
                  keyboard_symbols: [],
                  transcription: {
                    mode: 'ipa',
                    symbols_column_label: 'IPA'
                  }
                }
              });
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

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  const textInput = row.locator('.ll-ipa-search-text-input');
  await expect(textInput).toHaveValue('alfa');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip')).toHaveText('Change to: alpha');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip .ll-ipa-mismatch-mark')).toHaveText('a');
  const beforeSuggestionLayout = await getOrthographySuggestionLayout(page);
  expect(beforeSuggestionLayout.suggestionCount).toBe(1);

  await row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip').click();
  await expect(textInput).toHaveValue('alpha');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-mismatch-mark')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saving...');
  const savingSuggestionLayout = await getOrthographySuggestionLayout(page);
  expect(savingSuggestionLayout.suggestionCount).toBe(0);
  expect(savingSuggestionLayout.textBlockHeight).toBeGreaterThanOrEqual(beforeSuggestionLayout.textBlockHeight);
  expect(savingSuggestionLayout.transcriptionHeight).toBeGreaterThanOrEqual(beforeSuggestionLayout.transcriptionHeight);
  expect(savingSuggestionLayout.rowHeight).toBeGreaterThanOrEqual(beforeSuggestionLayout.rowHeight);
  expect(Math.abs(savingSuggestionLayout.ipaBlockTop - beforeSuggestionLayout.ipaBlockTop)).toBeLessThanOrEqual(1);
  await expect.poll(async () => page.evaluate(() => {
    return window.__llOrthographySuggestionMock.pendingUpdateRequests.length;
  })).toBe(1);
  const scrollAtSuggestionClick = await page.evaluate(() => Math.round(window.scrollY));
  const scrollAfterUserMove = await page.evaluate(() => {
    window.scrollTo(0, window.scrollY + 360);
    return Math.round(window.scrollY);
  });
  expect(scrollAfterUserMove).toBeGreaterThan(scrollAtSuggestionClick + 100);

  await page.evaluate(() => {
    const pending = window.__llOrthographySuggestionMock.pendingUpdateRequests.shift();
    if (pending) {
      pending.finish();
    }
  });

  await expect(textInput).toHaveValue('alpha');
  await expect(row.locator('.ll-ipa-search-suggestion-chip')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saved.');
  const savedSuggestionLayout = await getOrthographySuggestionLayout(page);
  expect(savedSuggestionLayout.textBlockHeight).toBeGreaterThanOrEqual(beforeSuggestionLayout.textBlockHeight);
  expect(savedSuggestionLayout.rowHeight).toBeGreaterThanOrEqual(beforeSuggestionLayout.rowHeight);
  expect(Math.abs(savedSuggestionLayout.ipaBlockTop - beforeSuggestionLayout.ipaBlockTop)).toBeLessThanOrEqual(1);
  await page.evaluate(() => new Promise(resolve => window.requestAnimationFrame(resolve)));
  const scrollAfterSaveFinish = await page.evaluate(() => Math.round(window.scrollY));
  expect(Math.abs(scrollAfterSaveFinish - scrollAfterUserMove)).toBeLessThanOrEqual(1);

  const updatePayloads = await page.evaluate(() => {
    return window.__llOrthographySuggestionMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_ipa_keyboard_recording')
      .map(call => ({
        recording_text: call.data.recording_text,
        recording_ipa: call.data.recording_ipa
      }));
  });
  expect(updatePayloads).toEqual([
    {
      recording_text: 'alpha',
      recording_ipa: 'alfa'
    }
  ]);
});

test('orthography mismatch warnings render inline field highlights and suggestions', async ({ page }) => {
  await page.setViewportSize({ width: 900, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    function buildMismatchIssue(recording) {
      const text = String(recording.recording_text || '');
      const apostropheIndex = text.indexOf("'");
      const iIndex = text.indexOf('i');
      const actualSpan = apostropheIndex >= 0
        ? { start: apostropheIndex, length: 1 }
        : { start: Math.max(0, iIndex), length: 1 };
      const actualSpans = Array.isArray(recording.actual_spans) ? recording.actual_spans : [actualSpan];
      const suggestedSpans = Array.isArray(recording.suggested_spans) ? recording.suggested_spans : [{ start: 3, length: 1 }];
      const ipaSpans = Array.isArray(recording.ipa_spans) ? recording.ipa_spans : [{ start: 5, length: 1 }];

      return {
        rule_key: 'builtin:orthography_mismatch',
        code: 'orthography_mismatch',
        type: 'builtin',
        label: 'Orthography mismatch',
        message: 'Saved text does not match the conversion profile.',
        count: 1,
        samples: [],
        orthography_mismatch: {
          actual_text: text,
          suggested_text: 'Ez nızûnû',
          canonical_suggested_text: 'Ez nızûnû',
          ipa_text: String(recording.recording_ipa || ''),
          matches: false,
          actual_spans: actualSpans,
          suggested_spans: suggestedSpans,
          ipa_spans: ipaSpans,
          ipa_suggestions: [
            { ipa: 'ʔɛz nɨzunu', label: 'ʔɛz nɨzunu' },
            { ipa: 'ʔɛz nɪzunu', label: 'ʔɛz nɪzunu' }
          ]
        }
      };
    }

    function buildRecording(recording, includeIssue) {
      const issues = includeIssue ? [buildMismatchIssue(recording)] : [];
      return Object.assign({}, recording, {
        word_text: 'Bilimiyorum',
        word_translation: '',
        word_edit_link: '',
        recording_translation: '',
        categories: [],
        issues,
        ignored_issues: [],
        issue_count: issues.length,
        ignored_issue_count: 0,
        needs_review: false,
        review_fields: {
          recording_text: false,
          recording_ipa: false
        },
        review_note: '',
        image: {},
        audio_url: '',
        audio_label: 'Play recording'
      });
    }

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: true,
        review_only: false,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llOrthographyInlineMock = {
      recording: {
        recording_id: 101,
        word_id: 55,
        recording_text: "'Ez nızûnû",
        recording_ipa: 'ʔɛz nizunu'
      },
      includeIssue: true,
      postCalls: [],
      holdUpdateRequests: false,
      pendingUpdateRequests: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llOrthographyInlineMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        const mock = window.__llOrthographyInlineMock;

        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          const row = buildRecording(mock.recording, mock.includeIssue);
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Regression Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'IPA'
              },
              results: [clone(row)],
              total_matches: 1,
              shown_count: 1,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 1,
              issues_only: true,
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
          const finishUpdateRequest = function () {
            const ipaChanged = String(requestData.recording_ipa || '') !== String(mock.recording.recording_ipa || '');
            mock.recording = Object.assign({}, mock.recording, {
              recording_text: String(requestData.recording_text || ''),
              recording_ipa: String(requestData.recording_ipa || '')
            });
            mock.includeIssue = !ipaChanged;
            const row = buildRecording(mock.recording, mock.includeIssue);
            deferred.resolve({
              success: true,
              data: {
                recording: clone(row),
                validation: {
                  active: clone(row.issues),
                  ignored: []
                },
                keyboard_symbols: [],
                transcription: {
                  mode: 'ipa',
                  symbols_column_label: 'IPA'
                }
              }
            });
          };

          if (mock.holdUpdateRequests) {
            mock.pendingUpdateRequests.push({
              finish: finishUpdateRequest
            });
            return;
          }

          finishUpdateRequest();
          return;
        }

        if (requestData.action === 'll_tools_update_recording_ipa') {
          mock.recording = Object.assign({}, mock.recording, {
            recording_ipa: String(requestData.recording_ipa || '')
          });
          mock.includeIssue = false;
          const row = buildRecording(mock.recording, false);
          deferred.resolve({
            success: true,
            data: {
              recording: clone(row),
              validation: {
                active: [],
                ignored: []
              },
              keyboard_symbols: [],
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'IPA'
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

  const row = page.locator('#ll-ipa-search-results tbody tr').first();
  await expect(row.locator('.ll-ipa-search-issue-title')).toHaveText('Orthography mismatch');
  await expect(row.locator('.ll-ipa-search-issue-message')).toHaveText('Saved text does not match the conversion profile.');
  await expect(row.locator('.ll-ipa-search-issues-cell .ll-ipa-search-mismatch-row')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-issues-cell .ll-ipa-search-orthography-apply')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-issues-cell .ll-ipa-issue-toggle')).toHaveCount(0);

  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-input-highlight .ll-ipa-mismatch-mark')).toHaveText("'");
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-input-highlight .ll-ipa-mismatch-mark')).toHaveText('i');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip')).toHaveText('Change to: Ez nızûnû');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip .ll-ipa-mismatch-mark')).toHaveText('n');
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-suggestion-chip')).toHaveText([
    'Change to: ʔɛz nɨzunu',
    'Change to: ʔɛz nɪzunu'
  ]);
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-suggestion-chip').first().locator('.ll-ipa-mismatch-mark')).toHaveText('ɨ');

  await row.locator('.ll-ipa-search-text-input').fill('Ez nizûnû');
  await page.locator('#ll-ipa-search-btn').focus();

  await expect.poll(async () => page.evaluate(() => {
    return window.__llOrthographyInlineMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_ipa_keyboard_recording').length;
  })).toBe(1);
  await expect(row.locator('.ll-ipa-search-text-input')).toHaveValue('Ez nizûnû');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-input-highlight .ll-ipa-mismatch-mark')).toHaveText('i');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip')).toHaveText('Change to: Ez nızûnû');

  await row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-suggestion-chip').nth(1).click();
  await expect(row.locator('.ll-ipa-search-save-state')).toHaveText('Saved.');
  await expect(row.locator('.ll-ipa-search-suggestion-chip')).toHaveCount(0);

  const directIpaUpdateCalls = await page.evaluate(() => {
    return window.__llOrthographyInlineMock.postCalls
      .filter(call => call.data.action === 'll_tools_update_recording_ipa').length;
  });
  expect(directIpaUpdateCalls).toBe(0);
  await page.evaluate(() => {
    window.__llOrthographyInlineMock.recording = {
      recording_id: 101,
      word_id: 55,
      recording_text: 'cini xwe xwe vuna agmi ber biqafniten kerg nivecen teber',
      recording_ipa: 'dzini xwe xwe vuna agmi ber biqafniten kerg nivecen teber',
      actual_spans: [
        { start: 0, length: 1 },
        { start: 5, length: 3 },
        { start: 9, length: 3 },
        { start: 18, length: 4 },
        { start: 27, length: 10 }
      ],
      suggested_spans: [
        { start: 0, length: 1 },
        { start: 5, length: 3 },
        { start: 9, length: 3 },
        { start: 18, length: 4 },
        { start: 27, length: 10 }
      ],
      ipa_spans: [
        { start: 0, length: 5 },
        { start: 6, length: 3 },
        { start: 10, length: 3 },
        { start: 19, length: 4 },
        { start: 28, length: 10 }
      ]
    };
    window.__llOrthographyInlineMock.includeIssue = true;
  });
  await page.locator('#ll-ipa-search-btn').click();

  await expect(row.locator('.ll-ipa-search-issue-title')).toHaveText('Orthography mismatch');
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-input-highlight .ll-ipa-mismatch-mark')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-ipa-cell .ll-ipa-search-input-highlight .ll-ipa-mismatch-mark')).toHaveCount(0);
  await expect(row.locator('.ll-ipa-search-text-cell .ll-ipa-search-suggestion-chip')).toHaveCount(1);
});

test('unapproved IPA symbol warnings offer a wordset approval mapping action', async ({ page }) => {
  await page.setViewportSize({ width: 760, height: 800 });
  await page.route('**/*', route => route.fulfill({
    status: 200,
    contentType: 'text/html',
    body: '<!doctype html><html><head></head><body></body></html>'
  }));
  await page.goto('/', { waitUntil: 'domcontentloaded' });
  await page.unroute('**/*');
  await page.setContent(buildMarkup());
  await page.addStyleTag({ content: ipaKeyboardAdminCss });
  await page.evaluate(() => {
    try {
      window.localStorage.removeItem('llTranscriptionManagerLastWordsetId');
      window.localStorage.removeItem('llTranscriptionManagerLastTab');
    } catch (error) {
      // Ignore storage cleanup failures in the test harness.
    }
  });
  await page.addScriptTag({ content: jquerySource });

  await page.evaluate(() => {
    function clone(value) {
      return JSON.parse(JSON.stringify(value));
    }

    const issue = {
      rule_key: 'builtin:unapproved_ipa_symbol',
      code: 'unapproved_ipa_symbol',
      type: 'builtin',
      label: 'Unapproved IPA symbol',
      message: 'This IPA token contains a symbol outside the approved inventory.',
      count: 1,
      samples: ['ø'],
      approval_options: [
        {
          symbol: 'ø',
          output: 'ö'
        }
      ]
    };

    window.llIpaKeyboardAdmin = {
      ajaxUrl: '/fake-admin-ajax.php',
      nonce: 'test-nonce',
      selectedWordsetId: 7,
      initialTab: 'search',
      initialSearch: {
        query: '',
        scope: 'both',
        issues_only: true,
        review_only: false,
        exact_transcription: false,
        page: 1
      },
      i18n: {}
    };

    window.__llSymbolApprovalMock = {
      approved: false,
      postCalls: []
    };

    const $ = window.jQuery;
    $.post = function (url, data) {
      const deferred = $.Deferred();
      const requestData = Object.assign({}, data);
      window.__llSymbolApprovalMock.postCalls.push({
        url: String(url || ''),
        data: requestData
      });

      window.setTimeout(function () {
        if (requestData.action === 'll_tools_search_ipa_keyboard_recordings') {
          const hasIssue = !window.__llSymbolApprovalMock.approved;
          deferred.resolve({
            success: true,
            data: {
              wordset: {
                id: 7,
                name: 'Regression Wordset'
              },
              transcription: {
                mode: 'ipa',
                symbols_column_label: 'Pronunciation'
              },
              results: [
                {
                  recording_id: 101,
                  word_text: 'Loan word',
                  word_translation: '',
                  word_edit_link: '',
                  recording_text: 'kör',
                  recording_translation: '',
                  recording_ipa: 'kør',
                  categories: [],
                  issues: hasIssue ? [clone(issue)] : [],
                  ignored_issues: [],
                  issue_count: hasIssue ? 1 : 0,
                  ignored_issue_count: 0,
                  needs_review: false,
                  review_fields: {
                    recording_text: false,
                    recording_ipa: false
                  },
                  review_note: '',
                  image: {},
                  audio_url: '',
                  audio_label: 'Play recording'
                }
              ],
              total_matches: 1,
              shown_count: 1,
              has_more: false,
              current_page: 1,
              total_pages: 1,
              per_page: 100,
              page_start: 1,
              page_end: 1,
              issues_only: true,
              review_only: false,
              exact_transcription: false,
              can_edit: true,
              validation_config: {
                supports_rules: true,
                builtin_rules: [],
                custom_rules: [],
                approved_ipa_symbols: window.__llSymbolApprovalMock.approved ? ['ø'] : []
              }
            }
          });
          return;
        }

        if (requestData.action === 'll_tools_approve_ipa_keyboard_symbol_mapping') {
          window.__llSymbolApprovalMock.approved = true;
          deferred.resolve({
            success: true,
            data: {
              approved_symbol: 'ø',
              orthography_output: 'ö',
              approved_ipa_symbols: ['ø'],
              rescanned_count: 1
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

  const approveButton = page.locator('.ll-ipa-symbol-approval').first();
  await expect(approveButton).toHaveText('Approve ø symbol and map it to ö in orthography');
  await expect(page.locator('.ll-ipa-issue-toggle').first()).toHaveText('Ignore for this transcription');

  await approveButton.click();
  await expect(page.locator('.ll-ipa-symbol-approval')).toHaveCount(0);
  await expect(page.locator('#ll-ipa-admin-status')).toHaveText('Approved symbol mapping.');

  const actions = await page.evaluate(() => {
    return window.__llSymbolApprovalMock.postCalls.map(function (call) {
      return call.data.action;
    });
  });

  expect(actions).toEqual([
    'll_tools_search_ipa_keyboard_recordings',
    'll_tools_approve_ipa_keyboard_symbol_mapping',
    'll_tools_search_ipa_keyboard_recordings'
  ]);
});
