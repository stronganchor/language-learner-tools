const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');

const jquerySource = fs.readFileSync(require.resolve('jquery'), 'utf8');
const wordGridScriptSource = fs.readFileSync(
  path.resolve(__dirname, '../../../js/word-grid.js'),
  'utf8'
);
const languageLearnerToolsCssSource = fs.readFileSync(
  path.resolve(__dirname, '../../../css/language-learner-tools.css'),
  'utf8'
);

function buildWordGridConfig() {
  return {
    ajaxUrl: '/wp-admin/admin-ajax.php',
    nonce: 'test-nonce',
    editNonce: 'test-edit-nonce',
    canEdit: true,
    isLoggedIn: true,
    state: {
      wordset_id: 7,
      category_ids: [11],
      starred_word_ids: [],
      star_mode: 'normal',
      fast_transitions: false
    },
    i18n: {},
    editI18n: {}
  };
}

function categoryOption(id, label, order, checked = false) {
  return `
    <label
      class="ll-word-edit-category-option"
      for="ll-word-edit-category-${id}"
      data-ll-word-category-option
      data-ll-word-category-label="${label}"
      data-ll-word-category-search-text="${label}"
      data-ll-wordset-order="${order}">
      <input
        type="checkbox"
        id="ll-word-edit-category-${id}"
        class="ll-word-edit-category-checkbox"
        data-ll-word-category-input
        value="${id}"${checked ? ' checked' : ''} />
      <span class="ll-word-edit-category-label">${label}</span>
    </label>
  `;
}

function buildEditorMarkup(options = {}) {
  const startClosed = options.startClosed === true;
  const outsideBefore = options.includeOutside ? '<button type="button" id="word-editor-outside-before">Before editor</button>' : '';
  const outsideAfter = options.includeOutside ? '<button type="button" id="word-editor-outside-after">After editor</button>' : '';
  return `
    ${outsideBefore}
    <div class="word-grid ll-word-grid" data-ll-word-grid data-ll-wordset-id="7" data-ll-category-id="11">
      <div class="word-item${startClosed ? '' : ' ll-word-edit-open'}" data-word-id="101">
        <button type="button" data-ll-word-edit-toggle aria-haspopup="dialog" aria-expanded="${startClosed ? 'false' : 'true'}">Edit</button>
        <div class="ll-word-edit-backdrop" data-ll-word-edit-backdrop aria-hidden="${startClosed ? 'true' : 'false'}"${startClosed ? ' hidden' : ''}></div>
        <div class="ll-word-edit-panel" data-ll-word-edit-panel role="dialog" aria-modal="true" aria-label="Edit word" aria-hidden="${startClosed ? 'true' : 'false'}" tabindex="-1">
          <div class="ll-word-edit-body" data-ll-word-edit-body>
            <fieldset class="ll-word-edit-field ll-word-edit-categories" data-ll-word-categories-field>
              <legend class="ll-word-edit-label">Categories</legend>
              <div class="ll-word-edit-category-tools">
                <label class="screen-reader-text" for="ll-word-edit-category-search-101">Search categories</label>
                <input
                  type="search"
                  class="ll-word-edit-input ll-word-edit-category-search"
                  id="ll-word-edit-category-search-101"
                  data-ll-word-category-search
                  placeholder="Search categories"
                  autocomplete="off" />
                <label class="screen-reader-text" for="ll-word-edit-category-sort-101">Sort categories</label>
                <select
                  class="ll-word-edit-input ll-word-edit-category-sort"
                  id="ll-word-edit-category-sort-101"
                  data-ll-word-category-sort
                  aria-label="Sort categories">
                  <option value="wordset">Wordset order</option>
                  <option value="alpha">A-Z</option>
                </select>
              </div>
              <div class="ll-word-edit-category-list" data-ll-word-category-list>
                ${categoryOption(31, 'Zoo animals', 0)}
                ${categoryOption(32, 'Apples and fruit', 1)}
                ${categoryOption(33, 'Market phrases', 2, true)}
              </div>
              <div class="ll-word-edit-category-empty" data-ll-word-category-empty hidden>No categories match.</div>
            </fieldset>
          </div>
          <div class="ll-word-edit-footer">
            <button type="button" data-ll-word-edit-save>Save</button>
            <button type="button" data-ll-word-edit-cancel>Cancel</button>
          </div>
        </div>
      </div>
    </div>
    ${outsideAfter}
  `;
}

async function mountEditor(page, options = {}) {
  await page.goto('about:blank');
  await page.setContent(buildEditorMarkup(options));
  if (options.twoWords) {
    await page.evaluate(() => {
      const item = document.querySelector('.word-item');
      item.insertAdjacentHTML('afterbegin', '<span data-ll-word-text>First</span><div data-ll-word-save-status aria-live="polite"></div>');
      item.querySelector('[data-ll-word-edit-body]').insertAdjacentHTML('afterbegin', '<input data-ll-word-input="word" value="First">');
      const otherItem = item.cloneNode(true);
      otherItem.dataset.wordId = '102';
      otherItem.querySelector('[data-ll-word-input="word"]').value = 'Second';
      otherItem.querySelector('[data-ll-word-text]').textContent = 'Second';
      for (const element of otherItem.querySelectorAll('[id]')) element.id += '-second';
      for (const label of otherItem.querySelectorAll('[for]')) label.htmlFor += '-second';
      item.after(otherItem);
    });
  }
  await page.addStyleTag({ content: languageLearnerToolsCssSource });
  await page.addScriptTag({ content: jquerySource });
  await page.evaluate((cfg) => {
    window.llToolsWordGridData = cfg;
  }, buildWordGridConfig());
  await page.addScriptTag({ content: wordGridScriptSource });
}

test('a failed background word save preserves the next open editor and its draft', async ({ page }) => {
  await mountEditor(page, { startClosed: true, twoWords: true });
  await page.evaluate(() => {
    jQuery.ajax = (options) => {
      const pending = jQuery.Deferred();
      window.completeWordSave = () => {
        pending.resolve({ success: true, data: { word_id: Number(options.data.get('word_id')), word_text: options.data.get('word_text') } });
      };
      window.completeFailedWordSave = () => {
        pending.reject({ responseJSON: { data: { message: 'Try again' } } });
      };
      return pending.promise();
    };
  });
  const first = page.locator('[data-word-id="101"]');
  const second = page.locator('[data-word-id="102"]');
  await first.getByRole('button', { name: 'Edit' }).click();
  await first.locator('[data-ll-word-input="word"]').fill('First draft');
  await first.getByRole('button', { name: 'Save' }).click();
  await expect(first).toHaveAttribute('aria-busy', 'true');
  await second.getByRole('button', { name: 'Edit' }).click();
  const nextDraft = second.locator('[data-ll-word-input="word"]');
  await nextDraft.fill('Second draft');
  await page.evaluate(() => window.completeFailedWordSave());
  await expect(first.locator('[data-ll-word-save-status]')).toHaveClass(/is-error/);
  await expect(second.getByRole('dialog')).toBeVisible({ timeout: 2000 });
  await expect(nextDraft).toBeFocused();
  await expect(nextDraft).toHaveValue('Second draft');
  await second.getByRole('button', { name: 'Cancel' }).click();
  await first.getByRole('button', { name: 'Edit' }).click();
  await expect(first.locator('[data-ll-word-input="word"]')).toHaveValue('First draft');
  await first.getByRole('button', { name: 'Cancel' }).click();
  await expect(first.locator('[data-ll-word-text]')).toHaveText('First', { timeout: 2000 });
  await first.getByRole('button', { name: 'Edit' }).click();
  await first.locator('[data-ll-word-input="word"]').fill('Confirmed title');
  await first.getByRole('button', { name: 'Save' }).click();
  await page.evaluate(() => window.completeWordSave());
  await expect(first.locator('[data-ll-word-text]')).toHaveText('Confirmed title');
});

test('a background edit requires confirmation for the submitted word and a bounded request', async ({ page }) => {
  await mountEditor(page, { startClosed: true, twoWords: true });
  await page.evaluate(() => {
    jQuery.ajax = options => {
      window.wordSaveTimeout = options.timeout;
      const reply = jQuery.Deferred();
      setTimeout(() => reply.resolve({ success: true, data: { word_id: 102, word_text: 'Wrong record' } }), 10);
      return reply.promise();
    };
  });
  const first = page.locator('[data-word-id="101"]');
  await first.getByRole('button', { name: 'Edit' }).click();
  const word = first.locator('[data-ll-word-input="word"]');
  await word.fill('Keep draft');
  await first.getByRole('button', { name: 'Save' }).click();
  await expect(first.locator('[data-ll-word-save-status]')).toHaveClass(/is-error/);
  await expect(first.getByRole('dialog')).toBeVisible();
  await expect(word).toHaveValue('Keep draft');
  await expect(first.locator('[data-ll-word-text]')).toHaveText('First');
  expect(await page.evaluate(() => window.wordSaveTimeout)).toBeGreaterThan(0);
});

async function visibleCategoryLabels(page) {
  return page.locator('[data-ll-word-category-option]').evaluateAll((nodes) =>
    nodes
      .filter((node) => !node.hidden)
      .map((node) => {
        const label = node.querySelector('.ll-word-edit-category-label');
        return label ? label.textContent.trim() : '';
      })
  );
}

test('word editor dialog contains focus, isolates the page, and restores its opener', async ({ page }) => {
  await mountEditor(page, { startClosed: true, includeOutside: true });

  const toggle = page.locator('[data-ll-word-edit-toggle]');
  const panel = page.locator('[data-ll-word-edit-panel]');
  const firstInput = page.locator('[data-ll-word-category-search]');
  const cancel = page.locator('[data-ll-word-edit-cancel]');
  const outsideBefore = page.locator('#word-editor-outside-before');

  await toggle.click();
  await expect(panel).toBeVisible();
  await expect(panel).toHaveAttribute('role', 'dialog');
  await expect(panel).toHaveAttribute('aria-modal', 'true');
  await expect(panel).toHaveAccessibleName('Edit word');
  await expect(firstInput).toBeFocused();
  await expect(outsideBefore).toHaveAttribute('inert', '');
  await expect(outsideBefore).toHaveAttribute('aria-hidden', 'true');

  await cancel.focus();
  await page.keyboard.press('Tab');
  await expect(firstInput).toBeFocused();
  await page.keyboard.press('Shift+Tab');
  await expect(cancel).toBeFocused();

  await page.evaluate(() => {
    const outside = document.getElementById('word-editor-outside-after');
    outside.removeAttribute('inert');
    outside.focus();
  });
  await expect(firstInput).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(panel).toBeHidden();
  await expect(toggle).toBeFocused();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');
  await expect(outsideBefore).not.toHaveAttribute('inert', '');
  await expect(outsideBefore).not.toHaveAttribute('aria-hidden', 'true');
});

test('word editor category controls filter as the user types and show empty state', async ({ page }) => {
  await mountEditor(page);

  await page.fill('[data-ll-word-category-search]', 'market');
  await expect(page.locator('[data-ll-word-category-empty]')).toBeHidden();
  await expect.poll(() => visibleCategoryLabels(page)).toEqual(['Market phrases']);

  await page.fill('[data-ll-word-category-search]', 'missing');
  await expect.poll(() => visibleCategoryLabels(page)).toEqual([]);
  await expect(page.locator('[data-ll-word-category-empty]')).toBeVisible();
});

test('word editor category controls keep checked categories first while switching sort modes', async ({ page }) => {
  await mountEditor(page);

  await expect.poll(() => visibleCategoryLabels(page)).toEqual([
    'Market phrases',
    'Zoo animals',
    'Apples and fruit'
  ]);

  await page.selectOption('[data-ll-word-category-sort]', 'alpha');
  await expect.poll(() => visibleCategoryLabels(page)).toEqual([
    'Market phrases',
    'Apples and fruit',
    'Zoo animals'
  ]);

  await page.selectOption('[data-ll-word-category-sort]', 'wordset');
  await expect.poll(() => visibleCategoryLabels(page)).toEqual([
    'Market phrases',
    'Zoo animals',
    'Apples and fruit'
  ]);
});

test('word editor category controls move newly checked categories into the selected group', async ({ page }) => {
  await mountEditor(page);

  await page.check('[data-ll-word-category-input][value="32"]');

  await expect.poll(() => visibleCategoryLabels(page)).toEqual([
    'Apples and fruit',
    'Market phrases',
    'Zoo animals'
  ]);
});

test('word editor category section is compact until interacted with', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await mountEditor(page);

  const field = page.locator('[data-ll-word-categories-field]');
  const list = page.locator('[data-ll-word-category-list]');
  const compactMaxHeight = await list.evaluate((node) => parseFloat(window.getComputedStyle(node).maxHeight || '0'));

  await field.click({ position: { x: 8, y: 8 } });
  await expect(field).toHaveClass(/is-expanded/);

  await expect.poll(async () => list.evaluate((node) => parseFloat(window.getComputedStyle(node).maxHeight || '0')))
    .toBeGreaterThan(compactMaxHeight);
});
